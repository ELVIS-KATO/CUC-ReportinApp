<?php

namespace App\Services\Translations;

use App\Models\Translation;

/**
 * Form-label translations (namespace `form`, L11): an overlay applied when a form is shown,
 * previewed or printed. A published version never changes and no version is created.
 *
 * Label paths: walk the definition; an object property adds its name, a list element adds its
 * `key` (else `value`, else `id`, else its index); a label object (`{en, lg?}`) ends the path.
 * Examples: `title`, `sections.report.fields.retreats.label`, `sections.stats.columns.6.label`.
 */
final class FormLabels
{
    public const MAX_PATH = 191;

    /** @return array<string, array<string, mixed>> path => label object, in definition order */
    public static function paths(array $definition): array
    {
        $out = [];
        self::walk($definition, '', function (string $path, array $label) use (&$out) {
            $out[$path] ??= $label;

            return $label;
        });

        return $out;
    }

    /** The definition with every saved translation of the form written into its label objects. */
    public static function overlay(array $definition, string $formKey, int $conferenceId): array
    {
        $overrides = self::overrides($formKey, $conferenceId);
        if ($overrides === []) {
            return $definition;
        }

        $overlaid = self::walk($definition, '', function (string $path, array $label) use ($overrides) {
            foreach ($overrides[$path] ?? [] as $locale => $value) {
                $label[$locale] = $value;
            }

            return $label;
        });

        return self::withoutLetters($overlaid);
    }

    /**
     * A title saved before schema v2 split the section letter off (L107) may still start with it
     * ("A. EBIKWATA …"): the letter is printed apart, so it is dropped from the title text.
     */
    private static function withoutLetters(array $definition): array
    {
        $strip = function (array $sections) use (&$strip): array {
            foreach ($sections as $i => $section) {
                if (! is_array($section)) {
                    continue;
                }
                $letter = $section['letter'] ?? null;
                if (is_string($letter) && $letter !== '' && is_array($section['title'] ?? null)) {
                    $pattern = '/^'.preg_quote($letter, '/').'[.)]\s+/u';
                    foreach ($section['title'] as $locale => $text) {
                        if (is_string($text) && preg_match($pattern, $text)) {
                            $sections[$i]['title'][$locale] = (string) preg_replace($pattern, '', $text, 1);
                        }
                    }
                }
                if (is_array($section['block_sections'] ?? null)) {
                    $sections[$i]['block_sections'] = $strip($section['block_sections']);
                }
            }

            return $sections;
        };
        if (is_array($definition['sections'] ?? null)) {
            $definition['sections'] = $strip($definition['sections']);
        }

        return $definition;
    }

    /** @return array<string, array<string, string>> path => locale => value */
    public static function overrides(string $formKey, int $conferenceId): array
    {
        $out = [];
        $rows = Translation::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->where('namespace', 'form')->where('form_key', $formKey)->get(['locale', 'key', 'value']);
        foreach ($rows as $row) {
            $out[$row->key][$row->locale] = $row->value;
        }

        return $out;
    }

    /** A label object: a map holding `en`, whose keys are language codes and values text or null. */
    public static function isLabel(mixed $node): bool
    {
        if (! is_array($node) || $node === [] || array_is_list($node) || ! array_key_exists('en', $node)) {
            return false;
        }
        foreach ($node as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[a-z]{2}$/', $key) || ! ($value === null || is_string($value))) {
                return false;
            }
        }

        return true;
    }

    /** The label in a language, falling back to English (prints). */
    public static function text(mixed $label, string $locale = 'en'): string
    {
        if (is_string($label)) {
            return $label;
        }
        if (is_array($label)) {
            $value = $label[$locale] ?? null;

            return is_string($value) && $value !== '' ? $value : (string) ($label['en'] ?? '');
        }

        return '';
    }

    /** @param callable(string, array): array $visit */
    private static function walk(mixed $node, string $path, callable $visit): mixed
    {
        if (! is_array($node)) {
            return $node;
        }
        if ($path !== '' && self::isLabel($node)) {
            return strlen($path) <= self::MAX_PATH ? $visit($path, $node) : $node;
        }
        $list = array_is_list($node);
        foreach ($node as $index => $child) {
            if (! is_array($child)) {
                continue;
            }
            $segment = (string) $index;
            if ($list) {
                foreach (['key', 'value', 'id'] as $name) {
                    if (isset($child[$name]) && is_scalar($child[$name])) {
                        $segment = (string) $child[$name];
                        break;
                    }
                }
            }
            $node[$index] = self::walk($child, $path === '' ? $segment : $path.'.'.$segment, $visit);
        }

        return $node;
    }
}
