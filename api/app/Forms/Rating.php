<?php

namespace App\Forms;

/** The `rating` field type (schema v2): a number on a scale `min..max` in steps of `step`. */
final class Rating
{
    public const DEFAULT_MIN = 1;

    public const DEFAULT_MAX = 5;

    public const DEFAULT_STEP = 1;

    /** @return array{0: mixed, 1: mixed, 2: mixed} min, max, step with the defaults filled in */
    public static function scale(array $element): array
    {
        return [
            $element['min'] ?? self::DEFAULT_MIN,
            $element['max'] ?? self::DEFAULT_MAX,
            $element['step'] ?? self::DEFAULT_STEP,
        ];
    }

    /** A stored rating is valid when it is a number inside the scale and on a step. */
    public static function accepts(array $element, mixed $value): bool
    {
        if (! is_int($value) && ! is_float($value)) {
            return false;
        }
        [$min, $max, $step] = self::scale($element);
        if ($value < $min - 1e-9 || $value > $max + 1e-9) {
            return false;
        }
        $steps = ($value - $min) / $step;

        return abs($steps - round($steps)) < 1e-9;
    }
}
