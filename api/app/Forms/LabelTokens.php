<?php

namespace App\Forms;

use App\Models\Period;
use Carbon\Carbon;

/**
 * Template labels: printed forms carry phrases like "Tithe performance Jan –
 * Sept 2026" where Sept is the reporting month. Definitions store tokens —
 * {m} reporting month's short name, {y} year, {nq} ordinal of the next quarter,
 * {qs} and {qe} the first and last month of the period's quarter (D72) —
 * and this substitutes them for the submission's period before the definition
 * reaches the app (and before verify_forms.py compares against the source).
 */
final class LabelTokens
{
    /** @param array<string, mixed> $definition */
    public static function apply(array $definition, ?Period $period): array
    {
        if (! $period) {
            return $definition;
        }

        $replacements = self::tokens($period);

        return self::walk($definition, $replacements);
    }

    /** @return array<string, string> */
    public static function tokens(Period $period): array
    {
        $month = (int) ($period->starts_on?->month ?? $period->ends_on?->month ?? $period->number);
        // "Next quarter" = the quarter after the one containing this month
        // (September → 4th, December → 1st of next year).
        $nextQuarter = ((intdiv($month - 1, 3) + 1) % 4) + 1;

        $quarterStart = intdiv($month - 1, 3) * 3 + 1;

        return [
            '{qs}' => Carbon::create(2000, $quarterStart, 1)->format('M'),
            '{qe}' => Carbon::create(2000, $quarterStart + 2, 1)->format('M'),
            '{m}' => Carbon::create(2000, $month, 1)->format('M'),
            '{y}' => (string) $period->year,
            '{nq}' => self::ordinal($nextQuarter),
        ];
    }

    /** Apply the same tokens to a verbatim source label — used by verify_forms. */
    public static function substitute(string $text, Period $period): string
    {
        return strtr($text, self::tokens($period));
    }

    private static function ordinal(int $n): string
    {
        return match ($n) {
            1 => '1st',
            2 => '2nd',
            3 => '3rd',
            default => $n.'th',
        };
    }

    /** Recursively substitute tokens inside every string value of the definition. */
    private static function walk(mixed $node, array $replacements): mixed
    {
        if (is_string($node)) {
            return strtr($node, $replacements);
        }
        if (is_array($node)) {
            $out = [];
            foreach ($node as $k => $v) {
                $out[$k] = self::walk($v, $replacements);
            }

            return $out;
        }

        return $node;
    }
}
