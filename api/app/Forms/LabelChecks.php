<?php

namespace App\Forms;

/**
 * Phase 5 label checks (docs/form-definition-v2.md section 10.1, L144, L154):
 * `missing_label` (an error of the strict validator: an empty English label) and
 * `missing_translation` (a warning, never a blocker: a label without text in an enabled language).
 * Mirrored in app/src/features/forms/validate.ts and held to the same results by
 * tests/definition-vectors.json.
 */
final class LabelChecks
{
    /** Document keys that hold printed or shown text. */
    private const DOCUMENT_TEXTS = ['title', 'subtitle', 'description', 'instruction', 'instructions', 'notes'];

    /**
     * `missing_label`: the document title, a section title written with empty English text, and
     * every element or column with an empty or missing English label (not `blank` rows and not
     * `static_text`, which has its own `missing_text`). A section without a `title` key is valid.
     *
     * @return list<array{path: string, code: string, message: string, severity: string}>
     */
    public static function missingLabels(array $def): array
    {
        $issues = [];
        $add = function (string $path, string $what) use (&$issues): void {
            $issues[] = ['path' => $path, 'code' => 'missing_label', 'message' => "{$what} needs an English label", 'severity' => 'error'];
        };
        if (! empty($def['title']) && ! self::hasEnglish($def['title'])) {
            $add('title.en', 'the form');
        }
        foreach (self::list($def['header'] ?? null) as $j => $item) {
            if (is_array($item) && ! self::hasEnglish($item['label'] ?? null)) {
                $add("header[{$j}].label", 'a header item');
            }
        }
        foreach (self::sections($def) as [$section, $path]) {
            if (array_key_exists('title', $section) && $section['title'] !== null && ! self::hasEnglish($section['title'])) {
                $add("{$path}.title", 'a section title');
            }
            foreach (['fields', 'rows', 'items', 'columns'] as $container) {
                foreach (self::list($section[$container] ?? null) as $j => $element) {
                    if (! is_array($element) || in_array($element['type'] ?? null, ['blank', 'static_text'], true)) {
                        continue;
                    }
                    if (! self::hasEnglish($element['label'] ?? null)) {
                        $add("{$path}.{$container}[{$j}].label", 'every element');
                    }
                }
            }
        }

        return $issues;
    }

    /**
     * `missing_translation` for each locale: every label the builder's Translations tab lists that
     * is plain text, or an object without non-empty text in that language. Labels whose English
     * holds no letter once `{tokens}` are removed ("12", "No.", "%") need none.
     *
     * @param  list<string>  $locales  the enabled languages other than English
     * @return list<array{path: string, code: string, message: string, severity: string, meta: array{locale: string}}>
     */
    public static function missingTranslations(array $def, array $locales): array
    {
        $issues = [];
        foreach (self::labels($def) as [$label, $path]) {
            if (! self::needsTranslation($label)) {
                continue;
            }
            foreach ($locales as $locale) {
                $text = is_array($label) ? ($label[$locale] ?? null) : null;
                if (! is_string($text) || trim($text) === '') {
                    $issues[] = [
                        'path' => $path, 'code' => 'missing_translation', 'message' => "no {$locale} text",
                        'severity' => 'warning', 'meta' => ['locale' => $locale],
                    ];
                }
            }
        }

        return $issues;
    }

