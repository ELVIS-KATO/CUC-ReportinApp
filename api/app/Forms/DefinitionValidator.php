<?php

namespace App\Forms;

use App\Forms\Formula\FormulaException;
use App\Forms\Formula\Parser;
use App\Services\ReportingRules;

/**
 * The one validator of the form definition format (schema v2, docs/form-definition-v2.md).
 * `Definition` (the engine) and `DesignController` (the form builder) both call it, and
 * `tests/definition-vectors.json` holds it to the same error codes as the TypeScript mirror.
 *
 * It validates the document as given: callers upgrade v1 first (DefinitionUpgrader::toV2), so a
 * v1 key left in a document that says it is v2 is reported as `removed_key`.
 *
 * Each issue: {path: JSON-ish path ("sections[2].fields[0].type") or null, code, message, severity,
 * meta?}. Codes are the contract; messages are English text for the builder. `severity` is `error`
 * except for the warnings of `warnings()`.
 *
 * Two modes (D45). `issues()` is the full v2 rule set, run where a definition is published (the
 * form builder and FormSeeder). `structural()` is what the engine needs to run a stored version:
 * keys, layouts, types, cycles, checks and parseable calculations. Versions published before
 * schema v2 were only held to those rules (a choice with no options, a min written as text), and
 * they must keep loading so their reports can still be saved, sent and printed.
 *
 * Phase 5 (section 10.1, L143, L144, L154): `issues()` also reports `missing_label`,
 * `unknown_reference` and `circular_formula`; `review()` adds the owner checks for submit-for-review
 * and publish; `warnings()` lists `missing_translation`. A builder draft saves on `structural()`
 * alone and gets the rest back as issues.
 */
final class DefinitionValidator
{
    public const FIELD_TYPES = [
        'integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date', 'month',
        'yes_no', 'single_choice', 'multi_choice', 'checkbox_group', 'rating', 'static_text',
        'attachment', 'auto', 'calculated', 'declaration',
    ];

    /** Row markers inside `rows`/`fields`/`items`: no key, no answer. */
    public const MARKER_TYPES = ['heading', 'blank'];

    public const CHOICE_TYPES = ['single_choice', 'multi_choice', 'checkbox_group'];

    public const LAYOUTS = [
        'fields', 'table', 'repeating_table', 'church_table', 'two_column_items', 'matrix', 'blocks',
        'narrative', 'sign_off',
    ];

    public const ENTRY_MODES = ['district', 'per_church', 'both'];

    public const PAPERS = ['A4'];

    public const ORIENTATIONS = ['portrait', 'landscape'];

    public const ALIGNS = ['left', 'center', 'right'];

    public const ZERO_RULES = ['allowed', 'not_allowed'];

    /** Who can confirm a report digitally (D3): the sender, the treasury sign-off sides, the receiver. */
    public const SIGN_OFF_ROLES = ['submitter', 'treasurer', 'pastor', 'receiver'];

    public const MIN_FONT_PT = 8;

    /** Formula functions that read other reports or the register; `visible_if` may not use them. */
    public const HOST_FUNCTIONS = [
        'prev', 'prev_year', 'church_count', 'stats_metric', 'monthly_sum', 'church_stat_count', 'dept_reports_count',
    ];

    /** @var list<array{path: string|null, code: string, message: string, severity: string}> */
    private array $issues = [];

    /** @var array<string, string> field key => first path */
    private array $fieldKeys = [];

    /** False for the engine's structural check of a stored version (see the class comment). */
    private bool $strict = true;

    /**
     * @param  bool  $complete  a whole publishable form (title and subject level required); false
     *                          for the engine's fragments (block definitions, test fixtures)
     * @return list<array{path: string|null, code: string, message: string}>
     */
    public static function issues(array $definition, bool $complete = true): array
    {
        $validator = new self;
        $validator->document($definition, $complete);

        // Phase 5 (section 10.1, L144): empty English labels, unknown references, circular formulas.
        return [...$validator->issues, ...LabelChecks::missingLabels($definition), ...FormulaReferences::issues($definition)];
    }

