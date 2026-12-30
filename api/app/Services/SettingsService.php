<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Forms\MetricFields;
use App\Models\Currency;
use App\Models\Form;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Submission;
use App\Models\User;
use App\Services\System\AppVersions;
use App\Services\Translations\FormLabels;
use App\Services\Treasury\TreasuryRollups;
use App\Support\ConferenceClock;
use App\Support\FiscalCalendar;
use App\Support\Observability\SlowQueries;
use App\Support\Security\IpRanges;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates and saves settings through the registry (L2): all or nothing, every changed key audited
 * with its old and new value, next-period keys effective from the next period of their cycle (L7).
 */
final class SettingsService
{
    /**
     * The registry as the settings screen shows it, grouped.
     *
     * @return list<array{key: string, items: list<array<string, mixed>>}>
     */
    public static function groups(int $conferenceId, string $editor = Registry::EDITOR_ADMIN): array
    {
        $settings = Settings::instance();
        $groups = array_fill_keys(Registry::GROUPS, []);
        foreach (Registry::all() as $key => $entry) {
            // Phase 10 (L278): the IT admin's screen leaves out the system settings of the owner portal.
            if (! Registry::editableBy($key, $editor)) {
                continue;
            }
            $groups[$entry['group']][] = [
                'key' => $key,
                'type' => $entry['type'],
                'value' => self::shown($key, $settings->get($key, $conferenceId), $conferenceId),
                'default' => self::shown($key, Settings::defaultOf($key), $conferenceId),
                'public' => $entry['public'],
                'applies' => $entry['next'] ? 'next_period' : 'now',
                'pending' => $entry['next'] ? $settings->pending($key, $conferenceId) : null,
                'options' => self::options($key, $entry, $conferenceId),
            ];
        }

        // A group is listed only when it has a key this editor may change.
        $listed = array_values(array_filter(Registry::GROUPS, fn ($group) => $groups[$group] !== []));

        return array_map(fn ($group) => ['key' => $group, 'items' => $groups[$group]], $listed);
    }

    /**
     * @param  array<string, mixed>  $values  key => new value
     * @return list<string> keys that changed
     */
    public static function update(User $actor, array $values, string $editor = Registry::EDITOR_ADMIN): array
    {
        // Phase 10 (L278): the owner portal's settings are the deployment's, kept with the home conference.
        $conferenceId = $editor === Registry::EDITOR_PORTAL
            ? (int) Settings::instance()->homeConferenceId()
            : (int) $actor->conference_id;
        $clean = self::validate($conferenceId, $values, $editor);
        $settings = Settings::instance();

        $changed = [];
        DB::transaction(function () use ($clean, $conferenceId, $actor, $settings, &$changed) {
            foreach ($clean as $key => $value) {
                $entry = Registry::get($key);
                $old = $settings->get($key, $conferenceId);
                if ($entry['next'] !== null) {
                    $pending = $settings->pending($key, $conferenceId);
                    if ($pending === null ? $old == $value : $pending['value'] == $value) {
                        continue; // nothing changes: in force already, or the same change already saved
                    }
                    $from = self::scheduleNext($conferenceId, $key, $entry['next'], $value);
                    // Going back to the value in force cancels the saved change: from its date the
                    // value stays `new` instead of becoming `old` (never an entry with old == new).
                    $meta = $pending !== null && $old == $value
                        ? ['key' => $key, 'old' => $pending['value'], 'new' => $value, 'applies_from' => $pending['applies_from'], 'pending_cancelled' => true]
                        : ['key' => $key, 'old' => $old, 'new' => $value, 'applies_from' => $from]
                            + ($pending !== null ? ['pending_replaced' => $pending['value']] : []);
                    AuditLogger::record('settings.update', $conferenceId, $actor->id, 'conference', $conferenceId, $meta);
                    $changed[] = $key;

                    continue;
                }
                if ($old === $value || ($old == $value && is_array($value))) {
                    continue;
                }
                $settings->write($conferenceId, $key, $value);
                AuditLogger::record('settings.update', $conferenceId, $actor->id, 'conference', $conferenceId,
                    ['key' => $key, 'old' => $old, 'new' => $value]);
                $changed[] = $key;
                // L315.5.3 (D47, D55): a shorter retention is a new decision; a system owner confirms it again.
                // D101 (B26): so is the change from `keep` (nothing removed) to `anonymise`.
                if ($key === 'privacy.retention' && $settings->get('privacy.retention_confirmed', $conferenceId) === true) {
                    $years = fn (mixed $v) => (int) (((array) $v)['giving_rows']['years'] ?? 5);
                    $action = fn (mixed $v) => (string) (((array) $v)['giving_rows']['action'] ?? 'keep');
                    $nowRemoves = $action($old) === 'keep' && $action($value) !== 'keep';
                    if ($years($value) < $years($old) || $nowRemoves) {
                        $settings->write($conferenceId, 'privacy.retention_confirmed', false);
                        AuditLogger::record('privacy.retention.confirm', $conferenceId, $actor->id, 'conference', $conferenceId, [
                            'confirmed' => false, 'reason' => 'retention_lowered', 'years' => ['old' => $years($old), 'new' => $years($value)],
                        ] + ($nowRemoves ? ['action' => ['old' => $action($old), 'new' => $action($value)]] : []));
                    }
                }
                // Phase 11 (D47): each change of the giver notice is a new version; givers keep the one they were told.
                if ($key === 'privacy.giver_notice') {
                    $settings->write($conferenceId, 'privacy.giver_notice_version', (int) $settings->get('privacy.giver_notice_version', $conferenceId) + 1);
                }
            }
        });
        $settings->forget($conferenceId);
        self::forgetCaches($changed);

        return $changed;
    }

