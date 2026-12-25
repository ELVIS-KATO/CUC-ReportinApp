<?php

namespace App\Forms;

/**
 * The changes between two definitions as paths (API_CONTRACT.md "Diff entry", design section 7):
 * `{path, kind: added|removed|changed|moved, before, after}`. It is what the owner reads in a
 * review and what the audit keeps for a draft save or a publish.
 *
 * Paths address keyed lists by key, not by position, so inserting a field does not show every
 * later field as changed: `sections[b].fields[b2].label.en`, `checks[k1].expr`,
 * `sections[c].fields[c1].options[yes].label`. A list is keyed when every element is an object
 * with a unique text `key` (sections, fields, columns, rows, items, header), `id` (checks) or
 * `value` (options); other lists are addressed by index (`pages[0]`, `sections[n].entries[1]`).
 * An added or removed element is one entry holding the whole element. An element of a keyed list
 * whose place among the elements kept on both sides changed is `moved`, with the old and new index.
 */
final class DefinitionDiff
{
    /** The identity of an element of a keyed list, tried in this order. */
    private const IDENTITIES = ['key', 'id', 'value'];

    /** Audit caps (design section 7): at most this many entries or bytes, then `truncated`. */
    public const MAX_ENTRIES = 200;

    public const MAX_BYTES = 32768;

    /**
     * @return list<array{path: string, kind: string, before: mixed, after: mixed}>
     */
    public static function paths(array $before, array $after): array
    {
        $out = [];
        self::compare($before, $after, '', $out);

        return $out;
    }

    /**
     * The changes cut to the audit's size: at most MAX_ENTRIES entries and MAX_BYTES of JSON.
     *
     * @param  list<array<string, mixed>>  $changes
     * @return array{changes: list<array<string, mixed>>, truncated: bool}
     */
    public static function capped(array $changes): array
    {
        $kept = [];
        $bytes = 2;
        foreach ($changes as $i => $change) {
            $size = strlen((string) json_encode($change, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) + 1;
            if ($i >= self::MAX_ENTRIES || $bytes + $size > self::MAX_BYTES) {
                return ['changes' => $kept, 'truncated' => true];
            }
            $kept[] = $change;
            $bytes += $size;
        }

        return ['changes' => $kept, 'truncated' => false];
    }

    /** @param list<array<string, mixed>> $out */
    private static function compare(mixed $a, mixed $b, string $path, array &$out): void
    {
        if (is_array($a) && is_array($b)) {
            $aList = array_is_list($a) && $a !== [];
            $bList = array_is_list($b) && $b !== [];
            if (($aList || $a === []) && ($bList || $b === []) && ($aList || $bList)) {
                $identity = self::identity($a, $b);
                $identity === null ? self::byIndex($a, $b, $path, $out) : self::byKey($a, $b, $identity, $path, $out);

                return;
            }
            if (! $aList && ! $bList) {
                self::object($a, $b, $path, $out);

                return;
            }
        }
        if ($a !== $b) {
            $out[] = ['path' => $path, 'kind' => 'changed', 'before' => $a, 'after' => $b];
        }
    }

    /** @param list<array<string, mixed>> $out */
    private static function object(array $a, array $b, string $path, array &$out): void
    {
        foreach ($a as $key => $value) {
            $child = self::join($path, (string) $key);
            if (! array_key_exists($key, $b)) {
                $out[] = ['path' => $child, 'kind' => 'removed', 'before' => $value, 'after' => null];
            } else {
                self::compare($value, $b[$key], $child, $out);
            }
        }
        foreach ($b as $key => $value) {
            if (! array_key_exists($key, $a)) {
                $out[] = ['path' => self::join($path, (string) $key), 'kind' => 'added', 'before' => null, 'after' => $value];
            }
        }
    }

    /** @param list<array<string, mixed>> $out */
    private static function byIndex(array $a, array $b, string $path, array &$out): void
    {
        $count = max(count($a), count($b));
        for ($i = 0; $i < $count; $i++) {
            $child = "{$path}[{$i}]";
            if (! array_key_exists($i, $b)) {
                $out[] = ['path' => $child, 'kind' => 'removed', 'before' => $a[$i], 'after' => null];
            } elseif (! array_key_exists($i, $a)) {
                $out[] = ['path' => $child, 'kind' => 'added', 'before' => null, 'after' => $b[$i]];
            } else {
                self::compare($a[$i], $b[$i], $child, $out);
            }
        }
    }

    /** @param list<array<string, mixed>> $out */
    private static function byKey(array $a, array $b, string $identity, string $path, array &$out): void
    {
        $aIds = array_map(fn (array $e) => $e[$identity], $a);
        $bIds = array_map(fn (array $e) => $e[$identity], $b);
        $aAt = array_flip($aIds);
        $bAt = array_flip($bIds);

        // Elements kept on both sides that are not part of the longest common order moved.
        $commonA = array_values(array_filter($aIds, fn ($id) => isset($bAt[$id])));
        $commonB = array_values(array_filter($bIds, fn ($id) => isset($aAt[$id])));
        $stay = array_flip(self::longestCommon($commonA, $commonB));

        foreach ($a as $i => $element) {
            $id = $aIds[$i];
            if (! isset($bAt[$id])) {
                $out[] = ['path' => "{$path}[{$id}]", 'kind' => 'removed', 'before' => $element, 'after' => null];
            }
        }
        foreach ($b as $j => $element) {
            $id = $bIds[$j];
            $child = "{$path}[{$id}]";
            if (! isset($aAt[$id])) {
                $out[] = ['path' => $child, 'kind' => 'added', 'before' => null, 'after' => $element];

                continue;
            }
            if (! isset($stay[$id])) {
                $out[] = ['path' => $child, 'kind' => 'moved', 'before' => $aAt[$id], 'after' => $j];
            }
            self::compare($a[$aAt[$id]], $element, $child, $out);
        }
    }

    /**
     * The identity both lists can be keyed by: every element an object with a unique, non-empty
     * text under the same name. Null when there is none (the list is addressed by index).
     */
    private static function identity(array $a, array $b): ?string
    {
        foreach (self::IDENTITIES as $name) {
            $ok = true;
            foreach ([$a, $b] as $list) {
                $seen = [];
                foreach ($list as $element) {
                    $id = is_array($element) ? ($element[$name] ?? null) : null;
                    if (! is_string($id) || $id === '' || isset($seen[$id]) || str_contains($id, ']')) {
                        $ok = false;
                        break 2;
                    }
                    $seen[$id] = true;
                }
            }
            if ($ok) {
                return $name;
            }
        }

        return null;
    }

    /**
     * The longest common subsequence of two lists of distinct ids (both hold the same ids).
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<string>
     */
    private static function longestCommon(array $a, array $b): array
    {
        if ($a === $b) {
            return $a;
        }
        $n = count($a);
        $m = count($b);
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $a[$i] === $b[$j] ? $len[$i + 1][$j + 1] + 1 : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }
        $out = [];
        for ($i = 0, $j = 0; $i < $n && $j < $m;) {
            if ($a[$i] === $b[$j]) {
                $out[] = $a[$i];
                $i++;
                $j++;
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $out;
    }

    private static function join(string $path, string $key): string
    {
        return $path === '' ? $key : "{$path}.{$key}";
    }
}