    /**
     * The review and publish checks (section 10.1, D27): the strict checks plus the owner, which
     * must be exactly one key of an existing department or office of the conference. They run on
     * submit-for-review, on publish, in the builder's issues on save, and in FormSeeder.
     *
     * @param  list<string>  $unitKeys  the keys of the conference's departments and offices
     * @return list<array{path: string|null, code: string, message: string, severity: string, meta?: array<string, mixed>}>
     */
    public static function review(array $definition, array $unitKeys): array
    {
        $issues = self::issues($definition);
        $owner = $definition['owner_department'] ?? null;
        if ($owner === null || $owner === '' || $owner === []) {
            $issues[] = ['path' => 'owner_department', 'code' => 'missing_owner', 'message' => 'the form needs an owning department or office', 'severity' => 'error'];
        } elseif (! is_string($owner) || ! in_array($owner, $unitKeys, true)) {
            $issues[] = ['path' => 'owner_department', 'code' => 'unknown_owner', 'message' => 'owner_department must be the key of one department or office', 'severity' => 'error'];
        }

        return $issues;
    }

    /**
     * Warnings that never block anything (L154): today `missing_translation`, once per label per
     * enabled language other than English.
     *
     * @param  list<string>  $locales
     * @return list<array{path: string, code: string, message: string, severity: string, meta: array{locale: string}}>
     */
    public static function warnings(array $definition, array $locales = ['lg']): array
    {
        return LabelChecks::missingTranslations($definition, array_values(array_filter($locales, fn ($l) => is_string($l) && $l !== 'en')));
    }

    /**
     * The structural rules the engine needs to run a stored version (keys, layouts, types, cycle,
     * checks, parseable calc and expr): the rules a version published before schema v2 met.
     *
     * @return list<array{path: string|null, code: string, message: string}>
     */
    public static function structural(array $definition): array
    {
        $validator = new self;
        $validator->strict = false;
        $validator->document($definition, false);

        return $validator->issues;
    }

    private function document(array $def, bool $complete): void
    {
        $required = $complete ? ['key', 'title', 'cycle', 'subject_level', 'sections'] : ['key', 'cycle', 'sections'];
        foreach ($required as $name) {
            if (empty($def[$name])) {
                $this->add($name, "missing_{$name}", "missing '{$name}'");
            }
        }
        if (! $this->strict) {
            $this->structure($def);

            return;
        }
        if (array_key_exists('schema_version', $def) && $def['schema_version'] !== DefinitionUpgrader::VERSION) {
            $this->add('schema_version', 'invalid_schema_version', 'schema_version must be 2');
        }
        if (isset($def['cycle']) && ! in_array($def['cycle'], ReportingRules::CYCLES, true)) {
            $cycle = is_scalar($def['cycle']) ? (string) $def['cycle'] : '?';
            $this->add('cycle', 'unknown_cycle', "unknown cycle '{$cycle}'");
        }
        if (array_key_exists('applies_from', $def) && $def['applies_from'] !== null) {
            $date = is_string($def['applies_from']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $def['applies_from']) : false;
            if ($date === false || $date->format('Y-m-d') !== $def['applies_from']) {
                $this->add('applies_from', 'invalid_applies_from', 'applies_from must be a date written YYYY-MM-DD');
            }
        }
        if (! array_key_exists('entry_mode', $def)) {
            $this->add('entry_mode', 'missing_entry_mode', "missing 'entry_mode'");
        } elseif (! in_array($def['entry_mode'], self::ENTRY_MODES, true)) {
            $this->add('entry_mode', 'invalid_entry_mode', 'entry_mode must be district, per_church or both');
        }
        foreach (['scope_switch', 'visible_to', 'assigned_role'] as $removed) {
            if (array_key_exists($removed, $def)) {
                $this->add($removed, 'removed_key', "'{$removed}' is not part of schema v2");
            }
        }
        $this->print($def);

        $sections = $def['sections'] ?? [];
        if (! is_array($sections) || ! array_is_list($sections)) {
            $this->add('sections', 'invalid_sections', 'sections must be a list');
            $sections = [];
        }
        $sectionKeys = [];
        foreach ($sections as $i => $section) {
            $path = "sections[{$i}]";
            if (! is_array($section)) {
                $this->add($path, 'invalid_section', 'a section must be an object');

                continue;
            }
            $this->section($section, $path, false);
            $key = $section['key'] ?? null;
            if (is_string($key) && $key !== '') {
                if (isset($sectionKeys[$key])) {
                    $this->add("{$path}.key", 'duplicate_section_key', "duplicate section key '{$key}'");
                }
                $sectionKeys[$key] = true;
            }
        }

        foreach ((array) ($def['checks'] ?? []) as $j => $check) {
            $this->check($check, "checks[{$j}]");
        }
        $this->pages($def, array_keys($sectionKeys));
    }

