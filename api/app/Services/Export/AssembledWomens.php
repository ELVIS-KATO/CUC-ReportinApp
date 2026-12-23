<?php

namespace App\Services\Export;

use App\Forms\LabelTokens;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\Zone;

/**
 * womens_ministries_q is a zone-subject form — the department's print/export assembles
 * the five zone rows (KMZ, CKZ, SKZ, EKZ, SBS — zone sort order) plus a totals row
 * (spec 10.6). Produces the same PaperData shape so the shared blades render it.
 */
final class AssembledWomens
{
    /** @return array<string, mixed> */
    public static function build(Form $form, Period $period): array
    {
        $definition = LabelTokens::apply($form->currentVersion?->definition ?? [], $period);

        $fields = [];
        foreach ($definition['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? $section['items'] ?? [] as $field) {
                if (! in_array($field['type'] ?? '', ['heading', 'blank', 'auto'], true)) {
                    $fields[] = $field;
                }
            }
        }

        $columns = ['Zone/Station'];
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
        foreach (Zone::query()->orderBy('sort')->get() as $zone) {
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
            'form_title' => PaperData::label($definition['title'] ?? null) ?: $form->key.' (assembled)',
            'conference' => 'Central Uganda Conference',
            'period_label' => $period->label,
            'subject' => 'All zones',
            'subject_level' => 'conference',
            'reference_no' => $form->key.'-'.$period->id,
            'status' => 'assembled',
            'submitted_by' => null,
            'submitted_at' => null,
            'received_at' => null,
            'logo' => collect(['sda-logo.png', 'sda-logo.placeholder.png'])
                ->map(fn ($n) => resource_path('brand/'.$n))
                ->first(fn ($p) => is_file($p)),
            'orientation' => 'landscape',
            'sections' => [[
                'key' => 'assembled',
                'title' => PaperData::label($definition['title'] ?? null).' — all zones',
                'review_panel' => false,
                'tables' => [['columns' => $columns, 'rows' => $rows]],
            ]],
            'warnings' => [],
        ];
    }
}
