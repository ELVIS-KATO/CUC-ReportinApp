<?php

namespace App\Forms;

use InvalidArgumentException;

/**
 * A decoded form definition (the versioned JSON document of spec section 9).
 * Validates structure on construction and provides iteration over every input
 * and calculated field with enough metadata to render, recalculate, check
 * completeness and flatten into metrics.
 *
 * Schema v2 (docs/form-definition-v2.md): field types and layouts are listed in
 * DefinitionValidator, the one validator shared with the form builder. A
 * church_table may set `card_layout` to render one compact card per church row
 * instead of a wide table, and `require_church_rows` to block submission when
 * the subject's church register is empty.
 */
final class Definition
{
    public const FIELD_TYPES = DefinitionValidator::FIELD_TYPES;

    public const LAYOUTS = DefinitionValidator::LAYOUTS;

    /** @var array<string, mixed> the definition as schema v2 */
    public readonly array $data;

    /**
     * A v1 document is upgraded first (L106): the engine only ever sees schema v2.
     *
     * @param  array<string, mixed>  $data
     */
    public function __construct(array $data)
    {
        $this->data = DefinitionUpgrader::toV2($data);
        $this->validate();
    }

    public function entryMode(): string
    {
        return $this->data['entry_mode'] ?? 'district';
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

            // Row markers (heading, blank) have no key and no answer, wherever they sit.
            foreach ([...($section['fields'] ?? []), ...($section['items'] ?? [])] as $field) {
                if (! self::isMarker($field)) {
                    $out[] = $this->normaliseField($field, $sectionKey, $layout);
                }
            }
            foreach ($section['rows'] ?? [] as $row) {
                if (self::isMarker($row) || $layout === 'repeating_table') {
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
            'schema_version' => DefinitionUpgrader::VERSION,
            'key' => $this->data['key'].'/'.$section['key'],
            'cycle' => $this->data['cycle'],
            'entry_mode' => $this->entryMode(),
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

    private static function isMarker(mixed $element): bool
    {
        return ! is_array($element) || in_array($element['type'] ?? null, DefinitionValidator::MARKER_TYPES, true);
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
            'visible_if' => $field['visible_if'] ?? null,
            'step' => $field['step'] ?? null,
        ];
    }

    private function validate(): void
    {
        // Structural rules only (D45): the full v2 rules run where a definition is published (the
        // form builder, FormSeeder); a version published under the older rules must still load.
        $issues = DefinitionValidator::structural($this->data);
        if ($issues !== []) {
            $key = is_scalar($this->data['key'] ?? null) ? (string) $this->data['key'] : '?';
            $first = $issues[0];
            $where = $first['path'] !== null ? " at {$first['path']}" : '';
            throw new InvalidArgumentException("Form '{$key}'{$where}: {$first['message']} ({$first['code']})");
        }
    }
}