    /** The structural walk of `structural()`: the rules the engine needs to run a stored version. */
    private function structure(array $def): void
    {
        if (isset($def['cycle']) && ! in_array($def['cycle'], ReportingRules::CYCLES, true)) {
            $cycle = is_scalar($def['cycle']) ? (string) $def['cycle'] : '?';
            $this->add('cycle', 'unknown_cycle', "unknown cycle '{$cycle}'");
        }
        $sections = $def['sections'] ?? [];
        if (! is_array($sections) || ! array_is_list($sections)) {
            $this->add('sections', 'invalid_sections', 'sections must be a list');
            $sections = [];
        }
        $sectionKeys = [];
        foreach ($sections as $i => $section) {
            if (! is_array($section)) {
                $this->add("sections[{$i}]", 'invalid_section', 'a section must be an object');

                continue;
            }
            $this->sectionStructure($section, "sections[{$i}]", false);
            $key = $section['key'] ?? null;
            if (is_string($key) && $key !== '') {
                if (isset($sectionKeys[$key])) {
                    $this->add("sections[{$i}].key", 'duplicate_section_key', "duplicate section key '{$key}'");
                }
                $sectionKeys[$key] = true;
            }
        }
        foreach ((array) ($def['checks'] ?? []) as $j => $check) {
            $this->check($check, "checks[{$j}]");
        }
    }

    private function sectionStructure(array $section, string $base, bool $inBlock): void
    {
        if (empty($section['key']) || ! is_string($section['key'])) {
            $this->add("{$base}.key", 'missing_section_key', 'section is missing a key');
        }
        $layout = $section['layout'] ?? null;
        if (empty($layout)) {
            $this->add("{$base}.layout", 'missing_layout', 'section is missing a layout');
        } elseif (! in_array($layout, self::LAYOUTS, true)) {
            $name = is_scalar($layout) ? (string) $layout : '?';
            $this->add("{$base}.layout", 'unknown_layout', "unknown layout '{$name}'");
        } elseif ($inBlock && in_array($layout, ['blocks', 'church_table'], true)) {
            $this->add("{$base}.layout", 'blocks_nesting', 'blocks cannot nest blocks or church tables');
        }
        foreach (['fields', 'rows', 'items'] as $container) {
            foreach ((array) ($section[$container] ?? []) as $j => $element) {
                $path = "{$base}.{$container}[{$j}]";
                if (! is_array($element)) {
                    $this->add($path, 'invalid_field', 'an element must be an object');

                    continue;
                }
                if (in_array($element['type'] ?? null, self::MARKER_TYPES, true)) {
                    continue;
                }
                $key = $element['key'] ?? null;
                if (empty($key) || ! is_scalar($key)) {
                    $this->add("{$path}.key", 'missing_field_key', 'element is missing a key');
                } elseif (isset($this->fieldKeys[(string) $key])) {
                    $this->add("{$path}.key", 'duplicate_field_key', "duplicate field key '{$key}' (first at {$this->fieldKeys[(string) $key]})");
                } else {
                    $this->fieldKeys[(string) $key] = $path;
                }
                $this->typeAndCalc($element, $path);
            }
        }
        foreach ((array) ($section['columns'] ?? []) as $j => $column) {
            $path = "{$base}.columns[{$j}]";
            if (! is_array($column)) {
                $this->add($path, 'invalid_column', 'a column must be an object');

                continue;
            }
            if (empty($column['key'])) {
                $this->add("{$path}.key", 'missing_column_key', 'column is missing a key');
            }
            $this->typeAndCalc($column, $path);
        }
        foreach (['row_checks', 'block_checks', 'checks'] as $container) {
            foreach ((array) ($section[$container] ?? []) as $j => $check) {
                $this->check($check, "{$base}.{$container}[{$j}]");
            }
        }
        foreach ((array) ($section['block_sections'] ?? []) as $j => $inner) {
            if (is_array($inner)) {
                $this->sectionStructure($inner, "{$base}.block_sections[{$j}]", true);
            }
        }
    }

