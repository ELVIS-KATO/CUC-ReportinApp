<?php

namespace App\Forms;

/**
 * Upgrades a form definition to schema v2 when it is read (L106, L107; docs/form-definition-v2.md).
 * Stored `form_versions.definition` rows are never rewritten (D45): every reader goes through this
 * class instead (the FormVersion cast and the Definition constructor), so old submissions keep
 * rendering on the version they were filled on, seen through the v2 shape.
 *
 * Pure and idempotent: a v2 input (`schema_version: 2`) comes back unchanged, so the validator can
 * still flag v1 keys left in a document that claims to be v2. The TypeScript mirror is
 * `app/src/features/forms/upgrade.ts`; both are held to `tests/definition-vectors.json`.
 */
final class DefinitionUpgrader
{
    public const VERSION = 2;

    /** Field-level v1 keys that only document the paper; v2 keeps them under `_notes`. */
    private const NOTE_KEYS = ['label_source', 'system_count'];

    /** Section-level v1 keys nothing reads (routing lives in form_audiences, D27). */
    private const DROPPED_SECTION_KEYS = ['visible_to', 'assigned_role'];

    public static function isV2(array $definition): bool
    {
        return ($definition['schema_version'] ?? null) === self::VERSION;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function toV2(array $definition): array
    {
        $marker = $definition['schema_version'] ?? null;
        if ($marker !== null && $marker !== 1) {
            // v2 (or an unknown marker, which the validator reports): never touched here.
            return $definition;
        }

        $out = $definition;
        unset($out['schema_version'], $out['visible_to'], $out['assigned_role']);

        $scopeSwitch = $out['scope_switch'] ?? null;
        unset($out['scope_switch']);
        if (! array_key_exists('entry_mode', $out)) {
            $out['entry_mode'] = $scopeSwitch === true ? 'both' : 'district';
        }

        if (isset($out['print']) && is_array($out['print'])) {
            unset($out['print']['template']);
            if ($out['print'] === []) {
                unset($out['print']);
            }
        }

        if (isset($out['sections']) && is_array($out['sections'])) {
            $out['sections'] = array_map(
                fn ($section) => is_array($section) ? self::section($section) : $section,
                $out['sections'],
            );
        }
        foreach (['header'] as $container) {
            if (isset($out[$container]) && is_array($out[$container])) {
                $out[$container] = self::elements($out[$container]);
            }
        }

        return ['schema_version' => self::VERSION] + $out;
    }

    /** @param array<string, mixed> $section */
    private static function section(array $section): array
    {
        foreach (self::DROPPED_SECTION_KEYS as $key) {
            unset($section[$key]);
        }

        if (array_key_exists('title', $section)) {
            $section['title'] = self::stripDepartmentTag($section['title']);
            if (! array_key_exists('letter', $section)) {
                [$letter, $title] = self::splitLetter($section['title']);
                if ($letter !== null) {
                    $section['letter'] = $letter;
                    $section['title'] = $title;
                }
            }
        }

        foreach (['fields', 'items', 'rows', 'columns'] as $container) {
            if (isset($section[$container]) && is_array($section[$container])) {
                $section[$container] = self::elements($section[$container]);
            }
        }
        if (isset($section['block_sections']) && is_array($section['block_sections'])) {
            $section['block_sections'] = array_map(
                fn ($inner) => is_array($inner) ? self::section($inner) : $inner,
                $section['block_sections'],
            );
        }

        return $section;
    }

    /**
     * @param  array<int, mixed>  $elements
     * @return array<int, mixed>
     */
    private static function elements(array $elements): array
    {
        foreach ($elements as $i => $element) {
            if (! is_array($element)) {
                continue;
            }
            if (($element['type'] ?? null) === 'choice') {
                $element['type'] = 'single_choice';
            }
            foreach (self::NOTE_KEYS as $key) {
                if (array_key_exists($key, $element)) {
                    $notes = is_array($element['_notes'] ?? null) ? $element['_notes'] : [];
                    $notes[$key] = $element[$key];
                    $element['_notes'] = $notes;
                    unset($element[$key]);
                }
            }
            $elements[$i] = $element;
        }

        return $elements;
    }

    /**
     * "A. GENERAL INFORMATION" -> ['A', 'GENERAL INFORMATION'] (every language that carries the
     * same "A. " prefix loses it). Any other title is kept exactly as written (D44).
     *
     * @return array{0: string|null, 1: mixed}
     */
    private static function splitLetter(mixed $title): array
    {
        $english = is_array($title) ? ($title['en'] ?? null) : $title;
        if (! is_string($english) || ! preg_match('/^([A-Z])\.\s+(\S.*)$/su', $english, $m)) {
            return [null, $title];
        }
        $letter = $m[1];
        if (! is_array($title)) {
            return [$letter, $m[2]];
        }
        foreach ($title as $locale => $text) {
            if (is_string($text) && preg_match('/^'.$letter.'\.\s+(\S.*)$/su', $text, $mm)) {
                $title[$locale] = $mm[1];
            }
        }

        return [$letter, $title];
    }

    /** D71: a trailing bracketed department tag ("… [Stewardship]") is routing, never printed. */
    private static function stripDepartmentTag(mixed $title): mixed
    {
        $strip = fn ($text) => is_string($text) ? preg_replace('/\s*\[[^\[\]]+\]\s*$/u', '', $text) : $text;

        return is_array($title) ? array_map($strip, $title) : $strip($title);
    }
}
