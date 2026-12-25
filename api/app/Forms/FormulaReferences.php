<?php

namespace App\Forms;

use App\Forms\Formula\FormulaException;
use App\Forms\Formula\Parser;

/**
 * Phase 5 formula checks of the strict validator (docs/form-definition-v2.md section 10.1, L144):
 * `unknown_reference` (a `$` reference that names nothing in the form) and `circular_formula`
 * (calculations, starting values and conditions that depend on each other). Mirrored in
 * app/src/features/forms/validate.ts and held to the same results by tests/definition-vectors.json.
 *
 * A formula that does not parse is left to `invalid_formula`; only parsed formulas are read here.
 */
final class FormulaReferences
{
    /** Layouts whose columns are values (row scope, `$t.c`, `$t[r].c`). */
    public const TABLE_LAYOUTS = ['matrix', 'church_table', 'repeating_table'];

    /** Functions that read another period: their references are checked, but they are not edges. */
    private const OTHER_PERIOD = ['prev', 'prev_year'];

    /** @var array<string, true> field, item and table-row keys (not matrix rows), header keys */
    private array $scalars = [];

    /** @var array<string, true> every column key of a matrix, church table or repeating table */
    private array $columns = [];

    /** @var array<string, array{layout: string, columns: array<string, true>, rows: array<string, true>}> */
    private array $tables = [];

    /**
     * Graph nodes in document order: id => element path. Field ids are the key, column ids
     * `section.column`.
     *
     * @var array<string, string>
     */
    private array $nodes = [];

    /** @var array<string, array<string, true>> node id => the node ids it depends on */
    private array $edges = [];

    /**
     * @return list<array{path: string, code: string, message: string, severity: string, meta: array<string, mixed>}>
     */
    public static function issues(array $def): array
    {
        $refs = new self;
        $refs->collect($def);

        return [...$refs->unknown($def), ...$refs->cycles($def)];
    }

    private function collect(array $def): void
    {
        foreach (self::list($def['header'] ?? null) as $j => $item) {
            if (($key = self::key($item)) !== null) {
                $this->scalars[$key] = true;
                $this->nodes[$key] ??= "header[{$j}]";
            }
        }
        foreach (self::sections($def) as [$section, $path]) {
            $layout = $section['layout'] ?? null;
            foreach (['fields', 'rows', 'items'] as $container) {
                if ($layout === 'matrix' && $container === 'rows') {
                    continue; // matrix row keys alone are not values
                }
                foreach (self::list($section[$container] ?? null) as $j => $element) {
                    $key = self::key($element);
                    if ($key !== null) {
                        $this->scalars[$key] = true;
                        $this->nodes[$key] ??= "{$path}.{$container}[{$j}]";
                    }
                }
            }
            if (! in_array($layout, self::TABLE_LAYOUTS, true)) {
                continue;
            }
            $sectionKey = is_string($section['key'] ?? null) ? $section['key'] : null;
            $table = ['layout' => $layout, 'columns' => [], 'rows' => []];
            foreach (self::list($section['columns'] ?? null) as $j => $column) {
                $key = self::key($column);
                if ($key === null) {
                    continue;
                }
                $this->columns[$key] = true;
                $table['columns'][$key] = true;
                if ($sectionKey !== null) {
                    $this->nodes["{$sectionKey}.{$key}"] ??= "{$path}.columns[{$j}]";
                }
            }
            foreach (self::list($section['rows'] ?? null) as $row) {
                $key = self::key($row);
                if ($key !== null) {
                    $table['rows'][$key] = true;
                }
            }
            if ($sectionKey !== null && ! isset($this->tables[$sectionKey])) {
                $this->tables[$sectionKey] = $table;
            }
        }
    }

    /** @return list<array{path: string, code: string, message: string, severity: string, meta: array<string, mixed>}> */
    private function unknown(array $def): array
    {
        $issues = [];
        foreach (self::formulas($def) as [$expr, $path]) {
            $ast = self::parse($expr);
            if ($ast === null) {
                continue;
            }
            $seen = [];
            foreach (self::references($ast, true) as $segments) {
                $ref = self::refText($segments);
                if (isset($seen[$ref]) || $this->known($segments)) {
                    continue;
                }
                $seen[$ref] = true;
                $issues[] = [
                    'path' => $path, 'code' => 'unknown_reference', 'message' => "'\${$ref}' names nothing in this form",
                    'severity' => 'error', 'meta' => ['ref' => $ref],
                ];
            }
        }

        return $issues;
    }

    /** @param list<string> $segments */
    private function known(array $segments): bool
    {
        if (count($segments) === 1) {
            return isset($this->scalars[$segments[0]]) || isset($this->columns[$segments[0]]);
        }
        $table = $this->tables[$segments[0]] ?? null;
        if ($table === null || ! isset($table['columns'][$segments[count($segments) - 1]])) {
            return false;
        }
        if (count($segments) === 3 && $table['layout'] === 'matrix') {
            return $segments[1] === '_totals' || isset($table['rows'][$segments[1]]);
        }

        return true;
    }

