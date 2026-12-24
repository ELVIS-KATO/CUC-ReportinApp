<?php

namespace App\Services\Export;

use App\Forms\LabelTokens;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\FormLabels;
use App\Services\Translations\Terms;
use Illuminate\Support\Collection;

/**
 * The assembled export of a form whose paper is one sheet with a row per zone or station (spec
 * 10.6; which forms: setting exports.assembled_forms), plus a totals row. Produces the same
 * PaperData shape so the shared blades render it.
 *
 * The period's own version decides how it assembles (D65, L118):
 *  - a zone-level version: one row per zone, its zone report as sent;
 *  - a district-level version: one row per zone adding up the reports of that zone's districts,
 *    or, for one chosen zone (the director's zone summary, D36), one row per district of the zone.
 * Old zone-level quarters therefore keep assembling exactly as they did.
 */
final class AssembledWomens
{
    /** @return array<string, mixed> */
    public static function build(Form $form, Period $period, string $locale = 'en', ?Zone $zone = null): array
    {
        return PaperData::inLocale($locale, fn () => self::model($form, $period, $locale, $zone));
    }

    /** @return array<string, mixed> */
    private static function model(Form $form, Period $period, string $locale, ?Zone $zone): array
    {
        $version = $form->versionForPeriod($period) ?? $form->currentVersion;
        $byDistrict = ($version?->subject_level ?? $form->subject_level) === 'district';
        $definition = FormLabels::overlay($version?->definition ?? [], $form->key, (int) $form->conference_id);
        $definition = LabelTokens::apply($definition, $period);
        $letterhead = Letterhead::for((int) $form->conference_id, $locale);
        $levels = $letterhead['level_names'];
        $conferenceId = (int) $form->conference_id;
        $on = $period->starts_on->toDateString();

        $fields = self::fields($definition);
        $submissions = self::submissions($form, $period, $byDistrict ? 'district' : 'zone');

        $firstColumn = $byDistrict && $zone ? $levels['district'] : $levels['zone'].'/'.$levels['station'];
        $columns = [$firstColumn];
        foreach ($fields as [, $field]) {
            $columns[] = trim(($field['no'] ?? '') !== '' ? $field['no'].'. '.PaperData::label($field['label'] ?? null) : PaperData::label($field['label'] ?? null));
        }

        // Zones listed on the period's start (L17), plus any that sent a report for it.
        $listedZones = StructureTimeline::listedZoneIds($on, $conferenceId);
        $sentZones = $submissions->pluck('zone_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $zones = Zone::query()->orderBy('sort')->get()
            ->filter(fn (Zone $z) => in_array($z->id, $listedZones, true) || in_array($z->id, $sentZones, true))
            ->when($zone, fn (Collection $c) => $c->where('id', $zone->id))
            ->values();

        $entries = match (true) {
            ! $byDistrict => $zones->map(fn (Zone $z) => self::entry(
                $z->name, $submissions->where('zone_id', $z->id)->take(1), 1,
            )),
            $zone !== null => self::districtsOf($zone, $on, $conferenceId, $submissions)->map(fn (District $d) => self::entry(
                $d->name, $submissions->where('district_id', $d->id)->take(1), 1,
            )),
            default => $zones->map(fn (Zone $z) => self::entry(
                $z->name,
                $submissions->where('zone_id', $z->id),
                count(StructureTimeline::districtIds($z->id, $on, $conferenceId)),
            )),
        };

        $rows = [];
        $totals = [];
        $hasTotals = false;
        foreach ($entries as $entry) {
            $cells = [$entry['label']];
            foreach ($fields as $i => [$sectionKey, $field]) {
                $value = self::sum($entry['reports'], $sectionKey, $field['key']);
                if ($value !== null && is_numeric($value)) {
                    $totals[$i] = ($totals[$i] ?? 0) + $value;
                    $hasTotals = true;
                }
                $cells[] = self::cell($value);
            }
            $rows[] = $cells;
        }

        if ($hasTotals) {
            $cells = ['*totals*Total'];
            foreach (array_keys($fields) as $i) {
                $cells[] = number_format($totals[$i] ?? 0);
            }
            $rows[] = $cells;
        }

        $allZones = mb_strtolower(Terms::get($conferenceId, 'level.zone.other', $locale));
        $title = PaperData::label($definition['title'] ?? null);

        return [
            ...$letterhead,
            'form_title' => $title ?: $form->key.' (assembled)',
            'period_label' => $period->label,
            'subject' => $zone ? $zone->name : __('cuc.print.all_of', ['levels' => $allZones], $locale),
            'subject_level' => $zone ? 'zone' : 'conference',
            'reference_no' => $form->key.'-'.$period->id.($zone ? '-'.$zone->code : ''),
            'status' => 'assembled',
            'submitted_by' => null,
            'submitted_at' => null,
            'received_at' => null,
            'orientation' => 'landscape',
            'sections' => [[
                'key' => 'assembled',
                'title' => $title.' — '.($zone ? $zone->name : 'all '.$allZones),
                'review_panel' => false,
                'tables' => [['columns' => $columns, 'rows' => $rows]],
            ]],
            'warnings' => [],
        ];
    }

    /**
     * The answer fields of the sheet, in order, with their section: every scalar of the fields
     * sections except markers, printed text and server values (the entity's own name).
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private static function fields(array $definition): array
    {
        $fields = [];
        foreach ($definition['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? $section['items'] ?? [] as $field) {
                if (isset($field['key']) && ! in_array($field['type'] ?? '', ['heading', 'blank', 'static_text', 'auto'], true)) {
                    $fields[] = [(string) $section['key'], $field];
                }
            }
        }

        return $fields;
    }

    /** The period's sent reports about this level of subject. */
    private static function submissions(Form $form, Period $period, string $subjectType): Collection
    {
        return Submission::query()
            ->where('form_id', $form->id)
            ->where('period_id', $period->id)
            ->where('subject_type', $subjectType)
            ->whereIn('status', ['submitted', 'returned'])
            ->get(['id', 'zone_id', 'district_id', 'answers']);
    }

    /** The districts of a zone listed on the period's start (L17), plus any that sent a report for it. */
    private static function districtsOf(Zone $zone, string $on, int $conferenceId, Collection $submissions): Collection
    {
        $ids = [
            ...StructureTimeline::districtIds($zone->id, $on, $conferenceId),
            ...$submissions->where('zone_id', $zone->id)->pluck('district_id')->filter()->map(fn ($id) => (int) $id)->all(),
        ];

        return District::query()->whereIn('id', array_unique($ids))->orderBy('name')->get();
    }

    /**
     * One printed row: its label says when part of it is missing (never late or on time, D53).
     *
     * @return array{label: string, reports: Collection}
     */
    private static function entry(string $name, Collection $reports, int $expected): array
    {
        $count = $reports->count();
        $suffix = match (true) {
            $count === 0 => ' (not submitted)',
            $expected > 1 && $count < $expected => " ({$count} of {$expected} districts)",
            default => '',
        };

        return ['label' => $name.$suffix, 'reports' => $reports];
    }

    /** One answer, or the sum of a number over several reports (a zone's districts). */
    private static function sum(Collection $reports, string $sectionKey, string $fieldKey): mixed
    {
        if ($reports->count() === 1) {
            return $reports->first()->answers[$sectionKey][$fieldKey] ?? null;
        }
        $values = $reports->map(fn (Submission $s) => $s->answers[$sectionKey][$fieldKey] ?? null)->filter(fn ($v) => is_numeric($v));

        return $values->isEmpty() ? null : $values->sum();
    }

    private static function cell(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return is_numeric($value) ? number_format((float) $value) : (string) $value;
    }
}
