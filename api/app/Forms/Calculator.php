<?php

namespace App\Forms;

use App\Forms\Formula\Evaluator;
use App\Forms\Formula\FormulaException;

/**
 * Recalculates every calculated field of a submission. The server does this on
 * every save and on submit; whatever the client sent for calculated fields is
 * discarded first, because the client is never trusted.
 *
 * Hidden items (visible_if) count as blank in every calculation (L122): a total never includes a
 * value the paper does not print. The formulas read a masked copy of the answers
 * (Visibility::mask); the stored values stay as they are (D45), so an item that shows again
 * brings its value back into the totals.
 */
final class Calculator
{
    /**
     * @param  array<string, mixed>  $answers
     * @param  array<string, mixed>  $prevAnswers
     * @param  array<string, int>  $churchCounts
     * @return array<string, mixed> answers with calculated values written in
     */
    public static function recalculate(Definition $definition, array $answers, array $prevAnswers = [], array $churchCounts = [], array $statsMetrics = [], array $monthlySums = [], array $extras = []): array
    {
        $sections = $definition->sections();
        // Editable defaults (e.g. land summary counts) fill blanks before calc passes —
        // a computed total may reference them.
        self::applyDefaults($definition, $answers, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, $extras, $sections);

        $calculated = $definition->calculated();
        if ($calculated) {
            // Drop any client-supplied calculated values before recomputing.
            foreach ($calculated as $calc) {
                self::clearTarget($answers, $calc);
            }

            // Calculated fields may depend on other calculated fields. Iterate passes
            // until stable; acyclic definition chains converge in a few passes.
            $maxPasses = count($calculated) + 1;
            // Without any visible_if nothing is ever hidden: the formulas read the answers as they are.
            $ruled = Visibility::hasRules($sections);
            for ($pass = 0; $pass < $maxPasses; $pass++) {
                $before = json_encode($answers);
                // Visibility is decided once a pass: a calculated value a rule reads settles in the next pass.
                $hidden = $ruled ? self::hiddenOf($sections, $answers) : null;
                // The masked copy is rebuilt only after a formula changed the answers (R13).
                $view = null;
                foreach ($calculated as $calc) {
                    if ($hidden === null) {
                        self::compute($definition, $answers, $calc, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, $extras, $answers);

                        continue;
                    }
                    $view ??= Visibility::mask($sections, $answers, $hidden);
                    $snapshot = $answers;
                    self::compute($definition, $answers, $calc, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, $extras, $view);
                    if ($answers !== $snapshot) {
                        $view = null;
                    }
                }
                if (json_encode($answers) === $before) {
                    break;
                }
            }
        }

        // Blocks sections recalculate each active block as its own mini-form.
        foreach ($definition->sections() as $section) {
            if ($section['layout'] !== 'blocks' || ! is_array($answers[$section['key']] ?? null)) {
                continue;
            }
            $inner = $definition->blockDefinition($section);
            foreach ($answers[$section['key']] as $blockKey => $block) {
                if (! is_array($block)) {
                    continue;
                }
                $prevBlock = $prevAnswers[$section['key']][$blockKey] ?? [];
                $answers[$section['key']][$blockKey] = self::recalculate(
                    $inner, $block, is_array($prevBlock) ? $prevBlock : [], $churchCounts, $statsMetrics, $monthlySums, $extras,
                );
            }
        }

        return $answers;
    }

    /**
     * `default_expr` fields are editable computed values: recomputed whenever the
     * stored value is blank, left alone once the reporter types their own.
     */
    private static function applyDefaults(Definition $definition, array &$answers, array $prevAnswers, array $churchCounts, array $statsMetrics, array $monthlySums, array $extras, array $sections): void
    {
        $defaulted = $definition->defaulted();
        if ($defaulted === []) {
            return;
        }
        // What the formulas read (L122), decided once and again only after a default is written
        // (R13): a visible_if may read a defaulted value.
        $ruled = Visibility::hasRules($sections);
        $view = null;
        foreach ($defaulted as $default) {
            $current = $answers[$default['section_key']][$default['key']] ?? null;
            if ($current !== null && $current !== '') {
                continue;
            }
            $view ??= $ruled ? self::masked($sections, $answers, self::hiddenOf($sections, $answers)) : $answers;
            $context = self::context($view, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, false, $extras);
            try {
                $value = Evaluator::evaluateString($default['expr'], $context);
            } catch (FormulaException) {
                continue; // a starting value that does not parse (a pre-v2 version, D45) stays blank
            }
            $answers[$default['section_key']][$default['key']] = self::normalise($value);
            $view = null;
        }
    }

