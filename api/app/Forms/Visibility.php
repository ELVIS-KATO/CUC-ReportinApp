<?php

namespace App\Forms;

use App\Forms\Formula\Evaluator;
use App\Forms\Formula\FormulaException;

/**
 * Conditional visibility (`visible_if`, schema v2, L107). An expression on a section, a field, a
 * matrix row or a table column is evaluated against the report's own answers (the validator
 * refuses functions that read other reports). The item is visible while the result is truthy
 * (formula-spec truthiness: false, 0, '' and null are falsy, so a blank condition hides).
 * An expression that fails while evaluating leaves the item visible: an error never hides a
 * required figure.
 *
 * A hidden item is not required, not checked, not counted in completeness and not printed. Its
 * stored value is kept (D45): nothing here deletes an answer.
 */
final class Visibility
{
    /**
     * Whether any section, field, item, row or column of these sections has a `visible_if` rule;
     * without one nothing is ever hidden (most forms), so callers skip the work (R13).
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public static function hasRules(array $sections): bool
    {
        $ruled = fn (mixed $element) => is_array($element) && is_string($element['visible_if'] ?? null) && trim($element['visible_if']) !== '';
        foreach ($sections as $section) {
            if ($ruled($section)) {
                return true;
            }
            foreach (['fields', 'items', 'rows', 'columns'] as $container) {
                foreach (is_array($section[$container] ?? null) ? $section[$container] : [] as $element) {
                    if ($ruled($element)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Hidden items of a list of sections for these answers. Keys: section key, and
     * "section.field", "section.row" (matrix rows), "section.column".
     *
     * @param  list<array<string, mixed>>  $sections
     * @return array{sections: array<string, true>, fields: array<string, true>, rows: array<string, true>, columns: array<string, true>}
     */
    public static function hidden(array $sections, array $answers): array
    {
        $hidden = ['sections' => [], 'fields' => [], 'rows' => [], 'columns' => []];
        $context = null;
        $visible = function (array $element) use (&$context, $answers): bool {
            $expr = $element['visible_if'] ?? null;
            if (! is_string($expr) || trim($expr) === '') {
                return true;
            }
            $context ??= new SubmissionContext($answers);

            return self::evaluate($expr, $context);
        };

        foreach ($sections as $section) {
            $key = $section['key'] ?? null;
            if (! is_string($key)) {
                continue;
            }
            if (! $visible($section)) {
                $hidden['sections'][$key] = true;

                continue;
            }
            $layout = $section['layout'] ?? 'fields';
            foreach (['fields', 'items', 'rows'] as $container) {
                foreach ($section[$container] ?? [] as $element) {
                    if (! is_array($element) || ! isset($element['key']) || $visible($element)) {
                        continue;
                    }
                    $bucket = $layout === 'matrix' && $container === 'rows' ? 'rows' : 'fields';
                    $hidden[$bucket][$key.'.'.$element['key']] = true;
                }
            }
            foreach ($section['columns'] ?? [] as $column) {
                if (is_array($column) && isset($column['key']) && ! $visible($column)) {
                    $hidden['columns'][$key.'.'.$column['key']] = true;
                }
            }
        }

        return $hidden;
    }

    public static function isHidden(array $hidden, string $section, ?string $element = null, string $bucket = 'fields'): bool
    {
        if (isset($hidden['sections'][$section])) {
            return true;
        }

        return $element !== null && isset($hidden[$bucket][$section.'.'.$element]);
    }

    /**
     * The answers as checks see them: hidden values read as blank. The stored answers are not
     * touched; this copy is only evaluated.
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public static function mask(array $sections, array $answers, ?array $hidden = null): array
    {
        $hidden ??= self::hidden($sections, $answers);
        foreach (array_keys($hidden['sections']) as $section) {
            unset($answers[$section]);
        }
        foreach (array_keys($hidden['fields']) as $path) {
            [$section, $field] = explode('.', $path, 2);
            if (is_array($answers[$section] ?? null) && array_key_exists($field, $answers[$section])) {
                $answers[$section][$field] = null;
            }
        }
        foreach (array_keys($hidden['rows']) as $path) {
            [$section, $row] = explode('.', $path, 2);
            if (is_array($answers[$section] ?? null)) {
                unset($answers[$section][$row]);
            }
        }
        foreach (array_keys($hidden['columns']) as $path) {
            [$section, $column] = explode('.', $path, 2);
            if (! is_array($answers[$section] ?? null)) {
                continue;
            }
            foreach ($answers[$section] as $rowKey => $row) {
                if (is_array($row) && array_key_exists($column, $row)) {
                    $answers[$section][$rowKey][$column] = null;
                }
            }
        }

        return $answers;
    }

    /**
     * The definition without its hidden items, for printing. Inner block sections are trimmed per
     * block by the printer, since each block has its own answers.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function trim(array $definition, array $answers): array
    {
        $sections = $definition['sections'] ?? [];
        $definition['sections'] = self::trimSections(is_array($sections) ? $sections : [], $answers);

        return $definition;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function trimSections(array $sections, array $answers): array
    {
        $hidden = self::hidden($sections, $answers);
        $out = [];
        foreach ($sections as $section) {
            $key = $section['key'] ?? null;
            if (! is_string($key) || isset($hidden['sections'][$key])) {
                continue;
            }
            $layout = $section['layout'] ?? 'fields';
            foreach (['fields', 'items', 'rows'] as $container) {
                if (! isset($section[$container]) || ! is_array($section[$container])) {
                    continue;
                }
                $bucket = $layout === 'matrix' && $container === 'rows' ? 'rows' : 'fields';
                $section[$container] = array_values(array_filter(
                    $section[$container],
                    fn ($el) => ! is_array($el) || ! isset($el['key']) || ! isset($hidden[$bucket][$key.'.'.$el['key']]),
                ));
            }
            if (isset($section['columns']) && is_array($section['columns'])) {
                $section['columns'] = array_values(array_filter(
                    $section['columns'],
                    fn ($c) => ! is_array($c) || ! isset($c['key']) || ! isset($hidden['columns'][$key.'.'.$c['key']]),
                ));
            }
            $out[] = $section;
        }

        return $out;
    }

    private static function evaluate(string $expr, SubmissionContext $context): bool
    {
        try {
            $value = Evaluator::evaluateString($expr, $context);
        } catch (FormulaException) {
            return true;
        }

        return ! ($value === null || $value === false || $value === 0 || $value === 0.0 || $value === '' || $value === []);
    }
}