    /** Phase 10: the values read through a cache or once per process start over when they change. */
    private static function forgetCaches(array $changed): void
    {
        if (array_filter($changed, fn (string $k) => str_starts_with($k, 'app.')) !== []) {
            AppVersions::forget();
        }
        if (in_array('health.slow_query_ms', $changed, true)) {
            SlowQueries::forget();
        }
    }

    /**
     * Validates every value, then the rules that join two keys. Throws one ValidationException with
     * every problem (field `values.<key>`), so nothing is saved when anything is wrong.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed> normalised values
     */
    public static function validate(int $conferenceId, array $values, string $editor = Registry::EDITOR_ADMIN): array
    {
        $errors = [];
        $clean = [];
        foreach ($values as $key => $value) {
            $key = (string) $key;
            $entry = Registry::get($key);
            $field = "values.{$key}";
            if ($entry === null) {
                $errors[$field] = 'This setting does not exist.';

                continue;
            }
            if ($entry['type'] === 'read_only') {
                $errors[$field] = 'This setting cannot be changed here.';

                continue;
            }
            if (! Registry::editableBy($key, $editor)) {
                $errors[$field] = $editor === Registry::EDITOR_ADMIN
                    ? 'This setting is changed in the owner portal.'
                    : 'This setting is changed in the app\'s settings.';

                continue;
            }
            $validator = Validator::make(['value' => $value], ['value' => $entry['rules']]);
            if ($validator->fails()) {
                $errors[$field] = $validator->errors()->first('value');

                continue;
            }
            [$normalised, $error] = self::normalise($conferenceId, $key, $entry, $value);
            if ($error !== null) {
                $errors[$field] = $error;

                continue;
            }
            $clean[$key] = $normalised;
        }

        if ($errors === []) {
            $settings = Settings::instance();
            $enabled = $clean['languages.enabled'] ?? $settings->get('languages.enabled', $conferenceId);
            $default = $clean['languages.default'] ?? $settings->get('languages.default', $conferenceId);
            if ((array_key_exists('languages.enabled', $clean) || array_key_exists('languages.default', $clean))
                && ! in_array($default, (array) $enabled, true)) {
                $errors[array_key_exists('languages.enabled', $clean) ? 'values.languages.enabled' : 'values.languages.default']
                    = 'The default language must be one of the enabled languages.';
            }
        }

        if ($errors === [] && array_key_exists('org.reference_prefix', $clean)) {
            // Review S6: the prefix as filled today (with a name changed in the same save) must fit.
            $settings = Settings::instance();
            $filled = strtr((string) $clean['org.reference_prefix'], [
                '{short_name}' => (string) ($clean['org.short_name'] ?? $settings->get('org.short_name', $conferenceId)),
                '{name}' => (string) ($clean['org.name'] ?? $settings->get('org.name', $conferenceId)),
            ]);
            $kept = (string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($filled));
            if (strlen($kept) > Settings::REFERENCE_PREFIX_MAX) {
                $errors['values.org.reference_prefix'] = 'The reference prefix would be '.strlen($kept).' characters ('.$kept.'); it can have at most '
                    .Settings::REFERENCE_PREFIX_MAX.'.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /** @return array{0: mixed, 1: ?string} [normalised value, error message] */
    private static function normalise(int $conferenceId, string $key, array $entry, mixed $value): array
    {
        if (in_array($entry['type'], ['string', 'text', 'email', 'url', 'timezone'], true)) {
            $text = trim((string) $value);
            // One-line values (names, wording, the backup header's app name) hold no control character;
            // `text` (the letterhead address) may have line breaks.
            $control = $entry['type'] === 'text' ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';

            return preg_match($control, $text) === 1 ? [null, $entry['type'] === 'text' ? 'Remove the control characters.' : 'Write this on one line, without control characters.'] : [$text, null];
        }
        if ($key === 'privacy.giver_notice') {
            // Phase 11 (D47): a short notice, read aloud to a new giver.
            [$text, $error] = self::localizedText($value);
            if ($error === null && ($text['en'] ?? '') === '') {
                return [null, 'Write the notice in English.'];
            }
            if ($error === null && array_filter($text, fn ($t) => mb_strlen($t) > 2000) !== []) {
                return [null, 'Each text can have at most 2,000 characters.'];
            }

            return [$text, $error];
        }
        if ($entry['type'] === 'integer') {
            return [(int) $value, null];
        }
        if ($entry['type'] === 'date') {
            // L215.2: Y-m-d (checked by the rules) or null to clear.
            return [$value === null || $value === '' ? null : (string) $value, null];
        }
        if ($key === 'money.default_currency') {
            $ok = Currency::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
                ->where('code', $value)->where('active', true)->exists();

            return $ok ? [(string) $value, null] : [null, 'Choose an active currency of the conference.'];
        }
        if ($entry['type'] === 'enum') {
            return in_array($value, $entry['options'] ?? [], true) ? [$value, null] : [null, 'Choose one of: '.implode(', ', $entry['options'] ?? []).'.'];
        }
        // `roles` (L238.2): a list of role keys from the entry's options, as a list is.
        if ($entry['type'] === 'list' || $entry['type'] === 'roles') {
            if (! array_is_list($value) || array_filter($value, fn ($v) => ! in_array($v, $entry['options'], true)) !== []) {
                return [null, 'Choose from: '.implode(', ', $entry['options']).'.'];
            }

            return [array_values(array_filter($entry['options'], fn ($o) => in_array($o, $value, true))), null];
        }

        return match ($entry['type']) {
            'ip_list' => self::ipList($value),
            'lines' => self::lines($value),
            'localized_text' => self::localizedText($value),
            'currencies' => self::denominations($conferenceId, $value),
            'fund_columns' => self::fundColumns($value),
            // Phase 11 (L303.6).
            'retention' => self::retention($value),
            'figures' => self::figures($conferenceId, $value),
            default => [null, 'This setting cannot be changed here.'],
        };
    }

    /**
     * Phase 10 (L267.4): IPv4 or IPv6 addresses or CIDR ranges, each once, in the order given.
     *
     * @return array{0: mixed, 1: ?string}
     */
    private static function ipList(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [null, 'Give the addresses as a list.'];
        }
        $out = [];
        foreach ($value as $item) {
            $item = is_string($item) ? trim($item) : '';
            if (! IpRanges::valid($item)) {
                return [null, ($item === '' ? 'An empty line' : $item).' is not an IP address or a range (such as 41.210.0.0/16).'];
            }
            $out[IpRanges::normalise($item)] = true;
        }

        return [array_keys($out), null];
    }

    /**
     * Phase 10 (L271.3): one line of text per item, each 3–300 characters, without control characters.
     *
     * @return array{0: mixed, 1: ?string}
     */
    private static function lines(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [null, 'Give the lines as a list.'];
        }
        $out = [];
        foreach ($value as $i => $line) {
            $line = is_string($line) ? trim($line) : '';
            $n = $i + 1;
            if (mb_strlen($line) < 3 || mb_strlen($line) > 300) {
                return [null, "Line {$n} must have 3 to 300 characters."];
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $line) === 1) {
                return [null, "Write line {$n} on one line, without control characters."];
            }
            $out[] = $line;
        }

        return [$out, null];
    }

