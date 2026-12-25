<?php

namespace App\Forms\Formula;

/** Interprets a parsed expression against a Context. Null semantics per docs/formula-spec.md. */
final class Evaluator
{
    public static function evaluateString(string $expression, Context $context): mixed
    {
        return self::evaluate(Parser::parse($expression), $context);
    }

    /** @param array<string, mixed> $node */
    public static function evaluate(array $node, Context $context): mixed
    {
        return match ($node['type']) {
            'num', 'str', 'bool' => $node['value'],
            'null' => null,
            'field' => self::nullIfUnresolved($context->resolve($node['path'])),
            'neg' => self::evalNeg($node, $context),
            'arith' => self::evalArith($node, $context),
            'cmp' => self::evalComparison($node, $context),
            'and' => self::evalAnd($node, $context),
            'or' => self::evalOr($node, $context),
            'not' => self::evalNot($node, $context),
            'call' => self::evalCall($node, $context),
            default => throw new FormulaException("Unknown node type '{$node['type']}'"),
        };
    }

    /** Field paths may resolve to arrays (columns); a scalar position holding an array means null. */
    private static function nullIfUnresolved(mixed $value): mixed
    {
        return $value;
    }

    /** @param array<string, mixed> $node */
    private static function evalNeg(array $node, Context $context): int|float|null
    {
        $value = self::evaluate($node['operand'], $context);

        return $value === null ? null : -self::num($value);
    }

    /** @param array<string, mixed> $node */
    private static function evalArith(array $node, Context $context): int|float|null
    {
        $left = self::evaluate($node['left'], $context);
        $right = self::evaluate($node['right'], $context);
        if ($left === null || $right === null) {
            return null;
        }
        $l = self::num($left);
        $r = self::num($right);

        return match ($node['op']) {
            '+' => $l + $r,
            '-' => $l - $r,
            '*' => $l * $r,
            '/' => $r == 0.0 ? null : $l / $r,
            default => throw new FormulaException("Unknown operator '{$node['op']}'"),
        };
    }

    /** @param array<string, mixed> $node */
    private static function evalComparison(array $node, Context $context): ?bool
    {
        $left = self::evaluate($node['left'], $context);
        $right = self::evaluate($node['right'], $context);
        if ($left === null || $right === null) {
            return null;
        }

        return match ($node['op']) {
            '=' => $left == $right,
            '!=' => $left != $right,
            '<' => $left < $right,
            '<=' => $left <= $right,
            '>' => $left > $right,
            '>=' => $left >= $right,
            default => throw new FormulaException("Unknown comparison '{$node['op']}'"),
        };
    }

    /** @param array<string, mixed> $node */
    private static function evalAnd(array $node, Context $context): ?bool
    {
        $left = self::evaluate($node['left'], $context);
        $right = self::evaluate($node['right'], $context);
        if ($left === null || $right === null) {
            return null;
        }

        return self::truthy($left) && self::truthy($right);
    }

    /** @param array<string, mixed> $node */
    private static function evalOr(array $node, Context $context): ?bool
    {
        $left = self::evaluate($node['left'], $context);
        $right = self::evaluate($node['right'], $context);
        if ($left === null || $right === null) {
            return null;
        }

        return self::truthy($left) || self::truthy($right);
    }

    /** @param array<string, mixed> $node */
    private static function evalNot(array $node, Context $context): ?bool
    {
        $value = self::evaluate($node['operand'], $context);

        return $value === null ? null : ! self::truthy($value);
    }

    /** @param array<string, mixed> $node */
    private static function evalCall(array $node, Context $context): mixed
    {
        $name = $node['name'];
        $argNodes = $node['args'];

        // prev() and blank() need the unevaluated reference / raw value semantics.
        if ($name === 'prev' || $name === 'prev_year') {
            $ref = $argNodes[0] ?? null;
            if (! $ref || $ref['type'] !== 'field' || count($ref['path']) !== 1) {
                throw new FormulaException("{$name}() takes one plain field reference");
            }

            return $name === 'prev' ? $context->prev($ref['path'][0]) : $context->prevYear($ref['path'][0]);
        }
        if ($name === 'church_stat_count') {
            return $context->churchStatCount();
        }
        if ($name === 'dept_reports_count') {
            return $context->deptReportsCount();
        }
        if ($name === 'church_count') {
            $type = isset($argNodes[0]) ? self::evaluate($argNodes[0], $context) : null;

            return $context->churchCount((string) ($type ?? 'organised'));
        }
        if ($name === 'stats_metric') {
            $key = isset($argNodes[0]) ? self::evaluate($argNodes[0], $context) : null;

            return $key === null ? null : $context->statsMetric((string) $key);
        }
        if ($name === 'monthly_sum') {
            $key = isset($argNodes[0]) ? self::evaluate($argNodes[0], $context) : null;

            return $key === null ? null : $context->monthlySum((string) $key);
        }

        $args = array_map(fn (array $a) => self::evaluate($a, $context), $argNodes);

        return match ($name) {
            'sum' => self::fnSum($args),
            'sumcol' => self::fnSum([$args[0] ?? null]),
            'count' => self::fnCount($args[0] ?? null),
            'countif' => self::fnCountIf($args),
            'countdistinct' => self::fnCountDistinct($args[0] ?? null),
            'min' => self::fnMinMax($args, 'min'),
            'max' => self::fnMinMax($args, 'max'),
            'round' => self::fnRound($args),
            'abs' => ($args[0] ?? null) === null ? null : abs(self::num($args[0])),
            'if' => self::fnIf($args),
            'pct' => self::fnPct($args),
            'blank' => self::fnBlank($args[0] ?? null),
            default => throw new FormulaException("Unknown function '{$name}'"),
        };
    }

