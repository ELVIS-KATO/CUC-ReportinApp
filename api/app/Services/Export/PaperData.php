<?php

namespace App\Services\Export;

use App\Forms\LabelTokens;
use App\Forms\Rating;
use App\Forms\Visibility;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\GivingAccess;
use App\Services\SectionVisibility;
use App\Services\SignOffService;
use App\Services\Translations\FormLabels;
use Carbon\CarbonImmutable;

/**
 * Normalises a submission (definition + stored answers) into one print model that
 * both the PDF Blade view and the Excel export render. Every layout collapses to
 * a list of tables: columns (header labels) + rows (display cells).
 */
final class PaperData
{
    /** The language labels print in while a print is built (L11; English fallback per label). */
    private static string $locale = 'en';

    /** @return array<string, mixed> */
    public static function build(Submission $submission, ?User $viewer = null, string $locale = 'en'): array
    {
        return self::inLocale($locale, fn () => self::model($submission, $viewer, $locale));
    }

    /** @return array<string, mixed> */
    private static function model(Submission $submission, ?User $viewer, string $locale): array
    {
        $definition = $submission->formVersion->definition;
        $answers = $submission->answers ?? [];
        // visible_if (L107): hidden items never print; their values stay stored. Decided on the
        // full answers, before the viewer's section cut.
        $definition = Visibility::trim($definition, $answers);
        if ($viewer !== null) {
            // Section visibility (§10): the export shows only what this viewer may see.
            [$definition, $answers] = SectionVisibility::filter($definition, $answers, $viewer, $submission);
            // D2: an export that carries per-member giving is a read, audited once.
            if (GivingAccess::givingSections($definition) !== []) {
                GivingAccess::record($viewer, $submission, 'export');
            }
        }
        // Saved form-label translations (L11), then D30, D72: the print shows the period's real
        // months and year, exactly like the paper view.
        $definition = FormLabels::overlay($definition, $submission->form->key, (int) $submission->conference_id);
        $definition = LabelTokens::apply($definition, $submission->period);

        $sections = [];
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['layout'] ?? null) === 'sign_off') {
                continue; // no answers; the paper model draws the confirmations (L109, stage B3)
            }
            $sections[] = self::section($section, $answers[$section['key']] ?? null);
        }

        $submitRevision = SubmissionRevision::query()
            ->where('submission_id', $submission->id)
            ->whereIn('action', ['submit', 'resubmit'])
            ->latest('version')
            ->first();
        $warnings = collect($submitRevision?->snapshot['warnings'] ?? [])
            ->map(fn ($w) => [
                'message' => $w['message'] ?? '',
                'note' => $submitRevision?->snapshot['warning_notes'][$w['id'] ?? ''] ?? null,
            ])
            ->values()
            ->all();

        return [
            ...Letterhead::for((int) $submission->conference_id, $locale),
            'form_title' => self::label($definition['title'] ?? null) ?: $submission->form->key,
            'period_label' => $submission->period?->label ?? '',
            'subject' => $submission->church ? $submission->church->name.' ('.$submission->district?->name.')' : ($submission->district?->name ?? $submission->zone?->name ?? ''),
            'subject_level' => $submission->subject_type,
            'reference_no' => $submission->reference_no ?? '—',
            'status' => $submission->status,
            'submitted_by' => $submission->submitter?->name,
            'submitted_at' => $submission->submitted_at?->format('Y-m-d H:i'),
            'received_at' => $submission->received_at?->format('Y-m-d H:i'),
            // D50: an edited report says so (never "late" or "on time", D53).
            'edited' => $submission->edit_count > 0 ? [
                'count' => $submission->edit_count,
                'at' => $submission->last_edited_at?->format('Y-m-d H:i'),
                'by' => $submission->lastEditor?->name,
            ] : null,
            'sign_off' => $submission->form->requires_sign_off ? SignOffService::summary($submission) : null,
            'orientation' => ($definition['print']['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait',
            'sections' => $sections,
            'warnings' => $warnings,
        ];
    }

    /** A label in the print's language, falling back to English. */
    public static function label(mixed $label): string
    {
        return FormLabels::text($label, self::$locale);
    }

    /** Runs $callback with labels printing in $locale (the assembled export). */
    public static function inLocale(string $locale, callable $callback): mixed
    {
        $previous = self::$locale;
        self::$locale = $locale;
        try {
            return $callback();
        } finally {
            self::$locale = $previous;
        }
    }

    /** @return array<string, mixed> one rendered section: title + list of {caption, columns, rows} tables */
    private static function section(array $section, mixed $data): array
    {
        $tables = [];
        $layout = $section['layout'] ?? 'fields';

        switch ($layout) {
            case 'fields':
            case 'narrative':
            case 'declaration':
                $tables[] = self::labelValueTable($section['fields'] ?? [], is_array($data) ? $data : []);
                break;
            case 'two_column_items':
                $tables[] = self::labelValueTable($section['items'] ?? [], is_array($data) ? $data : []);
                break;
            case 'table':
                $tables[] = self::tableRowsTable($section, is_array($data) ? $data : []);
                break;
            case 'matrix':
            case 'church_table':
                $tables[] = self::gridTable($section, is_array($data) ? $data : []);
                break;
            case 'repeating_table':
                $tables[] = self::repeatingTable($section, is_array($data) ? $data : []);
                break;
            case 'blocks':
                foreach ((array) $data as $blockKey => $block) {
                    if (! is_array($block) || str_starts_with((string) $blockKey, '_totals')) {
                        continue;
                    }
                    $caption = $block['_church_name'] ?? ($blockKey === '_district' ? 'Whole district' : ucfirst(str_replace('_', ' ', (string) $blockKey)));
                    foreach (Visibility::trimSections($section['block_sections'] ?? [], $block) as $inner) {
                        $innerTables = self::section($inner, $block[$inner['key']] ?? null)['tables'];
                        foreach ($innerTables as $t) {
                            $t['caption'] = $caption.(isset($t['caption']) ? ' — '.$t['caption'] : '');
                            $tables[] = $t;
                        }
                    }
                }
                break;
        }

        return [
            'key' => $section['key'],
            'title' => self::sectionTitle($section),
            'review_panel' => ! empty($section['review_panel']),
            'tables' => $tables,
        ];
    }

    /** Schema v2 keeps the letter apart (L107); the print shows "A. TITLE" as the paper does. */
    private static function sectionTitle(array $section): string
    {
        $title = self::label($section['title'] ?? null);
        $letter = $section['letter'] ?? null;
        if (! is_string($letter) || $letter === '' || str_starts_with($title, $letter.'. ')) {
            return $title; // a saved translation may already carry the letter
        }

        return $title === '' ? $letter.'.' : $letter.'. '.$title;
    }

    /** fields/items → two-column "item / value" table. */
    private static function labelValueTable(array $fields, array $data): array
    {
        $rows = [];
        foreach ($fields as $field) {
            $type = $field['type'] ?? 'text';
            if (in_array($type, ['heading', 'blank', 'static_text'], true)) {
                if ($type !== 'blank') {
                    $rows[] = ['*heading*', self::label($field['text'] ?? $field['label'] ?? null)];
                }

                continue;
            }
            $text = ($field['no'] ?? '') !== '' ? ($field['no'].'. ') : '';
            $text .= self::label($field['label'] ?? null);
            $rows[] = [$text, self::value($field, $data[$field['key']] ?? null)];
        }

        return ['columns' => ['Item', 'Value'], 'rows' => $rows];
    }

    /** table layout: fixed rows, each row label + value. */
    private static function tableRowsTable(array $section, array $data): array
    {
        $rows = [];
        foreach ($section['rows'] ?? [] as $row) {
            $type = $row['type'] ?? 'integer';
            if (in_array($type, ['heading', 'blank', 'static_text'], true)) {
                if ($type !== 'blank') {
                    $rows[] = ['*heading*', self::label($row['text'] ?? $row['label'] ?? null)];
                }

                continue;
            }
            $text = ($row['no'] ?? '') !== '' ? ($row['no'].'. ') : '';
            $text .= self::label($row['label'] ?? null);
            $rows[] = [$text, self::value($row, $data[$row['key']] ?? null)];
        }

        return ['columns' => ['Item', 'Value'], 'rows' => $rows];
    }

    /** matrix + church_table → header rows + data rows + totals row. */
    private static function gridTable(array $section, array $data): array
    {
        $columns = $section['columns'] ?? [];
        $header = [self::label($section['row_label_column'] ?? null) ?: ' '];
        foreach ($columns as $c) {
            $header[] = self::label($c['label'] ?? null);
        }

        // Optional second header row: the group label sits over its first column.
        $groupHeader = null;
        if ($groups = $section['column_groups'] ?? []) {
            $labels = [];
            foreach ($groups as $g) {
                foreach ($g['columns'] as $col) {
                    $labels[$col] = self::label($g['label'] ?? null);
                }
            }
            $groupHeader = [' '];
            $last = null;
            foreach ($columns as $c) {
                $l = $labels[$c['key']] ?? '';
                $groupHeader[] = $l !== $last ? $l : '';
                $last = $l;
            }
        }

        $rowKeys = $section['layout'] === 'church_table'
            ? array_keys(array_filter($data, fn ($k) => $k !== '_totals', ARRAY_FILTER_USE_KEY))
            : array_map(fn ($r) => $r['key'], $section['rows'] ?? []);

        $rows = [];
        foreach ($rowKeys as $rowKey) {
            $row = $data[$rowKey] ?? null;
            $name = $row['_church_name']
                ?? collect($section['rows'] ?? [])->firstWhere('key', $rowKey)['label'] ?? $rowKey;
            $name = self::label(is_array($name) ? $name : ['en' => $name]);
            $cells = [$name];
            foreach ($columns as $c) {
                $cells[] = self::value($c, is_array($row) ? ($row[$c['key']] ?? null) : null);
            }
            $rows[] = $cells;
        }

        if (isset($data['_totals']) && is_array($data['_totals'])) {
            $cells = ['*totals*'.(self::label($section['totals_label'] ?? null) ?: 'Total')];
            foreach ($columns as $c) {
                $cells[] = self::value($c, $data['_totals'][$c['key']] ?? null);
            }
            $rows[] = $cells;
        }

        return ['columns' => $header, 'group_header' => $groupHeader, 'rows' => $rows];
    }

    private static function repeatingTable(array $section, array $data): array
    {
        $columns = $section['columns'] ?? [];
        $header = ['No.'];
        foreach ($columns as $c) {
            $header[] = self::label($c['label'] ?? null);
        }

        $rows = [];
        $i = 0;
        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }
            $cells = [(string) ++$i];
            foreach ($columns as $c) {
                $cells[] = self::value($c, $row[$c['key']] ?? null);
            }
            $rows[] = $cells;
        }

        return ['columns' => $header, 'rows' => $rows];
    }

    /** Display value per field type — matches the app renderer's formatting. */
    private static function value(array $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $type = $field['type'] ?? 'text';
        if (in_array($type, ['yes_no', 'declaration'], true)) {
            return in_array($value, [true, 'true', 'yes', 1, '1'], true) ? 'Yes' : 'No';
        }
        if ($type === 'currency' && is_numeric($value)) {
            return number_format((float) $value, 0);
        }
        if (in_array($type, ['single_choice', 'multi_choice', 'checkbox_group'], true)) {
            // The option's label prints, in the print's language; an unknown value prints as stored.
            $labels = [];
            foreach ((array) ($field['options'] ?? []) as $option) {
                if (is_array($option) && isset($option['value'])) {
                    $labels[(string) $option['value']] = self::label($option['label'] ?? $option['value']);
                }
            }
            $values = is_array($value) ? $value : [$value];

            return implode(', ', array_map(fn ($v) => is_scalar($v) ? ($labels[(string) $v] ?? (string) $v) : '', $values));
        }
        if ($type === 'month' && is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return CarbonImmutable::createFromFormat('!Y-m', $value)->locale(self::$locale)->translatedFormat('F Y');
        }
        if ($type === 'rating' && is_numeric($value)) {
            [, $max] = Rating::scale($field);

            return $value.' / '.$max;
        }

        if (is_array($value)) {
            // Structured values (choice lists, coordinate pairs, nested cells) render joined.
            return implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value));
        }

        return (string) $value;
    }
}
