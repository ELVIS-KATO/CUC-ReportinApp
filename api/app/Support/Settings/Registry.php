<?php

namespace App\Support\Settings;

use App\Services\Auth\SecondStep;

/**
 * Every conference setting, listed once (docs/p2/DESIGN.md L2, API_CONTRACT.md "Settings registry").
 * Only neutral defaults live here: no conference's own text. A conference's values are rows in
 * `settings` (written by data migration 2026_12_23_300002, DatabaseSeeder and the settings screen),
 * or, for the four values that already had a column, `conferences` columns.
 *
 * Entry shape: group, type, default, public (sent before sign-in), column (a conferences column, or
 * null for a settings row), next (the cycle whose next period a change waits for, or null), rules
 * (Laravel rules for the value), options (allowed values of an enum or list), editor (who changes it:
 * `admin`, the IT admin's settings screen; `portal`, the owner portal only (a system setting, kept
 * with the home conference, L278); `both`).
 */
final class Registry
{
    // L204: `exports` left with its only item, exports.assembled_forms (L197).
    // L239, L238.2 (phase 9): `security` holds the roles that must also use the second step.
    // L254.1: `privacy` holds the privacy notice, shown by GET /privacy.
    public const GROUPS = [
        // Phase 10 (L278): `app` (the store links, the IT admin's too) before `privacy`, which stays the
        // IT admin's last group (L254.1); then the system settings of the owner portal.
        // Phase 11 (L304, L305.5, L306.5): `treasury` holds the church treasury's numbers.
        // The combined branch (L339.1): `treasury`, then `app`, so `privacy` stays the IT admin's last.
        'organisation', 'calendar', 'money', 'languages', 'dashboard', 'session', 'security', 'backups', 'treasury', 'app', 'privacy',
        'portal', 'health', 'alerts',
    ];

    /** Who may change a setting (phase 10, L278). */
    public const EDITOR_ADMIN = 'admin';

    public const EDITOR_PORTAL = 'portal';

    public const EDITOR_BOTH = 'both';

    /** L271.3: the steps of a breach response, until the owners write their own. */
    public const BREACH_STEPS = [
        'Contain the breach',
        'Assess the risk to the people affected',
        'Notify the Personal Data Protection Office',
        'Tell the people affected, if the risk calls for it',
        'Review what happened and what will change',
    ];

    public const LANGUAGES = ['en', 'lg'];

    public const CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'];

