<?php

namespace App\Forms;

use App\Forms\Formula\FormulaException;
use App\Forms\Formula\Parser;
use App\Services\Export\PrintParts;
use App\Services\ReportingRules;
use App\Services\Treasury\TreasuryRollups;
use Illuminate\Support\Facades\Lang;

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
        // Phase 11 (L302.5): a giver picked from the church's list, in a giving repeating table only.
        'giver',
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
    public const SIGN_OFF_ROLES = ['submitter', 'treasurer', 'pastor', 'receiver',
        // Phase 11 (L305.4): the Executive Treasurer's office's Official Use record.
        'conference_receipt'];

    /** Phase 11 (L306): checks the server runs, at the dry run and at send. */
    public const SERVER_CHECKS = ['usual_range'];

    /** Phase 11 (L307, section 6.5): what a `rollup` reads. */
    public const ROLLUP_MEASURES = ['total', 'remitted', 'local'];

    public const ROLLUP_PARTS = ['period', 'month_1', 'month_2', 'month_3', 'ytd', 'calendar_ytd'];

    public const ROLLUP_KINDS = ['trust', 'local', 'combined'];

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

    /** @var list<string> the document's section keys, for a server check's `of` (L315.5.13) */
    private array $sectionKeyList = [];

    /** L315.5.13: `usual_range`'s numeric params and their bounds (the `treasury.usual_range.*` settings'). */
    private const SERVER_PARAMS = ['lookback' => [6, 52], 'min_weeks' => [3, 52], 'mad' => [1, 10], 'ratio' => [2, 10]];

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
        $this->sectionKeyList = array_values(array_filter(array_map(fn ($s) => is_array($s) ? ($s['key'] ?? null) : null, $sections), 'is_string'));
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
        $this->phase11Document($def, $sections);
    }

    /**
     * Phase 11 (L302.5, sections 3, 6.4, 6.5): `sign_off_requires` names attachment fields of the
     * form; `columns_from`, `rows_from` and `seed_rows_from` name the settings they expand and the
     * sections they read.
     *
     * @param  list<mixed>  $sections
     */
    private function phase11Document(array $def, array $sections): void
    {
        $attachments = [];
        $repeating = [];
        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            if (($section['layout'] ?? null) === 'repeating_table' && is_string($section['key'] ?? null)) {
                $repeating[$section['key']] = $section;
            }
            foreach (['fields', 'rows', 'items'] as $container) {
                foreach ((array) ($section[$container] ?? []) as $element) {
                    if (is_array($element) && ($element['type'] ?? null) === 'attachment' && is_string($element['key'] ?? null)) {
                        $attachments[$element['key']] = true;
                    }
                }
            }
        }
        if (array_key_exists('sign_off_requires', $def)) {
            $requires = $def['sign_off_requires'];
            $ok = is_array($requires) && array_is_list($requires);
            foreach ($ok ? $requires : [] as $condition) {
                $field = is_string($condition) && str_starts_with($condition, 'attachment:') ? substr($condition, 11) : null;
                if ($field === null || ! isset($attachments[$field])) {
                    $ok = false;
                }
            }
            if (! $ok) {
                $this->add('sign_off_requires', 'invalid_sign_off_requires', "sign_off_requires must be a list of 'attachment:<field key>' naming attachment fields");
            }
        }
        foreach ($sections as $i => $section) {
            if (! is_array($section)) {
                continue;
            }
            $layout = $section['layout'] ?? null;
            if (array_key_exists('columns_from', $section)) {
                $from = $section['columns_from'];
                $after = is_array($from) ? ($from['after'] ?? null) : null;
                $keys = array_map(fn ($c) => is_array($c) ? ($c['key'] ?? null) : null, (array) ($section['columns'] ?? []));
                if ($layout !== 'repeating_table' || ! is_array($from) || ($from['setting'] ?? null) !== FundExpansion::FUND_SETTING
                    || ($after !== null && ! in_array($after, $keys, true))) {
                    $this->add("sections[{$i}].columns_from", 'invalid_columns_from', 'columns_from needs a repeating table and the setting money.fund_columns (after: one of its columns)');
                }
            }
            if (array_key_exists('seed_rows_from', $section)) {
                $from = $section['seed_rows_from'];
                $keys = array_map(fn ($c) => is_array($c) ? ($c['key'] ?? null) : null, (array) ($section['columns'] ?? []));
                if ($layout !== 'repeating_table' || ! is_array($from) || ($from['setting'] ?? null) !== FundExpansion::DENOMINATION_SETTING
                    || ! in_array($from['column'] ?? null, $keys, true)) {
                    $this->add("sections[{$i}].seed_rows_from", 'invalid_rows_from', 'seed_rows_from needs a repeating table, the setting money.denominations and one of its columns');
                }
            }
            if (array_key_exists('rows_from', $section)) {
                $from = $section['rows_from'];
                $kinds = is_array($from) ? ($from['kind'] ?? null) : null;
                $of = is_array($from) ? ($from['of'] ?? null) : null;
                $kindsOk = is_array($kinds) && $kinds !== [] && array_is_list($kinds) && array_diff($kinds, FundExpansion::KINDS) === [];
                if ($layout !== 'table' || ! is_array($from) || ($from['setting'] ?? null) !== FundExpansion::FUND_SETTING || ! $kindsOk
                    || ! is_string($of) || ! isset($repeating[$of]['columns_from'])) {
                    $this->add("sections[{$i}].rows_from", 'invalid_rows_from', 'rows_from needs a table, the setting money.fund_columns, kinds of trust, local or combined, and of: a repeating table with columns_from');
                }
            }
        }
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
        $this->sectionKeyList = array_values(array_filter(array_map(fn ($s) => is_array($s) ? ($s['key'] ?? null) : null, $sections), 'is_string'));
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
        if (array_key_exists('print_parts', $section)) {
            $this->printParts($section, $base);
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
            // Phase 11 (L302.5): a giver column only in a giving repeating table.
            if ($type === 'giver' && ($layout !== 'repeating_table' || ($section['personal_data'] ?? null) !== 'giving')) {
                $this->add("{$path}.type", 'invalid_giver_column', "a giver column belongs to a repeating table marked personal_data: 'giving'");
            }
            if (array_key_exists('rollup', $column)) {
                $this->rollup($column['rollup'], "{$path}.rollup", $type, $layout === 'church_table', null);
            }
            if (array_key_exists('width', $column) && (! self::isNumber($column['width']) || $column['width'] <= 0)) {
                $this->add("{$path}.width", 'invalid_width', 'width must be a positive number');
            }
            if (array_key_exists('align', $column) && ! in_array($column['align'], self::ALIGNS, true)) {
                $this->add("{$path}.align", 'invalid_align', 'align must be left, center or right');
            }
        }

        // L315.5.13: a matrix row's roll-up names columns of its matrix, and only inside blocks,
        // whose block names the church it reads.
        if ($layout === 'matrix') {
            $matrixColumns = array_values(array_filter(array_map(fn ($c) => is_array($c) ? ($c['key'] ?? null) : null, (array) ($section['columns'] ?? [])), 'is_string'));
            foreach ((array) ($section['rows'] ?? []) as $j => $row) {
                if (! is_array($row) || ! array_key_exists('rollup', $row)) {
                    continue;
                }
                $parts = is_array($row['rollup']['parts'] ?? null) ? array_map('strval', array_keys($row['rollup']['parts'])) : [];
                if (! $inBlock || array_diff($parts, $matrixColumns) !== []) {
                    $this->add("{$base}.rows[{$j}].rollup", 'invalid_rollup', "a matrix row's rollup names columns of its matrix, in a matrix inside blocks");
                }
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

    /**
     * D105 (docs/form-definition-v2.md 8): `print_parts` on a repeating table names the parts it
     * prints in when its columns do not fit across the page (PrintParts). `repeat` lists the
     * table's own columns every part repeats; `parts` (two or more) each name their columns by key
     * or by `{fund_kind}`, and a `label_key` (a word under lang `cuc.print.parts`) or a `label`.
     * Every column prints in exactly one of `repeat` and the parts, and with `columns_from` every
     * fund kind is taken by exactly one part, so a fund the conference switches on always prints.
     * `title_key` or `title` names the table in the headings; `figure` (a positive whole number)
     * is the largest amount a money column holds on one line.
     */
    private function printParts(array $section, string $base): void
    {
        $path = "{$base}.print_parts";
        $spec = $section['print_parts'];
        $bad = fn (string $at, string $message) => $this->add($at, 'invalid_print_parts', $message);
        if (($section['layout'] ?? null) !== 'repeating_table' || ! is_array($spec) || array_is_list($spec)) {
            $bad($path, 'print_parts belongs on a repeating table and is an object with repeat and parts');

            return;
        }
        foreach (array_diff(array_keys($spec), ['title_key', 'title', 'figure', 'repeat', 'parts']) as $unknown) {
            $bad("{$path}.{$unknown}", "print_parts has no key '{$unknown}'");
        }
        if (array_key_exists('title_key', $spec) || array_key_exists('title', $spec)) {
            $this->printPartWords($spec, 'title', $path);
        }
        if (array_key_exists('figure', $spec) && ! (is_int($spec['figure']) && $spec['figure'] > 0)) {
            $bad("{$path}.figure", 'figure must be a positive whole number');
        }
        $columns = array_values(array_filter((array) ($section['columns'] ?? []), fn ($c) => is_array($c) && is_string($c['key'] ?? null) && $c['key'] !== ''));
        $own = array_map(fn ($c) => $c['key'], array_values(array_filter($columns, fn ($c) => empty($c['generated']))));
        $repeat = $spec['repeat'] ?? null;
        if (! is_array($repeat) || $repeat === [] || ! array_is_list($repeat)) {
            $bad("{$path}.repeat", "repeat must be a list of the table's own column keys");
            $repeat = [];
        }
        foreach ($repeat as $j => $key) {
            if (! is_string($key) || ! in_array($key, $own, true)) {
                $bad("{$path}.repeat[{$j}]", 'repeat names a column of the table that the definition itself holds');
            }
        }
        $parts = $spec['parts'] ?? null;
        if (! is_array($parts) || ! array_is_list($parts) || count($parts) < 2) {
            $bad("{$path}.parts", 'parts must be a list of two or more parts');

            return;
        }
        $printedBy = array_fill_keys(array_map(fn ($c) => $c['key'], $columns), 0);
        foreach ($repeat as $key) {
            if (is_string($key) && isset($printedBy[$key])) {
                $printedBy[$key]++;
            }
        }
        $kinds = [];
        foreach ($parts as $p => $part) {
            $at = "{$path}.parts[{$p}]";
            if (! is_array($part) || array_is_list($part)) {
                $bad($at, 'a part is an object with columns and label_key or label');

                continue;
            }
            foreach (array_diff(array_keys($part), ['label_key', 'label', 'columns']) as $unknown) {
                $bad("{$at}.{$unknown}", "a part has no key '{$unknown}'");
            }
            $this->printPartWords($part, 'label', $at, true);
            $selectors = $part['columns'] ?? null;
            if (! is_array($selectors) || $selectors === [] || ! array_is_list($selectors)) {
                $bad("{$at}.columns", 'columns must be a list of column keys and {fund_kind} selectors');

                continue;
            }
            $valid = [];
            foreach ($selectors as $s => $selector) {
                if (is_string($selector)) {
                    if (! in_array($selector, $own, true)) {
                        $bad("{$at}.columns[{$s}]", "'{$selector}' is not a column the definition itself holds (a fund column is chosen by its fund_kind)");
                    } else {
                        $valid[] = $selector;
                    }

                    continue;
                }
                $chosen = is_array($selector) && array_keys($selector) === ['fund_kind'] ? $selector['fund_kind'] : null;
                $chosen = is_string($chosen) ? [$chosen] : $chosen;
                if (! is_array($chosen) || $chosen === [] || ! array_is_list($chosen) || array_diff($chosen, FundExpansion::KINDS) !== []) {
                    $bad("{$at}.columns[{$s}]", 'a fund_kind selector names trust, local or combined (one, or a list)');

                    continue;
                }
                if (! array_key_exists('columns_from', $section)) {
                    $bad("{$at}.columns[{$s}]", 'a fund_kind selector chooses the fund columns of a table with columns_from');
                }
                foreach ($chosen as $kind) {
                    if (isset($kinds[$kind])) {
                        $bad("{$at}.columns[{$s}]", "the fund kind '{$kind}' is in more than one part");
                    }
                    $kinds[$kind] = true;
                }
                $valid[] = ['fund_kind' => $chosen];
            }
            foreach ($columns as $column) {
                if (PrintParts::selects($valid, $column)) {
                    $printedBy[$column['key']]++;
                }
            }
        }
        foreach ($columns as $column) {
            $times = $printedBy[$column['key']];
            // A generated fund column left out is reported once, by its kind, below.
            if ($times > 1 || ($times === 0 && empty($column['generated']))) {
                $bad($path, $times === 0 ? "the column '{$column['key']}' is in no part and not in repeat"
                    : "the column '{$column['key']}' is in more than one of repeat and the parts");
            }
        }
        if (array_key_exists('columns_from', $section)) {
            foreach (array_diff(FundExpansion::KINDS, array_keys($kinds)) as $kind) {
                $bad("{$path}.parts", "the fund kind '{$kind}' must be in one part, so every fund the conference switches on prints");
            }
        }
    }

    /** A part's (or the table's) words: `<name>_key` naming a word under lang cuc.print.parts, or `<name>` a label; one of the two. */
    private function printPartWords(array $spec, string $name, string $path, bool $required = false): void
    {
        $hasKey = array_key_exists("{$name}_key", $spec);
        $hasLabel = array_key_exists($name, $spec);
        if ($hasKey && $hasLabel) {
            $this->add($path, 'invalid_print_parts', "give {$name}_key or {$name}, not both");

            return;
        }
        if ($hasKey) {
            $key = $spec["{$name}_key"];
            if (! is_string($key) || ! preg_match('/^[a-z0-9_]+$/', $key) || in_array($key, ['heading', 'heading_untitled'], true)
                || ! Lang::has(PrintParts::LANG.$key, 'en', false)) {
                $this->add("{$path}.{$name}_key", 'invalid_print_parts', "{$name}_key must name a word under cuc.print.parts in the lang files");
            }
        } elseif ($hasLabel) {
            if (! self::isLabel($spec[$name])) {
                $this->add("{$path}.{$name}", 'invalid_print_parts', "{$name} must be a text or an {en, lg?} label");
            }
        } elseif ($required) {
            $this->add($path, 'invalid_print_parts', 'a part needs a label_key or a label');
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
            // Phase 11 (B4): a matrix row's cells may be filled from the roll-ups, per column.
            if (array_key_exists('rollup', $element)) {
                $this->rollup($element['rollup'], "{$path}.rollup", 'currency', true, true);
            }

            return;
        }
        $this->typed($element, $path);
        if ($type === 'giver') {
            $this->add("{$path}.type", 'invalid_giver_column', "a giver column belongs to a repeating table marked personal_data: 'giving'");
        }
        if (array_key_exists('rollup', $element)) {
            $this->rollup($element['rollup'], "{$path}.rollup", (string) ($type ?? 'integer'), true, null);
        }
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

    /**
     * Phase 11 (section 6.5, B4): `{fund | kind | group | except, measure, part}` on a currency or integer
     * field or church-table column; on a matrix row `parts: {column: part}` instead of `part`.
     */
    private function rollup(mixed $rollup, string $path, string $type, bool $allowed, ?bool $matrixRow): void
    {
        $ok = $allowed && is_array($rollup) && ! array_is_list($rollup) && in_array($type, ['currency', 'integer'], true);
        if ($ok) {
            $selectors = array_values(array_intersect(TreasuryRollups::SELECTORS, array_keys($rollup)));
            $ok = count($selectors) <= 1
                && (! isset($rollup['fund']) || (is_string($rollup['fund']) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $rollup['fund']) === 1))
                && (! isset($rollup['kind']) || in_array($rollup['kind'], self::ROLLUP_KINDS, true))
                && (! isset($rollup['group']) || (is_string($rollup['group']) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $rollup['group']) === 1))
                // D99 (L342.5): every fund except some, only as a total.
                && (! array_key_exists('except', $rollup) || (TreasuryRollups::validExcept($rollup['except']) && ($rollup['measure'] ?? 'total') === 'total'))
                && in_array($rollup['measure'] ?? 'total', self::ROLLUP_MEASURES, true)
                && array_diff(array_keys($rollup), [...TreasuryRollups::SELECTORS, 'measure', 'part', 'parts', '_notes']) === [];
            if ($ok && $matrixRow) {
                $parts = $rollup['parts'] ?? null;
                $ok = ! isset($rollup['part']) && is_array($parts) && $parts !== [] && ! array_is_list($parts)
                    && array_diff(array_values($parts), self::ROLLUP_PARTS) === [];
            } elseif ($ok) {
                $ok = ! isset($rollup['parts']) && in_array($rollup['part'] ?? 'period', self::ROLLUP_PARTS, true);
            }
        }
        if (! $ok) {
            $this->add($path, 'invalid_rollup', 'rollup is {fund|kind|group|except (total only), measure: total|remitted|local, part: period|month_1|month_2|month_3|ytd|calendar_ytd} on a currency or integer field or church-table column');
        }
    }

    /** L315.5.13: `of` a section key of the form, the numbers integers within their settings' bounds, nothing else. */
    private function serverParams(mixed $params): bool
    {
        if (! is_array($params) || ($params !== [] && array_is_list($params))) {
            return false;
        }
        foreach ($params as $key => $value) {
            if ($key === 'of') {
                if (! is_string($value) || ! in_array($value, $this->sectionKeyList, true)) {
                    return false;
                }

                continue;
            }
            $range = self::SERVER_PARAMS[$key] ?? null;
            if ($range === null || ! is_int($value) || $value < $range[0] || $value > $range[1]) {
                return false;
            }
        }

        return true;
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
        // Phase 11 (L306.5): a server check names what the server runs instead of an expression.
        if (array_key_exists('server', $check)) {
            if (array_key_exists('expr', $check) || ! in_array($check['server'], self::SERVER_CHECKS, true)
                || ($check['severity'] ?? null) !== 'warning' || (array_key_exists('params', $check) && ! $this->serverParams($check['params']))) {
                $this->add("{$path}.server", 'invalid_server_check', 'a server check is a warning naming one of '.implode(', ', self::SERVER_CHECKS).', without expr');
            }
            if (empty($check['id'])) {
                $this->add("{$path}.id", 'missing_check_id', "check missing 'id'");
            }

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
