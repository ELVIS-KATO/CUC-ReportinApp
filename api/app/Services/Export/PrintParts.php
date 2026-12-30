<?php

namespace App\Services\Export;

use App\Forms\FundExpansion;
use App\Services\Translations\FormLabels;

/**
 * D105 (docs/form-definition-v2.md 8, API_CONTRACT.md Final finish §10): the parts a repeating
 * table prints in when its columns do not fit across the page, read from the section's
 * `print_parts`:
 *
 *     "print_parts": {
 *       "title_key": "cash_book",
 *       "figure": 9999999,
 *       "repeat": ["giver", "receipt_no"],
 *       "parts": [
 *         {"label_key": "trust_funds", "columns": ["receipt_total", {"fund_kind": "trust"}]},
 *         {"label_key": "offerings_local", "columns": [{"fund_kind": ["combined", "local"]}, "combined_lcb"]}
 *       ]
 *     }
 *
 * A part takes the `repeat` columns and the ones its `columns` name, by key or by the fund kind an
 * expanded fund column carries (`fund.kind`), in the section's own column order. The words are
 * lang keys under `cuc.print.parts` (`label_key`, `title_key`) or a label object (`label`,
 * `title`). DefinitionValidator checks the key; this class reads it defensively and returns no
 * parts (the table prints whole) when it cannot place every column.
 */
final class PrintParts
{
    public const LANG = 'cuc.print.parts.';

    /**
     * @return list<array{label: string, columns: list<array<string, mixed>>}>
     */
    public static function parts(array $section, string $locale): array
    {
        $spec = $section['print_parts'] ?? null;
        if (($section['layout'] ?? null) !== 'repeating_table' || ! is_array($spec) || ! is_array($spec['parts'] ?? null)) {
            return [];
        }
        $columns = array_values(array_filter($section['columns'] ?? [], fn ($c) => is_array($c) && is_string($c['key'] ?? null)));
        $repeat = array_values(array_filter(is_array($spec['repeat'] ?? null) ? $spec['repeat'] : [], 'is_string'));
        $placed = array_fill_keys($repeat, true);
        $out = [];
        foreach ($spec['parts'] as $part) {
            if (! is_array($part) || ! is_array($part['columns'] ?? null)) {
                return [];
            }
            $chosen = [];
            $own = 0;
            foreach ($columns as $column) {
                if (in_array($column['key'], $repeat, true)) {
                    $chosen[] = $column;
                } elseif (self::selects($part['columns'], $column)) {
                    $chosen[] = $column;
                    $placed[$column['key']] = true;
                    $own++;
                }
            }
            // A part left with only the repeated columns (no fund of its kinds switched on) is not printed.
            if ($own > 0) {
                $out[] = ['label' => self::words($part, 'label', $locale), 'columns' => $chosen];
            }
        }
        foreach ($columns as $column) {
            if (! isset($placed[$column['key']])) {
                return []; // a column no part prints: the table prints whole rather than lose it
            }
        }

        return count($out) >= 2 ? $out : [];
    }

    /** The largest amount every money column of a part holds on one line, or null. */
    public static function figure(array $section): ?int
    {
        $figure = $section['print_parts']['figure'] ?? null;

        return is_int($figure) && $figure > 0 ? $figure : null;
    }

    /** The table's name in the parts' headings ("Cash book"), or null for the section's own title. */
    public static function title(array $section, string $locale): ?string
    {
        $spec = $section['print_parts'] ?? null;
        if (! is_array($spec) || (! isset($spec['title_key']) && ! isset($spec['title']))) {
            return null;
        }
        $title = self::words($spec, 'title', $locale);

        return $title === '' ? null : $title;
    }

    /** Whether a part's `columns` select this column: by its key, or by its fund's kind. */
    public static function selects(array $selectors, array $column): bool
    {
        $kind = FundExpansion::fundOf($column)['kind'] ?? null;
        foreach ($selectors as $selector) {
            if (is_string($selector) && $selector === ($column['key'] ?? null)) {
                return true;
            }
            if (is_array($selector) && $kind !== null && in_array($kind, (array) ($selector['fund_kind'] ?? []), true)) {
                return true;
            }
        }

        return false;
    }

    /** `<name>_key` from the lang files, else `<name>` as a label, in the print's language. */
    private static function words(array $spec, string $name, string $locale): string
    {
        $key = $spec[$name.'_key'] ?? null;
        if (is_string($key) && $key !== '') {
            return (string) __(self::LANG.$key, [], $locale);
        }

        return FormLabels::text($spec[$name] ?? null, $locale);
    }
}
