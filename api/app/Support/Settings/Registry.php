<?php

namespace App\Support\Settings;

/**
 * Every conference setting, listed once (docs/p2/DESIGN.md L2, API_CONTRACT.md "Settings registry").
 * Only neutral defaults live here: no conference's own text. A conference's values are rows in
 * `settings` (written by data migration 2026_12_23_300002, DatabaseSeeder and the settings screen),
 * or, for the four values that already had a column, `conferences` columns.
 *
 * Entry shape: group, type, default, public (sent before sign-in), column (a conferences column, or
 * null for a settings row), next (the cycle whose next period a change waits for, or null), rules
 * (Laravel rules for the value), options (allowed values of an enum or list).
 */
final class Registry
{
    public const GROUPS = ['organisation', 'calendar', 'money', 'languages', 'dashboard', 'exports', 'session', 'backups'];

    public const LANGUAGES = ['en', 'lg'];

    public const CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'];

    public const WEEK_STARTS = ['sunday', 'monday'];

    /** Tokens PDF wording and the reference prefix may hold (L3). */
    public const TOKENS = ['{short_name}', '{name}'];

    /**
     * Figures the code computes (D81, L9) and what each needs: `number` and `money` a form and a
     * metric field, `report` a form only.
     */
    public const FIGURES = [
        'membership' => 'number',
        'baptisms' => 'number',
        'seventh_sabbath' => 'number',
        'tithe_received' => 'money',
        'tithe_remitted' => 'money',
        'statistics_report' => 'report',
        'church_grid' => 'report',
        'presidents_report' => 'report',
        'district_monthly_report' => 'report',
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'org.name' => self::entry('organisation', 'string', null, public: true, column: 'name', rules: ['required', 'string', 'min:1', 'max:200']),
            'org.short_name' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:32']),
            'org.app_name' => self::entry('organisation', 'string', 'Reporting', public: true, rules: ['required', 'string', 'max:60']),
            'org.logo' => self::entry('organisation', 'read_only', null, public: true, column: 'logo_path'),
            'org.reference_prefix' => self::entry('organisation', 'string', '', rules: ['present', 'nullable', 'string', 'max:32']),
            'org.letterhead.address' => self::entry('organisation', 'text', '', public: true, rules: ['present', 'nullable', 'string', 'max:200']),
            'org.letterhead.phone' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:40']),
            'org.letterhead.email' => self::entry('organisation', 'email', '', public: true, rules: ['present', 'nullable', 'email', 'max:120']),
            'org.letterhead.website' => self::entry('organisation', 'url', '', public: true, rules: ['present', 'nullable', 'url:http,https', 'max:120']),
            'pdf.office_use_label' => self::entry('organisation', 'string', '— for office use', rules: ['present', 'nullable', 'string', 'max:120']),
            'pdf.footer_text' => self::entry('organisation', 'string', 'Generated from the reporting system', rules: ['present', 'nullable', 'string', 'max:200']),

            'calendar.timezone' => self::entry('calendar', 'timezone', null, rules: ['required', 'string', 'timezone:all']),
            'calendar.week_start' => self::entry('calendar', 'enum', 'sunday', next: 'weekly', rules: ['required', 'string'], options: self::WEEK_STARTS),
            'calendar.fiscal_year_start_month' => self::entry('calendar', 'integer', 1, next: 'annual', rules: ['required', 'integer', 'min:1', 'max:12']),
            'calendar.cycles' => self::entry('calendar', 'list', self::CYCLES, rules: ['required', 'array', 'min:1'], options: self::CYCLES),

            'money.default_currency' => self::entry('money', 'enum', null, column: 'default_currency', rules: ['required', 'string', 'max:8']),
            'money.denominations' => self::entry('money', 'currencies', [], rules: ['present', 'array']),
            'money.fund_columns' => self::entry('money', 'fund_columns', [], rules: ['present', 'array', 'max:40']),

            'languages.enabled' => self::entry('languages', 'list', ['en'], public: true, rules: ['required', 'array', 'min:1'], options: self::LANGUAGES),
            'languages.default' => self::entry('languages', 'enum', null, public: true, column: 'default_language', rules: ['required', 'string'], options: self::LANGUAGES),

            'dashboard.figures' => self::entry('dashboard', 'figures', [], rules: ['present', 'array']),
            'exports.assembled_forms' => self::entry('exports', 'form_keys', [], rules: ['present', 'array', 'max:20']),

            'session.idle_timeout_minutes' => self::entry('session', 'integer', 120, rules: ['required', 'integer', 'min:5', 'max:1440']),

            'backups.file_prefix' => self::entry('backups', 'string', 'backup-', rules: ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{0,39}$/']),
            'backups.retention' => self::entry('backups', 'integer', 10, rules: ['required', 'integer', 'min:1', 'max:100']),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /** @return list<string> keys sent before sign-in */
    public static function publicKeys(): array
    {
        return array_keys(array_filter(self::all(), fn (array $e) => $e['public']));
    }

    /**
     * @param  list<string>  $rules
     * @param  list<string>|null  $options
     * @return array<string, mixed>
     */
    private static function entry(
        string $group,
        string $type,
        mixed $default,
        bool $public = false,
        ?string $column = null,
        ?string $next = null,
        array $rules = [],
        ?array $options = null,
    ): array {
        return compact('group', 'type', 'default', 'public', 'column', 'next', 'rules', 'options');
    }
}
