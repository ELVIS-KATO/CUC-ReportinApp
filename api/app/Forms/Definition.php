<?php

namespace App\Forms;

use App\Forms\Formula\FormulaException;
use App\Forms\Formula\Parser;
use App\Services\ReportingRules;
use InvalidArgumentException;

/**
 * A decoded form definition (the versioned JSON document of spec section 9).
 * Validates structure on construction and provides iteration over every input
 * and calculated field with enough metadata to render, recalculate, check
 * completeness and flatten into metrics.
 *
 * Field types: integer, decimal, percent, currency, text, long_text, date, yes_no,
 * single_choice, multi_choice, attachment, auto, calculated, declaration.
 * Layouts: fields, table, repeating_table, church_table, two_column_items, matrix,
 * blocks, narrative. A church_table may set `card_layout` to render one compact
 * card per church row instead of a wide table, and `require_church_rows` to
 * block submission when the subject's church register is empty.
 */
final class Definition
{
    public const FIELD_TYPES = [
        'integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date',
        'yes_no', 'single_choice', 'multi_choice', 'attachment', 'auto', 'calculated', 'declaration',
    ];

    public const LAYOUTS = [
        'fields', 'table', 'repeating_table', 'church_table', 'two_column_items', 'matrix', 'blocks', 'narrative',
    ];

    /** @param array<string, mixed> $data */
    public function __construct(public readonly array $data)
    {
        $this->validate();
    }

    public function key(): string
    {
        return $this->data['key'];
    }

    public function cycle(): string
    {
        return $this->data['cycle'];
    }