    /** @param list<mixed> $args */
    private static function fnSum(array $args): int|float|null
    {
        $total = 0;
        $seen = false;
        foreach ($args as $arg) {
            foreach (self::flatten($arg) as $value) {
                if ($value !== null) {
                    $total += self::num($value);
                    $seen = true;
                }
            }
        }

        return $seen ? $total : null;
    }

    private static function fnCount(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            return 1;
        }

        return count(array_filter(self::flatten($value), fn ($v) => $v !== null));
    }

    /** @param list<mixed> $args */
    private static function fnCountIf(array $args): ?int
    {
        $collection = $args[0] ?? null;
        if ($collection === null) {
            return null;
        }
        $count = 0;
        foreach (self::flatten($collection) as $value) {
            if ($value === null) {
                continue;
            }
            if (count($args) === 2) {
                if ($value == $args[1]) {
                    $count++;
                }
            } else {
                $op = (string) ($args[1] ?? '=');
                $target = $args[2] ?? null;
                $hit = match ($op) {
                    '=' => $value == $target,
                    '!=' => $value != $target,
                    '<' => $value < $target,
                    '<=' => $value <= $target,
                    '>' => $value > $target,
                    '>=' => $value >= $target,
                    default => throw new FormulaException("Unknown countif comparison '{$op}'"),
                };
                if ($hit) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private static function fnCountDistinct(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            return $value === null ? 0 : 1;
        }
        $seen = [];
        foreach (self::flatten($value) as $entry) {
            if ($entry === null || in_array($entry, $seen)) {
                continue;
            }
            $seen[] = $entry;
        }

        return count($seen);
    }

    /** @param list<mixed> $args */
    private static function fnMinMax(array $args, string $which): int|float|null
    {
        $values = [];
        foreach ($args as $arg) {
            foreach (self::flatten($arg) as $value) {
                if ($value !== null) {
                    $values[] = self::num($value);
                }
            }
        }
        if (! $values) {
            return null;
        }

        return $which === 'min' ? min($values) : max($values);
    }

    /** @param list<mixed> $args */
    private static function fnRound(array $args): int|float|null
    {
        $value = $args[0] ?? null;
        if ($value === null) {
            return null;
        }
        $digits = (int) ($args[1] ?? 0);

        // PHP_ROUND_HALF_UP rounds half away from zero, matching the spec.
        return round(self::num($value), $digits, PHP_ROUND_HALF_UP);
    }

    /** @param list<mixed> $args */
    private static function fnIf(array $args): mixed
    {
        $cond = $args[0] ?? null;
        if ($cond === null) {
            return null;
        }

        return self::truthy($cond) ? ($args[1] ?? null) : ($args[2] ?? null);
    }

    /** @param list<mixed> $args */
    private static function fnPct(array $args): int|float|null
    {
        $a = $args[0] ?? null;
        $b = $args[1] ?? null;
        if ($a === null || $b === null || self::num($b) == 0.0) {
            return null;
        }

        return self::num($a) / self::num($b) * 100;
    }

    private static function fnBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /** @return list<mixed> */
    private static function flatten(mixed $value): array
    {
        if (! is_array($value)) {
            return [$value];
        }
        $out = [];
        array_walk_recursive($value, function ($v) use (&$out) {
            $out[] = $v;
        });

        return $out;
    }

    private static function num(mixed $value): int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_numeric($value)) {
            return $value + 0;
        }

        throw new FormulaException('Expected a number, got '.get_debug_type($value));
    }

    /**
     * formula-spec "Truthiness": false, 0, '', null and an empty list are falsy, everything else is
     * truthy. The text "0" is a non-empty string, so it is truthy (L121), as in the TypeScript twin;
     * PHP's own (bool) cast would read it as false.
     */
    private static function truthy(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }

        return ! ($value === null || $value === false || $value === '' || $value === []);
    }
}
