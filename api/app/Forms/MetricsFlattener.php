<?php

namespace App\Forms;

/**
 * Flattens submitted answers into metric rows — the only thing dashboards and
 * exports ever read. Every numeric scalar leaf becomes one metric:
 *  - scalar fields:            field_key = key, row_key null
 *  - matrix/church-table cell: field_key = column key, row_key = row key
 *  - repeating-table cell:     field_key = column key, row_key = 'row<index>'
 *  - totals rows:              row_key '_totals'
 * Text values are kept in value_text (dashboards mostly read numbers, but a few
 * indicators are textual).
 */
final class MetricsFlattener
{
    /**
     * @param  array<string, mixed>  $answers  recalculated answers
     * @param  array<string, int>  $churchIdsByRowKey  for church tables: row key => church id
     * @return list<array{field_key: string, row_key: ?string, church_id: ?int, value_num: ?float, value_text: ?string}>
     */
    public static function flatten(Definition $definition, array $answers, array $churchIdsByRowKey = []): array
    {
        $metrics = [];
        $numericTypes = ['integer', 'decimal', 'percent', 'currency', 'calculated', 'rating'];

        foreach ($definition->sections() as $section) {
            if (! empty($section['review_panel'])) {
                continue; // office-use panels are not report metrics
            }
            $sectionKey = $section['key'];
            $layout = $section['layout'];
            $sectionAnswers = $answers[$sectionKey] ?? null;
            if (! is_array($sectionAnswers)) {
                continue;
            }

            // Blocks: each active block flattens like its own mini-form; the block
            // key becomes the row key (inner rows become "block/row").
            if ($layout === 'blocks') {
                $inner = $definition->blockDefinition($section);
                foreach (Blocks::activeKeys($section, $answers) as $blockKey) {
                    $block = $answers[$sectionKey][$blockKey] ?? null;
                    if (! is_array($block)) {
                        continue;
                    }
                    $churchId = $churchIdsByRowKey[$sectionKey.'.'.$blockKey] ?? null;
                    foreach (self::flatten($inner, $block, []) as $metric) {
                        $metric['row_key'] = $metric['row_key'] === null
                            ? (string) $blockKey
                            : $blockKey.'/'.$metric['row_key'];
                        $metric['church_id'] = $churchId;
                        $metrics[] = $metric;
                    }
                }

                continue;
            }

            if (in_array($layout, ['matrix', 'church_table', 'repeating_table'], true)) {
                $columns = array_filter(
                    $definition->columnsOf($section),
                    fn ($c) => in_array($c['type'] ?? 'integer', $numericTypes, true) || ! empty($c['calc']),
                );
                foreach ($sectionAnswers as $rowKey => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    foreach ($columns as $column) {
                        $value = $row[$column['key']] ?? null;
                        if ($value === null || $value === '') {
                            continue;
                        }
                        $metrics[] = self::metric(
                            $sectionKey.'.'.$column['key'],
                            (string) $rowKey,
                            $churchIdsByRowKey[$sectionKey.'.'.$rowKey] ?? null,
                            $value,
                        );
                    }
                }

                continue;
            }

            // Scalar-field layouts: walk the definition fields and pull stored values.
            foreach ($section['rows'] ?? [] as $row) {
                self::pushScalar($metrics, $row, $sectionKey, $sectionAnswers, $numericTypes);
            }
            foreach ($section['fields'] ?? [] as $field) {
                self::pushScalar($metrics, $field, $sectionKey, $sectionAnswers, $numericTypes);
            }
            foreach ($section['items'] ?? [] as $item) {
                self::pushScalar($metrics, $item, $sectionKey, $sectionAnswers, $numericTypes);
            }
        }

        return $metrics;
    }

    private static function pushScalar(array &$metrics, array $field, string $sectionKey, array $sectionAnswers, array $numericTypes): void
    {
        if (in_array($field['type'] ?? null, ['heading', 'blank', 'static_text'], true) || empty($field['key'])) {
            return;
        }
        $value = $sectionAnswers[$field['key']] ?? null;
        if ($value === null || $value === '') {
            return;
        }
        $isNumericType = in_array($field['type'] ?? 'integer', $numericTypes, true) || ! empty($field['calc']);
        if (! $isNumericType && ! is_string($value)) {
            return;
        }
        $metrics[] = self::metric($sectionKey.'.'.$field['key'], null, null, $value);
    }

    private static function metric(string $fieldKey, ?string $rowKey, ?int $churchId, mixed $value): array
    {
        $isNum = is_int($value) || is_float($value) || (is_string($value) && is_numeric($value));

        return [
            'field_key' => $fieldKey,
            'row_key' => $rowKey,
            'church_id' => $churchId,
            'value_num' => $isNum ? (float) $value : null,
            'value_text' => $isNum ? null : (string) $value,
        ];
    }
}
