<?php

namespace App\Services;

use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * "Fill from other reports" (D72, L113): figures of the same period that another sent report already
 * holds, offered for the blank cells of this report. The definition names them: a column or field
 * `suggest_from: {form, path}` (docs/form-definition-v2.md 6.3). The app applies a suggestion to a
 * blank cell only and never overwrites a typed value; nothing here changes the report.
 *
 * Sources: the sent (submitted) report of the named form for the same period and subject.
 *  - A church-table column reads `path` = "section.column" from the source's row of the same church
 *    (`_church_id`) in the district's report.
 *  - A scalar field reads `path` = "section.field" (or deeper) from the district's report.
 * The viewer must be allowed to see the source report (ReportScope); a source it may not see, a
 * form of another cycle or a missing figure suggests nothing.
 */
final class FillSuggestions
{
    /** @return list<array{path: string, value: mixed, source: array{form_key: string, reference_no: ?string}}> */
    public static function for(Submission $submission, User $viewer): array
    {
        $submission->loadMissing(['formVersion', 'period']);
        $definition = $submission->formVersion->definition;
        $answers = $submission->answers ?? [];
        $sources = [];
        $cells = [];

        $source = function (string $formKey) use (&$sources, $submission, $viewer): ?Submission {
            if (! array_key_exists($formKey, $sources)) {
                $sources[$formKey] = self::sourceReport($submission, $formKey, $viewer);
            }

            return $sources[$formKey];
        };

        foreach ($definition['sections'] ?? [] as $section) {
            $key = $section['key'] ?? null;
            if (! is_string($key)) {
                continue;
            }
            $layout = $section['layout'] ?? 'fields';
            if ($layout === 'church_table') {
                foreach ($section['columns'] ?? [] as $column) {
                    $from = self::mapping($column);
                    if ($from === null || ! empty($column['calc']) || ! ($report = $source($from['form']))) {
                        continue;
                    }
                    [$sourceSection, $sourceColumn] = array_pad(explode('.', $from['path'], 2), 2, null);
                    if ($sourceColumn === null) {
                        continue;
                    }
                    $byChurch = self::rowsByChurch($report->answers[$sourceSection] ?? null);
                    foreach ($answers[$key] ?? [] as $rowKey => $row) {
                        if ($rowKey === '_totals' || ! is_array($row) || ! isset($row['_church_id'])) {
                            continue;
                        }
                        $value = $byChurch[(int) $row['_church_id']][$sourceColumn] ?? null;
                        if (self::blank($row[$column['key']] ?? null) && self::usable($value)) {
                            $cells[] = self::cell("{$key}.{$rowKey}.{$column['key']}", $value, $report);
                        }
                    }
                }

                continue;
            }
            foreach ([...($section['fields'] ?? []), ...($section['items'] ?? []), ...($layout === 'table' ? ($section['rows'] ?? []) : [])] as $field) {
                $from = is_array($field) ? self::mapping($field) : null;
                if ($from === null || ! isset($field['key']) || ! empty($field['calc']) || ! ($report = $source($from['form']))) {
                    continue;
                }
                $value = data_get($report->answers ?? [], $from['path']);
                if (self::blank($answers[$key][$field['key']] ?? null) && self::usable($value)) {
                    $cells[] = self::cell("{$key}.{$field['key']}", $value, $report);
                }
            }
        }

        return $cells;
    }

    /** @return array{form: string, path: string}|null */
    private static function mapping(array $element): ?array
    {
        $from = $element['suggest_from'] ?? null;
        if (! is_array($from) || ! is_string($from['form'] ?? null) || ! is_string($from['path'] ?? null) || $from['path'] === '') {
            return null;
        }

        return ['form' => $from['form'], 'path' => $from['path']];
    }

    /** The named form's sent report for the same period and district, when the viewer may see it. */
    private static function sourceReport(Submission $submission, string $formKey, User $viewer): ?Submission
    {
        $form = Form::query()->where('key', $formKey)->first();
        if ($form === null || $form->id === $submission->form_id || $submission->district_id === null) {
            return null;
        }
        $report = Submission::query()
            ->where('form_id', $form->id)
            ->where('period_id', $submission->period_id)
            ->where('subject_type', 'district')
            ->where('district_id', $submission->district_id)
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->first();

        return $report !== null && ReportScope::canView($viewer, $report) ? $report : null;
    }

    /** @return array<int, array<string, mixed>> a church table's rows by church id */
    private static function rowsByChurch(mixed $rows): array
    {
        return Collection::make(is_array($rows) ? $rows : [])
            ->filter(fn ($row, $key) => $key !== '_totals' && is_array($row) && isset($row['_church_id']))
            ->keyBy(fn ($row) => (int) $row['_church_id'])
            ->all();
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    private static function usable(mixed $value): bool
    {
        return is_int($value) || is_float($value) || (is_string($value) && $value !== '');
    }

    private static function cell(string $path, mixed $value, Submission $report): array
    {
        return [
            'path' => $path,
            'value' => $value,
            'source' => ['form_key' => $report->form->key, 'reference_no' => $report->reference_no],
        ];
    }
}