    public function subjectLevel(): string
    {
        return $this->data['subject_level'] ?? 'district';
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        return $this->data['sections'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function checks(): array
    {
        return $this->data['checks'] ?? [];
    }

    /**
     * Every input or calculated scalar field, flattened. Each item:
     * [key, type, section_key, layout, label, required, zero, na, calc, prefill,
     *  read_only, table (the storing table key|null), column (matrix column key|null),
     *  options, blank_as_zero, min_rows/printed_rows are section-level]
     *
     * Scalar keys are unique across the whole form (validated). Matrix/church-table
     * cells are NOT yielded here — they are addressed by row and column; use columnsOf().
     *
     * @return list<array<string, mixed>>
     */
    public function fields(): array
    {
        $out = [];
        foreach ($this->sections() as $section) {
            $layout = $section['layout'];
            $sectionKey = $section['key'];

            if (in_array($layout, ['matrix', 'church_table'], true)) {
                // Cells are keyed row x column; only non-input row-level extras surface as scalars.
                continue;
            }

            foreach ($section['fields'] ?? [] as $field) {
                $out[] = $this->normaliseField($field, $sectionKey, $layout);
            }
            foreach ($section['items'] ?? [] as $field) {
                $out[] = $this->normaliseField($field, $sectionKey, $layout);
            }
            foreach ($section['rows'] ?? [] as $row) {
                if (($row['type'] ?? null) === 'heading' || ($row['type'] ?? null) === 'blank') {
                    continue;
                }
                if ($layout === 'repeating_table') {
                    continue; // repeating rows are column-defined, not scalar fields
                }
                $out[] = $this->normaliseField($row, $sectionKey, $layout);
            }
        }

        return $out;
    }

    /**
     * Columns of a matrix, church_table or repeating_table section.
     *
     * @return list<array<string, mixed>>
     */
    public function columnsOf(array $section): array
    {
        return $section['columns'] ?? [];
    }

    /**
     * Every calculated target: scalar calc fields plus calculated matrix columns.
     * Items carry where to write the result:
     *  - scalar:   ['kind' => 'scalar', 'key', 'expr', 'blank_as_zero']
     *  - column:   ['kind' => 'column', 'section', 'column', 'expr', 'per_row' => true, 'blank_as_zero']
     *  - totals:   ['kind' => 'totals_row', 'section', 'column', 'expr' => 'sumcol implicit']
     *
     * @return list<array<string, mixed>>
     */
    public function calculated(): array
    {
        $out = [];
        foreach ($this->fields() as $field) {
            if (! empty($field['calc'])) {
                $out[] = [
                    'kind' => 'scalar',
                    'key' => $field['key'],
                    'expr' => $field['calc'],
                    'blank_as_zero' => $field['blank_as_zero'] ?? false,
                ];
            }
        }
        foreach ($this->sections() as $section) {
            if (! in_array($section['layout'], ['matrix', 'church_table', 'repeating_table'], true)) {
                continue;
            }
            foreach ($this->columnsOf($section) as $column) {
                if (! empty($column['calc'])) {
                    $out[] = [
                        'kind' => 'column',
                        'section' => $section['key'],
                        'column' => $column['key'],
                        'expr' => $column['calc'],
                        'per_row' => true,
                        'blank_as_zero' => $column['blank_as_zero'] ?? false,
                    ];
                }
                if (! empty($column['total']) && $column['total'] === 'sum') {
                    $out[] = [
                        'kind' => 'totals_row',
                        'section' => $section['key'],
                        'column' => $column['key'],
                    ];
                }
            }
        }

        return $out;
    }

    /** Row-level checks inside table sections (evaluated once per row, row scope active). */
    public function rowChecks(): array
    {
        $out = [];
        foreach ($this->sections() as $section) {
            foreach ($section['row_checks'] ?? [] as $check) {
                $check['section'] = $section['key'];
                $out[] = $check;
            }
        }

        return $out;
    }

    /**
     * Inner sections of a `blocks` layout — the block's own mini-form
     * (scalar sections and tables, evaluated once per church/district block).
     *
     * @return list<array<string, mixed>>
     */
    public function blockSections(array $section): array
    {
        return $section['block_sections'] ?? [];
    }

    /** The block content of a `blocks` section as a standalone definition. */
    public function blockDefinition(array $section): self
    {
        return new self([
            'key' => $this->data['key'].'/'.$section['key'],
            'cycle' => $this->data['cycle'],
            'sections' => $this->blockSections($section),
        ]);
    }

    /** Checks evaluated once per active block of a `blocks` section (block scope). */
    public function blockChecks(): array
    {
        $out = [];
        foreach ($this->sections() as $section) {
            if ($section['layout'] !== 'blocks') {
                continue;
            }
            foreach ($section['block_checks'] ?? [] as $check) {
                $check['section'] = $section['key'];
                $out[] = $check;
            }
        }

        return $out;
    }

    /**
     * Scalar fields with a `default_expr`: a computed starting value that stays
     * editable — filled only while the field is blank (land summary counts).
     *
     * @return list<array{key: string, section_key: string, expr: string}>
     */
    public function defaulted(): array
    {
        $out = [];
        foreach ($this->fields() as $field) {
            if (! empty($field['default_expr'])) {
                $out[] = ['key' => $field['key'], 'section_key' => $field['section_key'], 'expr' => $field['default_expr']];
            }
        }

        return $out;
    }

    private function normaliseField(array $field, string $sectionKey, string $layout): array
    {
        return [
            'key' => $field['key'],
            'type' => $field['type'] ?? 'integer',
            'section_key' => $sectionKey,
            'layout' => $layout,
            'label' => $field['label'] ?? [],
            'required' => $field['required'] ?? false,
            'zero' => $field['zero'] ?? 'allowed',
            'na' => $field['na'] ?? false,
            'calc' => $field['calc'] ?? null,
            'prefill' => $field['prefill'] ?? null,
            'read_only' => $field['read_only'] ?? false,
            'options' => $field['options'] ?? null,
            'blank_as_zero' => $field['blank_as_zero'] ?? false,
            'min' => $field['min'] ?? null,
            'max' => $field['max'] ?? null,
            'default_expr' => $field['default_expr'] ?? null,
        ];
    }

    private function validate(): void
    {
        foreach (['key', 'cycle', 'sections'] as $required) {
            if (empty($this->data[$required])) {
                throw new InvalidArgumentException("Form definition is missing '{$required}'");
            }
        }
        // D59 (weekly), D32/D39 (annual): every reporting cycle the periods are generated for.
        if (! in_array($this->data['cycle'], ReportingRules::CYCLES, true)) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': unknown cycle '{$this->data['cycle']}'");
        }

        $keys = [];
        $sectionKeys = [];
        foreach ($this->sections() as $section) {
            $this->validateSection($section, $keys);
            if (in_array($section['key'], $sectionKeys, true)) {
                throw new InvalidArgumentException("Form '{$this->data['key']}': duplicate section key '{$section['key']}'");
            }
            $sectionKeys[] = $section['key'];
        }
        foreach ($this->checks() as $check) {
            $this->validateCheck($check);
        }
    }

    /** @param list<string> $keys */
    private function validateSection(array $section, array &$keys): void
    {
        if (empty($section['key']) || empty($section['layout'])) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': every section needs key and layout");
        }
        if (! in_array($section['layout'], self::LAYOUTS, true)) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': unknown layout '{$section['layout']}'");
        }