    private function typeAndCalc(array $element, string $path): void
    {
        $type = $element['type'] ?? 'integer';
        if (! in_array($type, self::FIELD_TYPES, true)) {
            $name = is_scalar($type) ? (string) $type : '?';
            $this->add("{$path}.type", 'unknown_type', "unknown type '{$name}'");
        }
        foreach (['calc', 'expr'] as $name) {
            $this->formula($element[$name] ?? null, "{$path}.{$name}");
        }
    }

    private function print(array $def): void
    {
        if (! array_key_exists('print', $def)) {
            return;
        }
        $print = $def['print'];
        if (! is_array($print) || ($print !== [] && array_is_list($print))) {
            $this->add('print', 'invalid_print', 'print must be an object');

            return;
        }
        if (array_key_exists('template', $print)) {
            $this->add('print.template', 'removed_key', "'print.template' is not part of schema v2");
        }
        if (array_key_exists('paper', $print) && ! in_array($print['paper'], self::PAPERS, true)) {
            $this->add('print.paper', 'invalid_paper', 'paper must be A4');
        }
        if (array_key_exists('orientation', $print) && ! in_array($print['orientation'], self::ORIENTATIONS, true)) {
            $this->add('print.orientation', 'invalid_orientation', 'orientation must be portrait or landscape');
        }
        if (array_key_exists('font_pt', $print) && (! self::isNumber($print['font_pt']) || $print['font_pt'] < self::MIN_FONT_PT)) {
            $this->add('print.font_pt', 'invalid_font_pt', 'font_pt must be a number of at least '.self::MIN_FONT_PT);
        }
        if (array_key_exists('margins_mm', $print)) {
            $margins = $print['margins_mm'];
            $ok = self::isNumber($margins) ? $margins >= 0 : (is_array($margins) && $margins !== [] && ! array_is_list($margins));
            if ($ok && is_array($margins)) {
                foreach ($margins as $side => $value) {
                    if (! in_array($side, ['top', 'right', 'bottom', 'left'], true) || ! self::isNumber($value) || $value < 0) {
                        $ok = false;
                    }
                }
            }
            if (! $ok) {
                $this->add('print.margins_mm', 'invalid_margins', 'margins_mm must be a number or {top, right, bottom, left} of non-negative numbers');
            }
        }
    }