    /**
     * L254.1: `{en, lg?}`, each up to 20,000 characters, line breaks allowed; empty texts dropped.
     *
     * @return array{0: mixed, 1: ?string}
     */
    private static function localizedText(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return [null, 'Give the text per language (en, lg).'];
        }
        $out = [];
        foreach ($value as $locale => $text) {
            if (! in_array($locale, Registry::LANGUAGES, true)) {
                return [null, "{$locale} is not a language of the app."];
            }
            if ($text !== null && ! is_string($text)) {
                return [null, 'Each text must be written words.'];
            }
            $text = trim((string) $text);
            if (mb_strlen($text) > 20000) {
                return [null, 'Each text can have at most 20,000 characters.'];
            }
            if (preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1) {
                return [null, 'Remove the control characters.'];
            }
            if ($text !== '') {
                $out[$locale] = $text;
            }
        }

        return [array_intersect_key($out, array_flip(Registry::LANGUAGES)), null];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function denominations(int $conferenceId, mixed $value): array
    {
        if ($value !== [] && array_is_list($value)) {
            return [null, 'Give the denominations per currency code.'];
        }
        $codes = Currency::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->pluck('code')->all();
        $out = [];
        foreach ($value as $code => $list) {
            if (! in_array($code, $codes, true)) {
                return [null, "{$code} is not a currency of the conference."];
            }
            if (! is_array($list) || ! array_is_list($list) || count($list) > 30
                || array_filter($list, fn ($v) => ! is_int($v) && ! is_float($v) || $v <= 0) !== []) {
                return [null, "The {$code} denominations must be up to 30 positive numbers."];
            }
            $numbers = array_map(fn ($v) => floor($v) == $v ? (int) $v : (float) $v, $list);
            if (count(array_unique($numbers, SORT_REGULAR)) !== count($numbers)) {
                return [null, "The {$code} denominations repeat a value."];
            }
            rsort($numbers);
            $out[$code] = $numbers;
        }

        return [$out, null];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function fundColumns(mixed $value): array
    {
        if (! array_is_list($value)) {
            return [null, 'Give the fund columns as a list.'];
        }
        $validator = Validator::make(['columns' => $value], [
            'columns.*' => ['array'],
            'columns.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,31}$/', 'distinct'],
            'columns.*.label' => ['required', 'array'],
            'columns.*.label.en' => ['required', 'string', 'max:120'],
            'columns.*.label.lg' => ['nullable', 'string', 'max:120'],
            // Phase 11 (L304.1, D92): `combined` funds belong to a group whose sum is split by money.combined_local_pct.
            'columns.*.kind' => ['required', 'in:trust,local,combined'],
            'columns.*.group' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9_]{0,31}$/'],
            'columns.*.order' => ['required', 'integer', 'min:0', 'max:999'],
            // L319.8: a fund without `active` is active, as everywhere else (L315.6).
            'columns.*.active' => ['sometimes', 'boolean'],
        ]);
        if ($validator->fails()) {
            return [null, $validator->errors()->first()];
        }
        foreach ($value as $c) {
            $group = $c['group'] ?? null;
            if ($c['kind'] === 'combined' && ($group === null || $group === '')) {
                return [null, "{$c['key']}: a combined fund needs its group."];
            }
            if ($c['kind'] !== 'combined' && $group !== null && $group !== '') {
                return [null, "{$c['key']}: only a combined fund has a group."];
            }
            if (preg_match('/^local_\d+$/', $c['key']) === 1) {
                return [null, "{$c['key']}: local_1, local_2 … are the churches' own columns."];
            }
        }
        $out = array_map(fn ($c) => array_filter([
            'key' => $c['key'],
            'label' => array_filter(['en' => $c['label']['en'], 'lg' => $c['label']['lg'] ?? null], fn ($v) => $v !== null && $v !== ''),
            'kind' => $c['kind'],
            'group' => $c['kind'] === 'combined' ? $c['group'] : null,
            'order' => (int) $c['order'],
            'active' => (bool) ($c['active'] ?? true),
        ], fn ($v) => $v !== null), $value);
        usort($out, fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return [$out, null];
    }

