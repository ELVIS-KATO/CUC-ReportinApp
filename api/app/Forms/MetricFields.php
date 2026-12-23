<?php

namespace App\Forms;

/**
 * The metric field keys a definition produces (what MetricsFlattener writes as `field_key`) with
 * their field type: `<section>.<column>` for matrix, church and repeating tables, `<section>.<field>`
 * for scalar layouts. A calculated field reports `calculated` unless it has a numeric type. Used to
 * validate dashboard figure sources (D81, L9).
 */
final class MetricFields
{
    private const NUMERIC = ['integer', 'decimal', 'percent', 'currency', 'calculated'];

    /** @return array<string, string> field_key => type */
    public static function of(array $definition): array
    {
        $out = [];
        foreach ($definition['sections'] ?? [] as $section) {
            $key = $section['key'] ?? null;
            if (! is_string($key) || ! empty($section['review_panel']) || ($section['layout'] ?? null) === 'blocks') {
                continue;
            }
            $items = in_array($section['layout'] ?? null, ['matrix', 'church_table', 'repeating_table'], true)
                ? ($section['columns'] ?? [])
                : [...($section['rows'] ?? []), ...($section['fields'] ?? []), ...($section['items'] ?? [])];
            foreach ($items as $item) {
                if (! is_array($item) || ! isset($item['key']) || in_array($item['type'] ?? null, ['heading', 'blank'], true)) {
                    continue;
                }
                $type = $item['type'] ?? 'integer';
                if (! empty($item['calc']) && ! in_array($type, self::NUMERIC, true)) {
                    $type = 'calculated';
                }
                $out[$key.'.'.$item['key']] = (string) $type;
            }
        }

        return $out;
    }

    public static function isNumeric(string $type): bool
    {
        return in_array($type, self::NUMERIC, true);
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
