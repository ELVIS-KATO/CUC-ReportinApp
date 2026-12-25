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
 * paper model (L109) as one report, so the shared PDF view and Excel sheet render it.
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
        $columns = [['key' => '_label', 'label' => $firstColumn, 'width' => 3, 'align' => 'left', 'money' => false]];
        foreach ($fields as [, $field]) {
            $label = PaperData::label($field['label'] ?? null);
            $columns[] = [
                'key' => (string) $field['key'],
                'label' => trim(($field['no'] ?? '') !== '' ? $field['no'].'. '.$label : $label),
                'width' => 1,
                'align' => 'right',
                'money' => ($field['type'] ?? null) === 'currency',
            ];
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
            $cells = [['kind' => 'value', 'text' => $entry['label']]];
            foreach ($fields as $i => [$sectionKey, $field]) {
                $value = self::sum($entry['reports'], $sectionKey, $field['key']);
                if ($value !== null && is_numeric($value)) {
                    $totals[$i] = ($totals[$i] ?? 0) + $value;
                    $hasTotals = true;
                }
                $cells[] = self::cell($value, ($field['type'] ?? null) === 'currency');
            }
            $rows[] = ['kind' => 'data', 'cells' => $cells];
        }

        $totalsRow = null;
        if ($hasTotals) {
            $cells = [['kind' => 'heading', 'text' => __('cuc.print.total', [], $locale), 'colspan' => 1]];
            foreach ($fields as $i => [, $field]) {
                $cells[] = [...self::cell($totals[$i] ?? 0, ($field['type'] ?? null) === 'currency'), 'kind' => 'calc'];
            }
            $totalsRow = ['cells' => $cells];
        }

        $allZones = mb_strtolower(Terms::get($conferenceId, 'level.zone.other', $locale));
        $title = PaperData::label($definition['title'] ?? null);
        $font = $definition['print']['font_pt'] ?? 9;

        return [
            'model' => PaperData::MODEL,
            'locale' => $locale,
            'form' => ['key' => $form->key, 'version' => (int) ($version?->version ?? 0), 'entry_mode' => $definition['entry_mode'] ?? 'district'],
            'submission' => ['id' => null, 'status' => 'assembled', 'revision' => null, 'latest_revision' => null],
            'page' => PaperData::page(['print' => ['orientation' => 'landscape', 'font_pt' => $font]]),
            'letterhead' => [
                'conference' => $letterhead['conference'],
                'lines' => $letterhead['letterhead'],
                'logo_url' => null,
                'office_use_label' => $letterhead['office_use_label'],
            ],
            'title' => $title ?: $form->key.' (assembled)',
            'subtitle' => null,
            'title_block' => [],
            'meta' => [
                'period' => $period->label,
                'subject' => $zone ? $zone->name : __('cuc.print.all_of', ['levels' => $allZones], $locale),
                'subject_level' => $zone ? 'zone' : 'conference',
                'submitted_by' => null,
                'submitted_at' => null,
                'received_at' => null,
            ],
            'blocks' => [
                ['kind' => 'section_title', 'section' => 'assembled', 'block' => null, 'caption' => false, 'letter' => null,
                    'title' => $title.' — '.($zone ? $zone->name : 'all '.$allZones), 'instructions' => null,
                    'page_break_before' => false, 'keep_together' => false, 'review_panel' => false],
                ['kind' => 'table', 'section' => 'assembled', 'block' => null, 'repeat_header' => true, 'columns' => $columns,
                    'header_rows' => [array_map(fn ($c) => ['text' => $c['label'], 'colspan' => 1, 'rowspan' => 1], $columns)],
                    'rows' => $rows, 'totals' => $totalsRow],
            ],
            'footer' => [
                'reference_no' => $form->key.'-'.$period->id.($zone ? '-'.$zone->code : ''),
                'version' => null,
                'verify' => null,
                'edited' => null,
                'text' => $letterhead['footer_text'] !== '' ? $letterhead['footer_text'] : null,
            ],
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

    /** A cell of the sheet: a number keeps its value for Excel (L111); blank prints dotted. */
    private static function cell(mixed $value, bool $money = false): array
    {
        if ($value === null || $value === '') {
            return ['kind' => 'dotted', 'text' => null];
        }
        if (is_numeric($value)) {
            return ['kind' => 'value', 'text' => number_format((float) $value), 'num' => $value + 0, 'money' => $money];
        }

        return ['kind' => 'value', 'text' => (string) $value];
    }
}