    /** @return list<array{path: string, code: string, message: string, severity: string, meta: array<string, mixed>}> */
    private function cycles(array $def): array
    {
        foreach (self::list($def['header'] ?? null) as $item) {
            if (($key = self::key($item)) !== null) {
                foreach (['calc', 'default_expr', 'visible_if'] as $name) {
                    $this->edge($key, $item[$name] ?? null, []);
                }
            }
        }
        foreach (self::sections($def) as [$section, , $memberIds]) {
            $sectionKey = is_string($section['key'] ?? null) ? $section['key'] : null;
            $layout = $section['layout'] ?? null;
            $isTable = in_array($layout, self::TABLE_LAYOUTS, true) && $sectionKey !== null;
            $tableColumns = $isTable ? ($this->tables[$sectionKey]['columns'] ?? []) : [];

            foreach (['fields', 'rows', 'items'] as $container) {
                foreach (self::list($section[$container] ?? null) as $element) {
                    if ($layout === 'matrix' && $container === 'rows') {
                        // A matrix row's condition is an edge from every column of its matrix.
                        foreach (['calc', 'default_expr', 'visible_if'] as $name) {
                            foreach (is_array($element) ? array_keys($tableColumns) : [] as $column) {
                                $this->edge("{$sectionKey}.{$column}", $element[$name] ?? null, []);
                            }
                        }

                        continue;
                    }
                    $key = self::key($element);
                    if ($key !== null) {
                        foreach (['calc', 'default_expr', 'visible_if'] as $name) {
                            $this->edge($key, $element[$name] ?? null, []);
                        }
                    }
                }
            }
            if ($isTable) {
                foreach (self::list($section['columns'] ?? null) as $column) {
                    $key = self::key($column);
                    if ($key !== null) {
                        foreach (['calc', 'default_expr', 'visible_if'] as $name) {
                            $this->edge("{$sectionKey}.{$key}", $column[$name] ?? null, $tableColumns, $sectionKey);
                        }
                    }
                }
            }
            // A section's condition is an edge from every field and column in it (inner sections included).
            if (array_key_exists('visible_if', $section)) {
                foreach ($memberIds() as $id) {
                    $this->edge($id, $section['visible_if'], []);
                }
            }
        }

        $issues = [];
        $order = array_flip(array_keys($this->nodes));
        foreach ($this->stronglyConnected() as $group) {
            usort($group, fn (string $a, string $b) => $order[$a] <=> $order[$b]);
            $issues[] = [
                'path' => $this->nodes[$group[0]], 'code' => 'circular_formula',
                'message' => 'these calculations depend on each other: '.implode(' → ', $group),
                'severity' => 'error', 'meta' => ['cycle' => $group],
            ];
        }
        usort($issues, fn (array $a, array $b) => $order[$a['meta']['cycle'][0]] <=> $order[$b['meta']['cycle'][0]]);

        return $issues;
    }

    /**
     * @param  array<string, true>  $rowScope  columns of the same table, when $from is one of its columns
     */
    private function edge(string $from, mixed $expr, array $rowScope, ?string $table = null): void
    {
        if (! isset($this->nodes[$from]) || ! is_string($expr)) {
            return;
        }
        $ast = self::parse($expr);
        if ($ast === null) {
            return;
        }
        foreach (self::references($ast, false) as $segments) {
            $to = null;
            if (count($segments) === 1) {
                $to = ($table !== null && isset($rowScope[$segments[0]])) ? "{$table}.{$segments[0]}" : $segments[0];
            } elseif ($this->known($segments)) {
                $to = $segments[0].'.'.$segments[count($segments) - 1];
            }
            if (isset($this->nodes[$to])) {
                $this->edges[$from][$to] = true;
            }
        }
    }

    /**
     * Tarjan's algorithm: every group of nodes that holds a cycle (a node reading itself included).
     *
     * @return list<list<string>>
     */
    private function stronglyConnected(): array
    {
        $index = 0;
        $indexes = [];
        $low = [];
        $stack = [];
        $onStack = [];
        $groups = [];

        $visit = function (string $node) use (&$visit, &$index, &$indexes, &$low, &$stack, &$onStack, &$groups): void {
            $indexes[$node] = $low[$node] = $index++;
            $stack[] = $node;
            $onStack[$node] = true;
            foreach (array_keys($this->edges[$node] ?? []) as $next) {
                if (! isset($indexes[$next])) {
                    $visit($next);
                    $low[$node] = min($low[$node], $low[$next]);
                } elseif (isset($onStack[$next])) {
                    $low[$node] = min($low[$node], $indexes[$next]);
                }
            }
            if ($low[$node] === $indexes[$node]) {
                $group = [];
                do {
                    $member = array_pop($stack);
                    unset($onStack[$member]);
                    $group[] = $member;
                } while ($member !== $node);
                if (count($group) > 1 || isset($this->edges[$node][$node])) {
                    $groups[] = $group;
                }
            }
        };
        foreach (array_keys($this->nodes) as $node) {
            if (! isset($indexes[$node])) {
                $visit($node);
            }
        }

        return $groups;
    }