    private function section(array $section, string $base, bool $inBlock): void
    {
        if (empty($section['key']) || ! is_string($section['key'])) {
            $this->add("{$base}.key", 'missing_section_key', 'section is missing a key');
        }
        $layout = $section['layout'] ?? null;
        if (empty($layout)) {
            $this->add("{$base}.layout", 'missing_layout', 'section is missing a layout');
        } elseif (! in_array($layout, self::LAYOUTS, true)) {
            $name = is_scalar($layout) ? (string) $layout : '?';
            $this->add("{$base}.layout", 'unknown_layout', "unknown layout '{$name}'");
        } elseif ($inBlock && in_array($layout, ['blocks', 'church_table'], true)) {
            $this->add("{$base}.layout", 'blocks_nesting', 'blocks cannot nest blocks or church tables');
        }
        foreach (['visible_to', 'assigned_role'] as $removed) {
            if (array_key_exists($removed, $section)) {
                $this->add("{$base}.{$removed}", 'removed_key', "'{$removed}' is not part of schema v2");
            }
        }
        if (array_key_exists('letter', $section) && $section['letter'] !== null
            && ! (is_string($section['letter']) && preg_match('/^[A-Z0-9]{1,3}$/', $section['letter']))) {
            $this->add("{$base}.letter", 'invalid_letter', 'letter must be 1 to 3 capital letters or digits');
        }
        foreach (['page_break_before', 'keep_together', 'review_panel'] as $flag) {
            if (array_key_exists($flag, $section) && ! is_bool($section[$flag])) {
                $this->add("{$base}.{$flag}", 'invalid_boolean', "{$flag} must be true or false");
            }
        }
        if (array_key_exists('print_as', $section) && ! ($section['print_as'] === 'row' && $layout === 'fields')) {
            $this->add("{$base}.print_as", 'invalid_print_as', "print_as must be 'row', on a fields section");
        }
        $this->visibleIf($section, $base);

        foreach (['fields', 'rows', 'items'] as $container) {
            foreach ((array) ($section[$container] ?? []) as $j => $element) {
                $this->element($element, "{$base}.{$container}[{$j}]", $layout === 'matrix' && $container === 'rows');
            }
        }
        $columnKeys = [];
        foreach ((array) ($section['columns'] ?? []) as $j => $column) {
            $path = "{$base}.columns[{$j}]";
            if (! is_array($column)) {
                $this->add($path, 'invalid_column', 'a column must be an object');

                continue;
            }
            if (empty($column['key'])) {
                $this->add("{$path}.key", 'missing_column_key', 'column is missing a key');
            } elseif (isset($columnKeys[$column['key']])) {
                $this->add("{$path}.key", 'duplicate_column_key', "duplicate column key '{$column['key']}'");
            } else {
                $columnKeys[$column['key']] = true;
            }
            $type = $column['type'] ?? 'integer';
            if (in_array($type, ['static_text', ...self::MARKER_TYPES], true)) {
                $this->add("{$path}.type", 'invalid_column_type', "a column cannot be '{$type}'");
            } else {
                $this->typed($column, $path);
            }
            if (array_key_exists('width', $column) && (! self::isNumber($column['width']) || $column['width'] <= 0)) {
                $this->add("{$path}.width", 'invalid_width', 'width must be a positive number');
            }
            if (array_key_exists('align', $column) && ! in_array($column['align'], self::ALIGNS, true)) {
                $this->add("{$path}.align", 'invalid_align', 'align must be left, center or right');
            }
        }

        foreach (['row_checks', 'block_checks', 'checks'] as $container) {
            foreach ((array) ($section[$container] ?? []) as $j => $check) {
                $this->check($check, "{$base}.{$container}[{$j}]");
            }
        }
        foreach ((array) ($section['block_sections'] ?? []) as $j => $inner) {
            if (is_array($inner)) {
                $this->section($inner, "{$base}.block_sections[{$j}]", true);
            }
        }

        if ($layout === 'sign_off') {
            $entries = $section['entries'] ?? null;
            if (! is_array($entries) || $entries === [] || ! array_is_list($entries)) {
                $this->add("{$base}.entries", 'missing_sign_off_entries', 'a sign_off section needs entries');
            } else {
                foreach ($entries as $j => $entry) {
                    $path = "{$base}.entries[{$j}]";
                    if (! is_array($entry) || ! self::isLabel($entry['label'] ?? null)) {
                        $this->add($path, 'invalid_sign_off_entry', 'a sign_off entry needs role and label');
                    } elseif (! in_array($entry['role'] ?? null, self::SIGN_OFF_ROLES, true)) {
                        $this->add("{$path}.role", 'invalid_sign_off_role', 'role must be one of '.implode(', ', self::SIGN_OFF_ROLES));
                    }
                }
            }
        }
    }

    /** A field, item or row. Matrix rows are row labels (no type of their own, no answer). */
    private function element(mixed $element, string $path, bool $matrixRow): void
    {
        if (! is_array($element)) {
            $this->add($path, 'invalid_field', 'an element must be an object');

            return;
        }
        $type = $element['type'] ?? null;
        if (in_array($type, self::MARKER_TYPES, true)) {
            return;
        }
        $key = $element['key'] ?? null;
        if (empty($key) || ! is_scalar($key)) {
            $this->add("{$path}.key", 'missing_field_key', 'element is missing a key');
        } elseif (isset($this->fieldKeys[(string) $key])) {
            $this->add("{$path}.key", 'duplicate_field_key', "duplicate field key '{$key}' (first at {$this->fieldKeys[(string) $key]})");
        } else {
            $this->fieldKeys[(string) $key] = $path;
        }
        if ($matrixRow) {
            $this->visibleIf($element, $path);

            return;
        }
        $this->typed($element, $path);
        if ($type === 'static_text') {
            if (! self::isLabel($element['text'] ?? null) && ! self::isLabel($element['label'] ?? null)) {
                $this->add("{$path}.text", 'missing_text', 'static_text needs text');
            }
            if (! empty($element['required'])) {
                $this->add("{$path}.required", 'invalid_static_text', 'static_text has no answer and cannot be required');
            }
        }
    }