    public const WEEK_STARTS = ['sunday', 'monday'];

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
        // Phase 6 (L168, L169): the extra statistics and the monthly tithe detail.
        'membership_opening' => 'number',
        'gain_profession' => 'number',
        'gain_letters' => 'number',
        'gain_adjustments' => 'number',
        'loss_letters' => 'number',
        'loss_deaths' => 'number',
        'loss_apostasy' => 'number',
        'loss_missing' => 'number',
        'loss_adjustments' => 'number',
        'tithe_received_m1' => 'money',
        'tithe_received_m2' => 'money',
        'tithe_received_m3' => 'money',
        'tithe_remitted_m1' => 'money',
        'tithe_remitted_m2' => 'money',
        'tithe_remitted_m3' => 'money',
        'tithe_target' => 'money',
    ];

    /** @var array<string, array<string, mixed>>|null the list, built once per process (it holds no conference data) */
    private static ?array $all = null;

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::$all ??= [
            'org.name' => self::entry('organisation', 'string', null, public: true, column: 'name', rules: ['required', 'string', 'min:1', 'max:200']),
            'org.short_name' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:32']),
            'org.app_name' => self::entry('organisation', 'string', 'Reporting', public: true, rules: ['required', 'string', 'max:60']),
            'org.logo' => self::entry('organisation', 'read_only', null, public: true, column: 'logo_path'),
            'org.reference_prefix' => self::entry('organisation', 'string', '', rules: ['present', 'nullable', 'string', 'max:32']),
            'org.letterhead.address' => self::entry('organisation', 'text', '', public: true, rules: ['present', 'nullable', 'string', 'max:200']),
            'org.letterhead.phone' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:40']),
            'org.letterhead.email' => self::entry('organisation', 'email', '', public: true, rules: ['present', 'nullable', 'email', 'max:120']),
            'org.letterhead.website' => self::entry('organisation', 'url', '', public: true, rules: ['present', 'nullable', 'url:http,https', 'max:120']),
            // L255: whom to ask for help, on the sign-in and help screens (GET /config `organisation.help`).
            'help.contact_name' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:120']),
            'help.contact_phone' => self::entry('organisation', 'string', '', public: true, rules: ['present', 'nullable', 'string', 'max:40']),
            'help.contact_email' => self::entry('organisation', 'email', '', public: true, rules: ['present', 'nullable', 'email', 'max:120']),
            'pdf.office_use_label' => self::entry('organisation', 'string', '— for office use', rules: ['present', 'nullable', 'string', 'max:120']),
            'pdf.footer_text' => self::entry('organisation', 'string', 'Generated from the reporting system', rules: ['present', 'nullable', 'string', 'max:200']),

            'calendar.timezone' => self::entry('calendar', 'timezone', null, rules: ['required', 'string', 'timezone:all']),
            'calendar.week_start' => self::entry('calendar', 'enum', 'sunday', next: 'weekly', rules: ['required', 'string'], options: self::WEEK_STARTS),
            'calendar.fiscal_year_start_month' => self::entry('calendar', 'integer', 1, next: 'annual', rules: ['required', 'integer', 'in:1,4,7,10'], options: [1, 4, 7, 10]),
            'calendar.cycles' => self::entry('calendar', 'list', self::CYCLES, rules: ['required', 'array', 'min:1'], options: self::CYCLES),
            // L215.2: the go-live date; a period that ends before it is not expected (App\Support\ReportingStart).
            'reporting.starts_on' => self::entry('calendar', 'date', null, rules: ['nullable', 'date_format:Y-m-d']),

            'money.default_currency' => self::entry('money', 'enum', null, column: 'default_currency', rules: ['required', 'string', 'max:8']),
            'money.denominations' => self::entry('money', 'currencies', [], rules: ['present', 'array']),
            'money.fund_columns' => self::entry('money', 'fund_columns', [], rules: ['present', 'array', 'max:40']),

            'languages.enabled' => self::entry('languages', 'list', ['en'], public: true, rules: ['required', 'array', 'min:1'], options: self::LANGUAGES),
            'languages.default' => self::entry('languages', 'enum', null, public: true, column: 'default_language', rules: ['required', 'string'], options: self::LANGUAGES),

            'dashboard.figures' => self::entry('dashboard', 'figures', [], rules: ['present', 'array']),
            // L197: `exports.assembled_forms` left the registry (every form compiles); stored values stay unread.

            // L239.2 (D46's defaults): web sessions end after these minutes idle, by class, and after
            // web_max_hours in any case; phones after native_days. `session.idle_timeout_minutes`
            // left the registry; its stored rows stay, unread.
            'session.web_idle_minutes_privileged' => self::entry('session', 'integer', 15, rules: ['required', 'integer', 'min:5', 'max:240']),
            'session.web_idle_minutes_other' => self::entry('session', 'integer', 30, rules: ['required', 'integer', 'min:5', 'max:240']),
            'session.web_max_hours' => self::entry('session', 'integer', 12, rules: ['required', 'integer', 'min:1', 'max:72']),
            'session.native_days' => self::entry('session', 'integer', 30, rules: ['required', 'integer', 'min:1', 'max:90']),

            // L238.2: roles that must use the second step as well; the required ones cannot be removed.
            'security.second_step_extra_roles' => self::entry('security', 'roles', [], rules: ['present', 'array'], options: SecondStep::EXTRA_ROLE_OPTIONS),

            'backups.file_prefix' => self::entry('backups', 'string', 'backup-', rules: ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{0,39}$/']),
            // L242.4: keep the newest keep_daily backups, plus the newest of each of the last keep_monthly
            // months. `backups.retention` left the registry; its stored rows stay, unread.
            'backups.keep_daily' => self::entry('backups', 'integer', 14, rules: ['required', 'integer', 'min:1', 'max:60']),
            'backups.keep_monthly' => self::entry('backups', 'integer', 12, rules: ['required', 'integer', 'min:0', 'max:36']),

            // L254.1: the owner's approved privacy notice, `{en, lg?}`, served by GET /privacy (not by /config).
            'privacy.policy' => self::entry('privacy', 'localized_text', [], rules: ['present', 'array']),

            // ---- Phase 11 (L303.6, L304, L305.5, L306.5) ----
            // D92: the share of a combined group that stays in the local church budget; read at publish.
            'money.combined_local_pct' => self::entry('money', 'integer', 50, rules: ['required', 'integer', 'min:0', 'max:100']),
            // P49 (D97): up to 5 church-named local funds on the cash book; read at publish.
            'treasury.local_columns_max' => self::entry('treasury', 'integer', 5, rules: ['required', 'integer', 'min:0', 'max:8']),
            'treasury.banking_days' => self::entry('treasury', 'integer', 3, rules: ['required', 'integer', 'min:0', 'max:14']),
            // B8: the weekly report's field holding the declaration's total, for the reconciliation (L309).
            'treasury.declaration_total' => self::entry('treasury', 'string', 'total_bankings', rules: ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,63}$/']),
            'treasury.usual_range.lookback' => self::entry('treasury', 'integer', 12, rules: ['required', 'integer', 'min:6', 'max:52']),
            'treasury.usual_range.min_weeks' => self::entry('treasury', 'integer', 6, rules: ['required', 'integer', 'min:3', 'max:52']),
            'treasury.usual_range.mad' => self::entry('treasury', 'integer', 4, rules: ['required', 'integer', 'min:1', 'max:10']),
            'treasury.usual_range.ratio' => self::entry('treasury', 'integer', 2, rules: ['required', 'integer', 'min:2', 'max:10']),
            // D47 (provisional, Q29): the notice read to a new giver; each saved change makes a new version.
            'privacy.giver_notice' => self::entry('privacy', 'localized_text', ['en' => self::GIVER_NOTICE], rules: ['present', 'array']),
            'privacy.giver_notice_version' => self::entry('privacy', 'read_only', 1),
            // D101 (L342.6): "we count 5 years" and "keep everything as it is": the monthly job removes nothing.
            'privacy.retention' => self::entry('privacy', 'retention', ['giving_rows' => ['years' => 5, 'action' => 'keep']], rules: ['present', 'array']),
            // D47: nothing is anonymised until a system owner confirms (POST /admin/privacy/retention-confirmed).
            'privacy.retention_confirmed' => self::entry('privacy', 'read_only', false),

            // ---- Phase 10 (L278, L279): the owner portal's system settings, and two of the IT admin's.
            'portal.ip_allowlist' => self::entry('portal', 'ip_list', [], rules: ['present', 'array', 'max:50'], editor: self::EDITOR_PORTAL),
            'portal.sentry_url' => self::entry('portal', 'url', '', rules: ['present', 'nullable', 'string', 'url:https', 'max:500'], editor: self::EDITOR_PORTAL),
            'portal.uptime_url' => self::entry('portal', 'url', '', rules: ['present', 'nullable', 'string', 'url:https', 'max:500'], editor: self::EDITOR_PORTAL),
            'health.slow_query_ms' => self::entry('health', 'integer', 500, rules: ['required', 'integer', 'min:100', 'max:60000'], editor: self::EDITOR_PORTAL),
            'alerts.error_spike_count' => self::entry('alerts', 'integer', 20, rules: ['required', 'integer', 'min:1', 'max:100000'], editor: self::EDITOR_PORTAL),
            'alerts.error_spike_pct' => self::entry('alerts', 'integer', 5, rules: ['required', 'integer', 'min:1', 'max:100'], editor: self::EDITOR_PORTAL),
            'alerts.disk_used_pct' => self::entry('alerts', 'integer', 90, rules: ['required', 'integer', 'min:50', 'max:99'], editor: self::EDITOR_PORTAL),
            'alerts.disk_quota_mb' => self::entry('alerts', 'integer', 0, rules: ['required', 'integer', 'min:0', 'max:10000000'], editor: self::EDITOR_PORTAL),
            // L271.2: the suspicious-activity rules' thresholds; 0 turns a rule off.
            'security.scan.account_failures' => self::entry('security', 'integer', 10, rules: ['required', 'integer', 'min:0', 'max:1000'], editor: self::EDITOR_PORTAL),
            'security.scan.ip_accounts' => self::entry('security', 'integer', 5, rules: ['required', 'integer', 'min:0', 'max:1000'], editor: self::EDITOR_PORTAL),
            'security.scan.second_step_locks' => self::entry('security', 'integer', 1, rules: ['required', 'integer', 'min:0', 'max:1000'], editor: self::EDITOR_PORTAL),
            'security.scan.privileged_new_devices' => self::entry('security', 'integer', 1, rules: ['required', 'integer', 'min:0', 'max:1000'], editor: self::EDITOR_PORTAL),
            'security.scan.giving_churches' => self::entry('security', 'integer', 30, rules: ['required', 'integer', 'min:0', 'max:100000'], editor: self::EDITOR_PORTAL),
            // L283.3: the hours within which one person's email or password change and second-step reset count as a pair.
            'security.scan.reset_pair_hours' => self::entry('security', 'integer', 24, rules: ['required', 'integer', 'min:0', 'max:168'], editor: self::EDITOR_PORTAL),
            // L274.4: the forced update; the store links the IT admin may set too.
            'app.min_version.android' => self::entry('app', 'string', '', rules: ['present', 'nullable', 'string', 'regex:/^(\d{1,5}(\.\d{1,5}){0,3})?$/'], editor: self::EDITOR_PORTAL),
            'app.min_version.ios' => self::entry('app', 'string', '', rules: ['present', 'nullable', 'string', 'regex:/^(\d{1,5}(\.\d{1,5}){0,3})?$/'], editor: self::EDITOR_PORTAL),
            'app.store_url.android' => self::entry('app', 'url', '', rules: ['present', 'nullable', 'string', 'url:https', 'max:500'], editor: self::EDITOR_BOTH),
            'app.store_url.ios' => self::entry('app', 'url', '', rules: ['present', 'nullable', 'string', 'url:https', 'max:500'], editor: self::EDITOR_BOTH),
            // L271.3: the steps every incident record follows.
            'privacy.breach_steps' => self::entry('privacy', 'lines', self::BREACH_STEPS, rules: ['required', 'array', 'min:1', 'max:12'], editor: self::EDITOR_PORTAL),
            // L279.5: phone sessions end after these days unused; L279.1: the app locks after these minutes away.
            'session.phone_idle_days' => self::entry('session', 'integer', 14, rules: ['required', 'integer', 'min:1', 'max:90']),
            'security.app_lock_minutes' => self::entry('security', 'integer', 5, rules: ['required', 'integer', 'min:1', 'max:60']),
        ];
    }

    /**
     * Phase 11 (D47, Q29): the neutral placeholder notice, until the owner's approved text is saved.
     * It names what is kept, why, who sees it and for how long. Final finish (D101, Q33): the system
     * owners read giving too, and the default retention keeps everything, so nothing is removed.
     */
    public const GIVER_NOTICE = 'Your name, your gender and what you give are recorded by the church treasurer to keep the church\'s accounts. '
        .'They are seen only by the church treasurer and assistant treasurer, the district pastor and associate pastors, '
        .'the conference officers, the church\'s auditors and the system\'s owners. '
        .'They are kept with the church\'s records; nothing is removed. (To be replaced by the conference\'s approved text.)';

    /** Phase 11 (L303.6): the record types `privacy.retention` holds, and what may happen to them. */
    public const RETENTION_TYPES = ['giving_rows'];

    /** D101 (L342.6): `keep` removes nothing, the default; `anonymise` removes the names after the years. */
    public const RETENTION_ACTIONS = ['keep', 'anonymise'];

    /** @return array<string, mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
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
        string $editor = self::EDITOR_ADMIN,
    ): array {
        return compact('group', 'type', 'default', 'public', 'column', 'next', 'rules', 'options', 'editor');
    }

    /** May $editor (`admin` or `portal`) change $key? */
    public static function editableBy(string $key, string $editor): bool
    {
        $entry = self::get($key);

        return $entry !== null && ($entry['editor'] === self::EDITOR_BOTH || $entry['editor'] === $editor);
    }

    /**
     * The keys the owner portal's Settings page shows (L278): the system settings; the store links
     * are on the App versions page.
     *
     * @return list<string>
     */
    public static function portalKeys(): array
    {
        return array_keys(array_filter(self::all(), fn (array $e) => $e['editor'] === self::EDITOR_PORTAL));
    }
}