    /**
     * Every section with its path and a function giving the node ids of its fields and columns
     * (inner block sections included), in document order: each section, then its inner sections.
     *
     * @return list<array{0: array<string, mixed>, 1: string, 2: \Closure(): list<string>}>
     */
    private static function sections(array $def): array
    {
        $out = [];
        $walk = function (array $section, string $path) use (&$walk, &$out): \Closure {
            $index = count($out);
            $out[] = null;
            $inner = [];
            foreach (self::list($section['block_sections'] ?? null) as $j => $child) {
                if (is_array($child)) {
                    $inner[] = $walk($child, "{$path}.block_sections[{$j}]");
                }
            }
            $members = function () use ($section, $inner): array {
                $ids = [];
                $layout = $section['layout'] ?? null;
                foreach (['fields', 'rows', 'items'] as $container) {
                    if ($layout === 'matrix' && $container === 'rows') {
                        continue;
                    }
                    foreach (self::list($section[$container] ?? null) as $element) {
                        if (($key = self::key($element)) !== null) {
                            $ids[] = $key;
                        }
                    }
                }
                if (in_array($layout, self::TABLE_LAYOUTS, true) && is_string($section['key'] ?? null)) {
                    foreach (self::list($section['columns'] ?? null) as $column) {
                        if (($key = self::key($column)) !== null) {
                            $ids[] = "{$section['key']}.{$key}";
                        }
                    }
                }
                foreach ($inner as $child) {
                    array_push($ids, ...$child());
                }

                return $ids;
            };
            $out[$index] = [$section, $path, $members];

            return $members;
        };
        foreach (self::list($def['sections'] ?? null) as $i => $section) {
            if (is_array($section)) {
                $walk($section, "sections[{$i}]");
            }
        }

        return $out;
    }

    /**
     * Every formula the references are checked in, with its path: calc, default_expr and
     * visible_if of elements, columns and sections, and the expr of every check.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function formulas(array $def): array
    {
        $out = [];
        $checks = function (mixed $list, string $base) use (&$out): void {
            foreach (self::list($list) as $k => $check) {
                if (is_array($check) && is_string($check['expr'] ?? null)) {
                    $out[] = [$check['expr'], "{$base}[{$k}].expr"];
                }
            }
        };
        $own = function (mixed $element, string $path) use (&$out): void {
            if (! is_array($element)) {
                return;
            }
            foreach (['calc', 'default_expr', 'visible_if'] as $name) {
                if (is_string($element[$name] ?? null)) {
                    $out[] = [$element[$name], "{$path}.{$name}"];
                }
            }
        };
        $checks($def['checks'] ?? null, 'checks');
        foreach (self::list($def['header'] ?? null) as $j => $item) {
            $own($item, "header[{$j}]");
        }
        foreach (self::sections($def) as [$section, $path]) {
            if (is_string($section['visible_if'] ?? null)) {
                $out[] = [$section['visible_if'], "{$path}.visible_if"];
            }
            foreach (['fields', 'rows', 'items', 'columns'] as $container) {
                foreach (self::list($section[$container] ?? null) as $j => $element) {
                    $own($element, "{$path}.{$container}[{$j}]");
                }
            }
            foreach (['row_checks', 'block_checks', 'checks'] as $container) {
                $checks($section[$container] ?? null, "{$path}.{$container}");
            }
        }

        return $out;
    }

    /**
     * The `$` references of a parsed formula, as path segments, in the order written.
     *
     * @param  bool  $intoOtherPeriods  false skips the arguments of prev() and prev_year()
     * @return list<list<string>>
     */
    private static function references(array $node, bool $intoOtherPeriods): array
    {
        if (($node['type'] ?? null) === 'field') {
            return [array_map('strval', $node['path'])];
        }
        if (($node['type'] ?? null) === 'call' && ! $intoOtherPeriods && in_array($node['name'] ?? null, self::OTHER_PERIOD, true)) {
            return [];
        }
        $out = [];
        foreach (['left', 'right', 'operand'] as $child) {
            if (is_array($node[$child] ?? null)) {
                array_push($out, ...self::references($node[$child], $intoOtherPeriods));
            }
        }
        foreach (($node['args'] ?? []) as $arg) {
            if (is_array($arg)) {
                array_push($out, ...self::references($arg, $intoOtherPeriods));
            }
        }

        return $out;
    }

    /** @param list<string> $segments the reference as written after `$` */
    private static function refText(array $segments): string
    {
        return match (count($segments)) {
            2 => "{$segments[0]}.{$segments[1]}",
            3 => "{$segments[0]}[{$segments[1]}].{$segments[2]}",
            default => implode('.', $segments),
        };
    }

    /** @return array<string, mixed>|null */
    private static function parse(mixed $expr): ?array
    {
        if (! is_string($expr) || trim($expr) === '') {
            return null;
        }
        try {
            return Parser::parse($expr);
        } catch (FormulaException) {
            return null;
        }
    }

    /** The key of an element: a non-empty text (markers have none; an invalid element neither). */
    private static function key(mixed $element): ?string
    {
        $key = is_array($element) ? ($element['key'] ?? null) : null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    /** @return array<int|string, mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
