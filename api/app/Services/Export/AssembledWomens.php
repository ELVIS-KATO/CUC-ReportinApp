<?php

namespace App\Services\Export;

use App\Forms\LabelTokens;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\FormLabels;
use App\Services\Translations\Terms;

/**
 * The assembled export of a zone-subject form (spec 10.6; which forms: setting
 * exports.assembled_forms): one row per zone or station, in zone sort order, plus a totals row.
 * Produces the same PaperData shape so the shared blades render it.
 */
final class AssembledWomens
{
    /** @return array<string, mixed> */
    public static function build(Form $form, Period $period, string $locale = 'en'): array
    {
        return PaperData::inLocale($locale, fn () => self::model($form, $period, $locale));
    }

    /** @return array<string, mixed> */
    private static function model(Form $form, Period $period, string $locale): array
    {
        $definition = FormLabels::overlay($form->currentVersion?->definition ?? [], $form->key, (int) $form->conference_id);
        $definition = LabelTokens::apply($definition, $period);
        $letterhead = Letterhead::for((int) $form->conference_id, $locale);
        $levels = $letterhead['level_names'];

        $fields = [];
        foreach ($definition['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? $section['items'] ?? [] as $field) {
                if (! in_array($field['type'] ?? '', ['heading', 'blank', 'auto'], true)) {
                    $fields[] = $field;
                }
            }
        }

        $columns = [$levels['zone'].'/'.$levels['station']];
        foreach ($fields as $field) {
            $columns[] = trim(($field['no'] ?? '') !== '' ? $field['no'].'. '.PaperData::label($field['label'] ?? null) : PaperData::label($field['label'] ?? null));
        }

        $submissions = Submission::query()
            ->where('form_id', $form->id)
            ->where('period_id', $period->id)
            ->where('subject_type', 'zone')
            ->whereIn('status', ['submitted', 'returned'])
            ->get()
            ->keyBy('zone_id');

        $rows = [];
        $totals = array_fill_keys(array_column($fields, 'key'), 0);
        $hasTotals = false;
        // Zones listed on the period's start (L17), plus any that sent a report for it.
        $listed = StructureTimeline::listedZoneIds($period->starts_on->toDateString());
        foreach (Zone::query()->orderBy('sort')->get()->filter(fn (Zone $z) => in_array($z->id, $listed, true) || $submissions->has($z->id)) as $zone) {
            $answers = $submissions->get($zone->id)?->answers ?? [];
            $sectionData = $answers[$definition['sections'][0]['key'] ?? ''] ?? [];
            $cells = [$zone->name];
            foreach ($fields as $field) {
                $v = $sectionData[$field['key']] ?? null;
                if (is_numeric($v)) {
                    $totals[$field['key']] += $v;
                    $hasTotals = true;
                }
                $cells[] = $v === null || $v === '' ? '' : (is_numeric($v) ? number_format((float) $v) : (string) $v);
            }
            $cells[0] = $zone->name.($submissions->has($zone->id) ? '' : ' (not submitted)');
            $rows[] = $cells;
        }

        if ($hasTotals) {
            $cells = ['*totals*Total'];
            foreach ($fields as $field) {
                $cells[] = number_format($totals[$field['key']]);
            }
            $rows[] = $cells;
        }

        return [
            ...$letterhead,
            'form_title' => PaperData::label($definition['title'] ?? null) ?: $form->key.' (assembled)',
            'period_label' => $period->label,
            'subject' => __('cuc.print.all_of', ['levels' => mb_strtolower(Terms::get((int) $form->conference_id, 'level.zone.other', $locale))], $locale),
            'subject_level' => 'conference',
            'reference_no' => $form->key.'-'.$period->id,
            'status' => 'assembled',
            'submitted_by' => null,
            'submitted_at' => null,
            'received_at' => null,
            'orientation' => 'landscape',
            'sections' => [[
                'key' => 'assembled',
                'title' => PaperData::label($definition['title'] ?? null).' — all '.mb_strtolower(Terms::get((int) $form->conference_id, 'level.zone.other', $locale)),
                'review_panel' => false,
                'tables' => [['columns' => $columns, 'rows' => $rows]],
            ]],
            'warnings' => [],
        ];
    }
}
