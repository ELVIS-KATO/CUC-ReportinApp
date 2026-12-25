<?php

namespace App\Forms;

use InvalidArgumentException;

/**
 * Canonical JSON of the form export file (docs/p5/DESIGN.md section 6, API_CONTRACT.md "Export and
 * import"): the text whose SHA-256 is a file's `checksum`. The TypeScript mirror is
 * `app/src/features/builder/exportFile.ts`; both are held to `tests/form-export-vectors.json`.
 *
 * - no whitespace;
 * - object keys sorted by code point at every depth (`ksort(SORT_STRING)` orders the UTF-8 bytes,
 *   which is code point order), lists in their order;
 * - an empty object is written `[]` (PHP reads `{}` and `[]` alike);
 * - strings as `json_encode` with JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES writes them
 *   (U+2028 and U+2029 stay escaped);
 * - whole numbers without a fraction (`1.0` is `1`, `-0` is `0`), other numbers in their shortest
 *   form that reads back the same.
 */
final class CanonicalJson
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** Integers a double holds exactly: whole numbers inside it are written as integers. */
    private const SAFE_INTEGER = 9007199254740991;

    public static function encode(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return self::number($value);
        }
        if (is_string($value)) {
            return json_encode($value, self::FLAGS);
        }
        if (! is_array($value)) {
            throw new InvalidArgumentException('Only JSON values can be written as canonical JSON.');
        }
        if ($value === []) {
            return '[]';
        }
        if (array_is_list($value)) {
            return '['.implode(',', array_map(self::encode(...), $value)).']';
        }
        ksort($value, SORT_STRING);
        $members = [];
        foreach ($value as $key => $item) {
            $members[] = json_encode((string) $key, self::FLAGS).':'.self::encode($item);
        }

        return '{'.implode(',', $members).'}';
    }

    /** The lowercase hex SHA-256 of the UTF-8 bytes of the canonical JSON. */
    public static function checksum(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    private static function number(float $value): string
    {
        if (! is_finite($value)) {
            throw new InvalidArgumentException('JSON has no infinite or NaN numbers.');
        }
        if ($value === floor($value) && abs($value) <= self::SAFE_INTEGER) {
            return (string) (int) $value; // also -0.0 → 0
        }
        // The shortest text that reads back the same double (serialize_precision -1, PHP's default).
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return json_encode($value, self::FLAGS);
        } finally {
            ini_set('serialize_precision', $precision === false ? '-1' : $precision);
        }
    }
}