    /**
     * One calculated item, its formulas reading $view: the answers with hidden items blank (L122).
     *
     * @param  array<string, mixed>  $calc
     */
    private static function compute(Definition $definition, array &$answers, array $calc, array $prevAnswers, array $churchCounts, array $statsMetrics, array $monthlySums, array $extras, array $view): void
    {
        $blankAsZero = $calc['blank_as_zero'] ?? false;

        if ($calc['kind'] === 'scalar') {
            $context = self::context($view, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, $blankAsZero, $extras);
            $value = Evaluator::evaluateString($calc['expr'], $context);
            self::writeScalar($definition, $answers, $calc['key'], self::normalise($value));

            return;
        }

        if ($calc['kind'] === 'column') {
            $section = $calc['section'];
            $rows = $answers[$section] ?? [];
            if (! is_array($rows)) {
                return;
            }
            foreach ($rows as $rowKey => $row) {
                if ($rowKey === '_totals' || ! is_array($row)) {
                    continue;
                }
                $context = self::context($view, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums, $blankAsZero, $extras)->inRow($section, $rowKey);
                $value = Evaluator::evaluateString($calc['expr'], $context);
                $answers[$section][$rowKey][$calc['column']] = self::normalise($value);
            }

            return;
        }

        if ($calc['kind'] === 'totals_row') {
            $section = $calc['section'];
            // A hidden row, column or section adds nothing to its totals row.
            $rows = $view[$section] ?? [];
            if (! is_array($rows)) {
                $rows = [];
            }
            $total = null;
            $seen = false;
            foreach ($rows as $rowKey => $row) {
                if ($rowKey === '_totals' || ! is_array($row)) {
                    continue;
                }
                $cell = $row[$calc['column']] ?? null;
                if (is_numeric($cell)) {
                    $total = ($total ?? 0) + $cell;
                    $seen = true;
                }
            }
            if ($seen) {
                $answers[$section]['_totals'][$calc['column']] = self::normalise($total);
            } else {
                unset($answers[$section]['_totals'][$calc['column']]);
            }
        }
    }

    /**
     * The hidden items of these answers, or null when none is hidden (most reports: no copy made).
     *
     * @param  list<array<string, mixed>>  $sections
     */
    private static function hiddenOf(array $sections, array $answers): ?array
    {
        $hidden = Visibility::hidden($sections, $answers);

        return array_filter($hidden) === [] ? null : $hidden;
    }

    /** @param list<array<string, mixed>> $sections */
    private static function masked(array $sections, array $answers, ?array $hidden): array
    {
        return $hidden === null ? $answers : Visibility::mask($sections, $answers, $hidden);
    }

    /** @param array<string, mixed> $calc */
    private static function clearTarget(array &$answers, array $calc): void
    {
        if ($calc['kind'] === 'scalar') {
            // Cleared lazily by overwriting; nothing to do here.
            return;
        }
        if ($calc['kind'] === 'column') {
            $section = $calc['section'];
            foreach (($answers[$section] ?? []) as $rowKey => $row) {
                if (is_array($row)) {
                    unset($answers[$section][$rowKey][$calc['column']]);
                }
            }
        }
        if ($calc['kind'] === 'totals_row') {
            unset($answers[$calc['section']]['_totals'][$calc['column']]);
        }
    }

    /** Scalar calc fields write where their input siblings live: answers[section][key]. */
    private static function writeScalar(Definition $definition, array &$answers, string $key, mixed $value): void
    {
        foreach ($definition->fields() as $field) {
            if ($field['key'] === $key) {
                $answers[$field['section_key']][$key] = $value;

                return;
            }
        }
    }

    private static function context(array $answers, array $prevAnswers, array $churchCounts, array $statsMetrics, array $monthlySums, bool $blankAsZero, array $extras = []): SubmissionContext
    {
        $args = [
            $answers, $prevAnswers, $churchCounts, $statsMetrics, $monthlySums,
            null, null,
            $extras['prev_year_answers'] ?? [],
            $extras['row_church_ids'] ?? [],
            $extras['church_stats_counts'] ?? [],
            (int) ($extras['dept_reports_count'] ?? 0),
        ];
        if (! $blankAsZero) {
            return new SubmissionContext(...$args);
        }

        return new ZeroAsBlankContext(...$args);
    }

    /** Whole numbers come back as ints so JSON output and printouts do not show 104.0000. */
    private static function normalise(mixed $value): mixed
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (int) $value;
        }

        return $value;
    }
}