        foreach ($section['rows'] ?? [] as $row) {
            $this->validateFieldKeys($row, $keys);
        }
        foreach ($section['fields'] ?? [] as $field) {
            $this->validateFieldKeys($field, $keys);
        }
        foreach ($section['items'] ?? [] as $item) {
            $this->validateFieldKeys($item, $keys);
        }
        foreach ($this->columnsOf($section) as $column) {
            if (empty($column['key'])) {
                throw new InvalidArgumentException("Form '{$this->data['key']}': table column missing key");
            }
            $this->validateType($column);
            $this->validateExpr($column['calc'] ?? null, "column '{$column['key']}'");
        }
        foreach ($section['row_checks'] ?? [] as $check) {
            $this->validateCheck($check);
        }
        foreach ($section['block_checks'] ?? [] as $check) {
            $this->validateCheck($check);
        }
        foreach ($section['block_sections'] ?? [] as $inner) {
            if (($inner['layout'] ?? null) === 'blocks' || ($inner['layout'] ?? null) === 'church_table') {
                throw new InvalidArgumentException("Form '{$this->data['key']}': blocks cannot nest blocks or church tables");
            }
            $this->validateSection($inner, $keys);
        }
    }

    /** @param list<string> $keys */
    private function validateFieldKeys(array $field, array &$keys): void
    {
        if (in_array($field['type'] ?? null, ['heading', 'blank'], true)) {
            return;
        }
        if (empty($field['key'])) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': field missing key");
        }
        if (in_array($field['key'], $keys, true)) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': duplicate field key '{$field['key']}'");
        }
        $keys[] = $field['key'];
        $this->validateType($field);
        $this->validateExpr($field['calc'] ?? null, "field '{$field['key']}'");
    }

    private function validateType(array $field): void
    {
        $type = $field['type'] ?? 'integer';
        if (! in_array($type, self::FIELD_TYPES, true)) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': unknown type '{$type}'");
        }
    }

    private function validateExpr(?string $expr, string $where): void
    {
        if ($expr === null) {
            return;
        }
        try {
            Parser::parse($expr);
        } catch (FormulaException $e) {
            throw new InvalidArgumentException("Form '{$this->data['key']}' {$where}: bad formula '{$expr}': {$e->getMessage()}");
        }
    }

    private function validateCheck(array $check): void
    {
        foreach (['id', 'severity', 'expr'] as $required) {
            if (empty($check[$required])) {
                throw new InvalidArgumentException("Form '{$this->data['key']}': check missing '{$required}'");
            }
        }
        if (! in_array($check['severity'], ['error', 'warning'], true)) {
            throw new InvalidArgumentException("Form '{$this->data['key']}': check '{$check['id']}' bad severity");
        }
        $this->validateExpr($check['expr'], "check '{$check['id']}'");
    }
}