    /** Rules shared by fields and columns: type, options, rating scale, zero, range, formulas. */
    private function typed(array $element, string $path): void
    {
        $type = $element['type'] ?? 'integer';
        if (! in_array($type, self::FIELD_TYPES, true)) {
            $name = is_scalar($type) ? (string) $type : '?';
            $this->add("{$path}.type", 'unknown_type', "unknown type '{$name}'");
        }
        foreach (['label_source', 'system_count'] as $removed) {
            if (array_key_exists($removed, $element)) {
                $this->add("{$path}.{$removed}", 'removed_key', "'{$removed}' belongs under _notes in schema v2");
            }
        }
        if (in_array($type, self::CHOICE_TYPES, true)) {
            $this->options($element, $path);
        }
        if ($type === 'rating') {
            $this->rating($element, $path);
        }
        if (array_key_exists('zero', $element) && ! in_array($element['zero'], self::ZERO_RULES, true)) {
            $this->add("{$path}.zero", 'invalid_zero', 'zero must be allowed or not_allowed');
        }
        if ($type !== 'rating') {
            $min = $element['min'] ?? null;
            $max = $element['max'] ?? null;
            if (($min !== null && ! self::isNumber($min)) || ($max !== null && ! self::isNumber($max))
                || ($min !== null && $max !== null && self::isNumber($min) && self::isNumber($max) && $min > $max)) {
                $this->add("{$path}.min", 'invalid_range', 'min and max must be numbers with min not above max');
            }
        }
        foreach (['calc', 'expr', 'default_expr'] as $name) {
            $this->formula($element[$name] ?? null, "{$path}.{$name}");
        }
        $this->visibleIf($element, $path);
    }

    private function options(array $element, string $path): void
    {
        $options = $element['options'] ?? null;
        if (! is_array($options) || $options === []) {
            $this->add("{$path}.options", 'missing_options', 'a choice needs options');

            return;
        }
        $seen = [];
        foreach ($options as $option) {
            $value = is_array($option) ? ($option['value'] ?? null) : null;
            if (! array_is_list($options) || ! is_string($value) || $value === '' || isset($seen[$value])
                || ! (self::isLabel($option['label'] ?? null))) {
                $this->add("{$path}.options", 'invalid_options', 'options must be a list of {value, label} with unique non-empty text values');

                return;
            }
            $seen[$value] = true;
        }
    }

    private function rating(array $element, string $path): void
    {
        [$min, $max, $step] = Rating::scale($element);
        $ok = self::isNumber($min) && self::isNumber($max) && self::isNumber($step) && $step > 0 && $min < $max;
        if ($ok) {
            $steps = ($max - $min) / $step;
            $ok = abs($steps - round($steps)) < 1e-9;
        }
        if ($ok && array_key_exists('labels', $element)) {
            $labels = $element['labels'];
            $ok = is_array($labels) && ! array_is_list($labels);
            foreach ($ok ? $labels : [] as $end => $label) {
                if (! in_array($end, ['min', 'max'], true) || ! self::isLabel($label)) {
                    $ok = false;
                }
            }
        }
        if (! $ok) {
            $this->add($path, 'invalid_rating', 'rating needs min < max, a positive step that divides the range, and labels {min?, max?}');
        }
    }

    private function visibleIf(array $element, string $path): void
    {
        if (! array_key_exists('visible_if', $element)) {
            return;
        }
        $ast = $this->formula($element['visible_if'], "{$path}.visible_if", true);
        if ($ast !== null && self::usesHostFunction($ast)) {
            $this->add("{$path}.visible_if", 'invalid_visible_if', 'visible_if may only read this report\'s own answers');
        }
    }