    /**
     * Phase 11 (L303.6, D47): `{giving_rows: {years, action}}`, one entry per known record type;
     * `action` is `keep` or `anonymise` (D101).
     *
     * @return array{0: mixed, 1: ?string}
     */
    private static function retention(mixed $value): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return [null, 'Give the retention per record type.'];
        }
        $out = [];
        foreach ($value as $type => $rule) {
            if (! in_array($type, Registry::RETENTION_TYPES, true)) {
                return [null, "{$type} is not a record type that is kept."];
            }
            $years = is_array($rule) ? ($rule['years'] ?? null) : null;
            if (! is_int($years) || $years < 1 || $years > 50) {
                return [null, "{$type}: keep for 1 to 50 years."];
            }
            // D101 (L342.6): `keep` removes nothing; `anonymise` removes the names after the years.
            $action = $rule['action'] ?? null;
            if (! in_array($action, Registry::RETENTION_ACTIONS, true)) {
                return [null, "{$type}: the action is keep or anonymise."];
            }
            $out[$type] = ['years' => $years, 'action' => $action];
        }

        return [$out, null];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function figures(int $conferenceId, mixed $value): array
    {
        if ($value !== [] && array_is_list($value)) {
            return [null, 'Give the figure sources by figure name.'];
        }
        $out = [];
        foreach ($value as $figure => $source) {
            $kind = Registry::FIGURES[$figure] ?? null;
            if ($kind === null) {
                return [null, "{$figure} is not a dashboard figure."];
            }
            // Phase 11 (D81, L307.3): a money figure may come from the treasurers' final weekly totals.
            if (is_array($source) && ($source['source'] ?? null) === 'treasury') {
                if ($kind !== 'money') {
                    return [null, "{$figure}: only a money figure can come from the weekly reports."];
                }
                // L313.8: targets stay with the officers.
                if ($figure === 'tithe_target') {
                    return [null, "{$figure}: a target is not read from the weekly reports."];
                }
                $error = TreasuryRollups::sourceError($conferenceId, $source);
                if ($error !== null) {
                    return [null, "{$figure}: {$error}"];
                }
                $out[$figure] = TreasuryRollups::normaliseSource($source);

                continue;
            }
            if (! is_array($source) || ! is_string($source['form_key'] ?? null)) {
                return [null, "{$figure}: choose a form."];
            }
            $definition = self::publishedDefinition($conferenceId, $source['form_key']);
            if ($definition === null) {
                return [null, "{$figure}: the form {$source['form_key']} does not exist or has no published version."];
            }
            if ($kind === 'report') {
                if ($figure === 'church_grid' && ! MetricFields::hasChurchTable($definition)) {
                    return [null, "{$figure}: the form {$source['form_key']} has no church table."];
                }
                $out[$figure] = ['form_key' => $source['form_key']];

                continue;
            }
            $field = $source['field_key'] ?? null;
            $meta = is_string($field) ? (MetricFields::of($definition)[$field] ?? null) : null;
            if ($meta === null) {
                return [null, "{$figure}: the form {$source['form_key']} has no field ".(is_string($field) ? $field : '').'.'];
            }
            // G9, D2: a figure never reads members' giving.
            if (in_array(strstr($field, '.', true), GivingAccess::givingSections($definition), true)) {
                return [null, "{$figure}: {$field} is in a members' giving section."];
            }
            $type = $meta['type'];
            if ($kind === 'money' && $type !== 'currency') {
                return [null, "{$figure}: a money figure needs a money field ({$field} is {$type})."];
            }
            if ($kind === 'number' && ! MetricFields::isNumeric($type)) {
                return [null, "{$figure}: {$field} is not a number."];
            }
            if ($meta['read'] === null) {
                return [null, "{$figure}: the column {$field} has no totals row, so it would always read zero."];
            }
            $row = $source['row_key'] ?? null;
            if ($row !== null && $meta['read'] === MetricFields::SCALAR) {
                return [null, "{$figure}: {$field} is a single field; it has no rows."];
            }
            if ($row !== null && (! is_string($row) || ! preg_match('/^[A-Za-z0-9_\/.-]{1,128}$/', $row))) {
                return [null, "{$figure}: the row key is not valid."];
            }
            $out[$figure] = array_filter(['form_key' => $source['form_key'], 'field_key' => $field, 'row_key' => $row], fn ($v) => $v !== null);
        }

        return [$out, null];
    }

    private static function form(int $conferenceId, string $key): ?Form
    {
        return Form::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('key', $key)->first();
    }

    /** The definition of the form's governing published version (else its latest published one). */
    public static function publishedDefinition(int $conferenceId, string $formKey): ?array
    {
        $form = self::form($conferenceId, $formKey);
        $version = $form?->governingVersion();

        return $version && is_array($version->definition) ? $version->definition : null;
    }

    /**
     * Saves a next-period key (L7): the change applies from the first period of $cycle that starts
     * after today; already generated periods from that date are re-dated (refused when one has a
     * report or a waiver). Returns the date it applies from.
     */
    private static function scheduleNext(int $conferenceId, string $key, string $cycle, mixed $value): string
    {
        // Weekly: the first day of the next week under the rules in force today, which is the first
        // day the new rule dates (FiscalCalendar::week, S1). Annual: the next fiscal year's start.
        $from = $cycle === 'weekly'
            ? FiscalCalendar::nextWeekStart(ConferenceClock::today($conferenceId), $conferenceId)
            : ReportingRules::nextEffectiveFrom($cycle);
        $later = Period::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->where('cycle', $cycle)->where('starts_on', '>=', $from)->get();
        $inUse = $later->isNotEmpty() && (
            Submission::withoutGlobalScope('conference')->whereIn('period_id', $later->pluck('id'))->exists()
            || PeriodWaiver::withoutGlobalScope('conference')->whereIn('period_id', $later->pluck('id'))->exists()
        );
        if ($inUse) {
            throw new AppException(422, 'period_in_use', details: ['cycle' => $cycle, 'period' => $later->first()?->label]);
        }

        $settings = Settings::instance();
        $today = ConferenceClock::today($conferenceId);
        $history = array_values(array_filter($settings->history($key, $conferenceId), fn ($e) => $e['from'] === null || $e['from'] <= $today));
        if ($history === []) {
            $history[] = ['value' => $settings->valueOn($key, $today, $conferenceId), 'from' => null];
        }
        if (end($history)['value'] != $value) {
            $history[] = ['value' => $value, 'from' => $from];
        }
        $settings->write($conferenceId, $key, ['history' => $history]);

        foreach ($later as $period) {
            $period->delete();
        }
        PeriodService::generate($conferenceId, max((int) ($later->max('year') ?? 0), (int) ConferenceClock::now($conferenceId)->year + 1));

        return $from;
    }

    /** How the screen shows a value (the logo as its URL; a text per language as an object, `{}` when empty). */
    private static function shown(string $key, mixed $value, int $conferenceId): mixed
    {
        if ($key === 'org.logo') {
            return self::logoUrl($value);
        }
        if (Registry::get($key)['type'] === 'localized_text') {
            return (object) (is_array($value) ? $value : []);
        }

        return $value;
    }

    /** Absolute public URL of an uploaded logo, or null (none, or an SVG kept from before phase 2). */
    public static function logoUrl(?string $path): ?string
    {
        if (! $path || str_ends_with(strtolower($path), '.svg')) {
            return null;
        }

        return url(Storage::disk('public')->url($path));
    }

    /** @return list<mixed>|null */
    private static function options(string $key, array $entry, int $conferenceId): ?array
    {
        return match ($key) {
            'money.default_currency' => Currency::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
                ->where('active', true)->orderBy('code')->pluck('code')->all(),
            'dashboard.figures' => self::figureOptions($conferenceId),
            default => $entry['options'],
        };
    }

    /**
     * The sources PUT accepts (L55), as one shared list (L193): `fields` holds every eligible metric
     * field once (scalar fields and table columns with a totals row) with `fits`, the figure kinds
     * it may feed (`number`, `money`); `figures` lists each figure with its `kind`. A `number` or
     * `money` figure offers exactly the fields whose `fits` holds its kind; a `report` figure
     * carries its own `forms`.
     *
     * @return array{fields: list<array<string, mixed>>, figures: list<array<string, mixed>>}
     */
    private static function figureOptions(int $conferenceId): array
    {
        $sources = self::sourceForms($conferenceId);
        $kinds = array_values(array_unique(array_filter(Registry::FIGURES, fn (string $k) => $k !== 'report')));
        $fields = [];
        foreach ($sources as $s) {
            // G9, D2: a field of a members' giving section is never offered.
            $giving = GivingAccess::givingSections($s['definition']);
            foreach ($s['fields'] as $fieldKey => $meta) {
                if ($meta['read'] === null || in_array(strstr($fieldKey, '.', true), $giving, true)) {
                    continue;
                }
                $fits = array_values(array_filter($kinds, fn (string $kind) => MetricFields::fits($kind, $meta['type'])));
                if ($fits !== []) {
                    $fields[] = ['form_key' => $s['form']->key, 'form_name' => $s['name'], 'field_key' => $fieldKey,
                        'label' => $meta['label'], 'section_label' => $meta['section_label'], 'kind' => $meta['read'], 'fits' => $fits];
                }
            }
        }
        $figures = [];
        foreach (Registry::FIGURES as $figure => $kind) {
            if ($kind !== 'report') {
                $figures[] = ['figure' => $figure, 'kind' => $kind];

                continue;
            }
            $forms = array_filter($sources, fn (array $s) => $figure !== 'church_grid' || MetricFields::hasChurchTable($s['definition']));
            $figures[] = ['figure' => $figure, 'kind' => $kind, 'forms' => array_values(array_map(
                fn (array $s) => ['form_key' => $s['form']->key, 'form_name' => $s['name']], $forms))];
        }

        return ['fields' => $fields, 'figures' => $figures];
    }

    /**
     * The conference's forms with a published version, by name: the form, its shown name, its
     * governing (else latest) published definition with saved label translations applied, and its
     * metric fields. Read once per request.
     *
     * @return list<array{form: Form, name: string, definition: array, fields: array<string, array<string, mixed>>}>
     */
    private static function sourceForms(int $conferenceId): array
    {
        return Settings::instance()->remember($conferenceId, 'source_forms', function () use ($conferenceId) {
            $out = [];
            $forms = Form::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->get();
            foreach ($forms as $form) {
                $definition = $form->governingVersion()?->definition;
                if (! is_array($definition)) {
                    continue;
                }
                $definition = FormLabels::overlay($definition, $form->key, $conferenceId);
                $out[] = ['form' => $form, 'name' => (string) ($form->display_name ?: $form->name), 'definition' => $definition,
                    'fields' => MetricFields::of($definition)];
            }
            usort($out, fn (array $a, array $b) => [$a['name'], $a['form']->key] <=> [$b['name'], $b['form']->key]);

            return $out;
        });
    }
}
