<?php

namespace App\Forms;

/**
 * The metric field keys a definition produces (what MetricsFlattener writes as `field_key`):
 * `<section>.<column>` for matrix, church and repeating tables, `<section>.<field>` for scalar
 * layouts. Used to validate and offer dashboard figure sources (D81, L9, L55).
 *
 * Each field records its type (a calculated field reports `calculated` unless it has a numeric
 * type) and where its total is read (`read`):
 *  - `scalar`: a field of a scalar layout, read where the metric has no row (`row_key IS NULL`);
 *  - `total`:  a table column with `"total": "sum"`, read from the `_totals` row;
 *  - null:     a table column without a totals row (it would always read zero as a figure).
 */
final class MetricFields
{
    public const SCALAR = 'scalar';

    public const TOTAL = 'total';

    private const NUMERIC = ['integer', 'decimal', 'percent', 'currency', 'calculated', 'rating'];

    private const TABLES = ['matrix', 'church_table', 'repeating_table'];

    /**
     * field_key => what it is, in definition order.
     *
     * @return array<string, array{type: string, read: ?string, label: ?array, section_label: ?array}>
     */
    public static function of(array $definition): array
    {
        $out = [];
        foreach ($definition['sections'] ?? [] as $section) {
            $key = $section['key'] ?? null;
            if (! is_string($key) || ! empty($section['review_panel']) || ($section['layout'] ?? null) === 'blocks') {
                continue;
            }
            $table = in_array($section['layout'] ?? null, self::TABLES, true);
            $items = $table
                ? ($section['columns'] ?? [])
                : [...($section['rows'] ?? []), ...($section['fields'] ?? []), ...($section['items'] ?? [])];
            foreach ($items as $item) {
                if (! is_array($item) || ! isset($item['key']) || in_array($item['type'] ?? null, ['heading', 'blank', 'static_text'], true)) {
                    continue;
                }
                $type = $item['type'] ?? 'integer';
                if (! empty($item['calc']) && ! in_array($type, self::NUMERIC, true)) {
                    $type = 'calculated';
                }
                $out[$key.'.'.$item['key']] = [
                    'type' => (string) $type,
                    'read' => $table ? (($item['total'] ?? null) === 'sum' ? self::TOTAL : null) : self::SCALAR,
                    'label' => is_array($item['label'] ?? null) ? $item['label'] : null,
                    'section_label' => is_array($section['title'] ?? null) ? $section['title'] : null,
                ];
            }
        }

        return $out;
    }

    public static function isNumeric(string $type): bool
    {
        return in_array($type, self::NUMERIC, true);
    }

    /** Whether a field of this type can feed a figure of this kind (`number` or `money`). */
    public static function fits(string $kind, string $type): bool
    {
        return $kind === 'money' ? $type === 'currency' : self::isNumeric($type);
    }

    public static function hasChurchTable(array $definition): bool
    {
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['layout'] ?? null) === 'church_table') {
                return true;
            }
        }

        return false;
    }
}