    private function check(mixed $check, string $path): void
    {
        if (! is_array($check)) {
            $this->add($path, 'invalid_check', 'a check must be an object');

            return;
        }
        foreach (['id', 'severity', 'expr'] as $name) {
            if (empty($check[$name])) {
                $this->add("{$path}.{$name}", 'missing_check_'.$name, "check missing '{$name}'");
            }
        }
        if (! empty($check['severity']) && ! in_array($check['severity'], ['error', 'warning'], true)) {
            $this->add("{$path}.severity", 'invalid_severity', 'severity must be error or warning');
        }
        if (! empty($check['expr'])) {
            $this->formula($check['expr'], "{$path}.expr");
        }
    }

    private function pages(array $def, array $sectionKeys): void
    {
        if (! array_key_exists('pages', $def)) {
            return;
        }
        $pages = $def['pages'];
        if (! is_array($pages) || $pages === [] || ! array_is_list($pages)) {
            $this->add('pages', 'invalid_pages', 'pages must be a non-empty list');

            return;
        }
        $placed = [];
        $numbers = [];
        foreach ($pages as $i => $page) {
            $path = "pages[{$i}]";
            if (! is_array($page) || ! is_int($page['no'] ?? null) || $page['no'] < 1
                || ! is_array($page['sections'] ?? null) || $page['sections'] === [] || ! array_is_list($page['sections'])
                || (array_key_exists('title', $page) && $page['title'] !== null && ! self::isLabel($page['title']))) {
                $this->add($path, 'invalid_page', 'a page needs no (a positive integer) and a list of section keys');

                continue;
            }
            if (isset($numbers[$page['no']])) {
                $this->add("{$path}.no", 'duplicate_page_no', "page {$page['no']} appears twice");
            }
            $numbers[$page['no']] = true;
            foreach ($page['sections'] as $key) {
                if (! is_string($key) || ! in_array($key, $sectionKeys, true)) {
                    $name = is_scalar($key) ? (string) $key : '?';
                    $this->add("{$path}.sections", 'unknown_page_section', "page {$page['no']} names unknown section '{$name}'");
                } elseif (isset($placed[$key])) {
                    $this->add("{$path}.sections", 'section_in_two_pages', "section '{$key}' is on more than one page");
                } else {
                    $placed[$key] = true;
                }
            }
        }
        foreach ($sectionKeys as $key) {
            if (! isset($placed[$key])) {
                $this->add('pages', 'section_not_in_page', "section '{$key}' is on no page");
            }
        }
    }

    /** @return array<string, mixed>|null the parsed tree, null when absent or invalid */
    private function formula(mixed $expr, string $path, bool $required = false): ?array
    {
        if ($expr === null && ! $required) {
            return null;
        }
        if (! is_string($expr) || trim($expr) === '') {
            $this->add($path, 'invalid_formula', 'expression must be a non-empty string');

            return null;
        }
        try {
            return Parser::parse($expr);
        } catch (FormulaException $e) {
            $this->add($path, 'invalid_formula', "bad formula '{$expr}': {$e->getMessage()}");

            return null;
        }
    }

    private static function usesHostFunction(array $node): bool
    {
        if (($node['type'] ?? null) === 'call' && in_array($node['name'] ?? null, self::HOST_FUNCTIONS, true)) {
            return true;
        }
        foreach ($node as $child) {
            if (is_array($child) && (isset($child['type']) ? self::usesHostFunction($child) : self::anyHost($child))) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int|string, mixed> $nodes */
    private static function anyHost(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (is_array($node) && self::usesHostFunction($node)) {
                return true;
            }
        }

        return false;
    }

    /** A label: a text, or a {en, lg?} object with English text. */
    private static function isLabel(mixed $label): bool
    {
        if (is_string($label)) {
            return trim($label) !== '';
        }

        return is_array($label) && is_string($label['en'] ?? null) && trim($label['en']) !== '';
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

    private function add(?string $path, string $code, string $message): void
    {
        $this->issues[] = ['path' => $path, 'code' => $code, 'message' => $message, 'severity' => 'error'];
    }
}