    /**
     * Every translatable label with its path.
     *
     * @return list<array{0: mixed, 1: string}>
     */
    private static function labels(array $def): array
    {
        $out = [];
        $put = function (array $holder, string $key, string $path) use (&$out): void {
            if (array_key_exists($key, $holder) && $holder[$key] !== null) {
                $out[] = [$holder[$key], $path];
            }
        };
        $checks = function (mixed $list, string $base) use ($put): void {
            foreach (self::list($list) as $k => $check) {
                if (is_array($check)) {
                    $put($check, 'message', "{$base}[{$k}].message");
                }
            }
        };
        $element = function (mixed $element, string $path) use ($put): void {
            if (! is_array($element)) {
                return;
            }
            if (($element['type'] ?? null) !== 'blank') {
                $put($element, 'label', "{$path}.label");
            }
            if (($element['type'] ?? null) === 'static_text') {
                $put($element, 'text', "{$path}.text");
            }
            foreach (self::list($element['options'] ?? null) as $k => $option) {
                if (is_array($option)) {
                    $put($option, 'label', "{$path}.options[{$k}].label");
                }
            }
            if (is_array($element['labels'] ?? null)) {
                foreach (['min', 'max'] as $end) {
                    $put($element['labels'], $end, "{$path}.labels.{$end}");
                }
            }
        };

        foreach (self::DOCUMENT_TEXTS as $key) {
            $put($def, $key, $key);
        }
        foreach (self::list($def['header'] ?? null) as $j => $item) {
            $element($item, "header[{$j}]");
        }
        foreach (self::sections($def) as [$section, $path]) {
            $put($section, 'title', "{$path}.title");
            $put($section, 'instructions', "{$path}.instructions");
            foreach (['fields', 'rows', 'items', 'columns'] as $container) {
                foreach (self::list($section[$container] ?? null) as $j => $item) {
                    $element($item, "{$path}.{$container}[{$j}]");
                }
            }
            foreach (self::list($section['column_groups'] ?? null) as $k => $group) {
                if (is_array($group)) {
                    $put($group, 'label', "{$path}.column_groups[{$k}].label");
                }
            }
            if (is_array($section['row_label_column'] ?? null)) {
                $put($section['row_label_column'], 'label', "{$path}.row_label_column.label");
            } else {
                $put($section, 'row_label_column', "{$path}.row_label_column");
            }
            $put($section, 'totals_label', "{$path}.totals_label");
            foreach (self::list($section['entries'] ?? null) as $k => $entry) {
                if (is_array($entry)) {
                    $put($entry, 'label', "{$path}.entries[{$k}].label");
                }
            }
            foreach (['row_checks', 'block_checks', 'checks'] as $container) {
                $checks($section[$container] ?? null, "{$path}.{$container}");
            }
        }
        foreach (self::list($def['pages'] ?? null) as $i => $page) {
            if (is_array($page)) {
                $put($page, 'title', "pages[{$i}].title");
            }
        }
        $checks($def['checks'] ?? null, 'checks');

        return $out;
    }

    /** Does the label's English hold a letter once `{tokens}` are removed? */
    private static function needsTranslation(mixed $label): bool
    {
        $english = is_array($label) ? ($label['en'] ?? null) : $label;
        if (! is_string($english)) {
            return false;
        }

        return preg_match('/\p{L}/u', (string) preg_replace('/\{[^}]*\}/u', '', $english)) === 1;
    }

    /** A label with English text: a non-blank text, or {en: non-blank, ...}. */
    private static function hasEnglish(mixed $label): bool
    {
        if (is_string($label)) {
            return trim($label) !== '';
        }

        return is_array($label) && is_string($label['en'] ?? null) && trim($label['en']) !== '';
    }

    /**
     * Every section with its path, each followed by its inner block sections.
     *
     * @return list<array{0: array<string, mixed>, 1: string}>
     */
    private static function sections(array $def): array
    {
        $out = [];
        $walk = function (array $section, string $path) use (&$walk, &$out): void {
            $out[] = [$section, $path];
            foreach (self::list($section['block_sections'] ?? null) as $j => $inner) {
                if (is_array($inner)) {
                    $walk($inner, "{$path}.block_sections[{$j}]");
                }
            }
        };
        foreach (self::list($def['sections'] ?? null) as $i => $section) {
            if (is_array($section)) {
                $walk($section, "sections[{$i}]");
            }
        }

        return $out;
    }

    /** @return array<int|string, mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
