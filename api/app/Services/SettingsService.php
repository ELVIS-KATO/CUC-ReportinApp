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
use App\Support\ConferenceClock;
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
    public static function groups(int $conferenceId): array
    {
        $settings = Settings::instance();
        $groups = array_fill_keys(Registry::GROUPS, []);
        foreach (Registry::all() as $key => $entry) {
            $groups[$entry['group']][] = [
                'key' => $key,
                'type' => $entry['type'],
                'value' => self::shown($key, $settings->get($key, $conferenceId), $conferenceId),
                'default' => Settings::defaultOf($key),
                'public' => $entry['public'],
                'applies' => $entry['next'] ? 'next_period' : 'now',
                'pending' => $entry['next'] ? $settings->pending($key, $conferenceId) : null,
                'options' => self::options($key, $entry, $conferenceId),
            ];
        }

        return array_map(fn ($group) => ['key' => $group, 'items' => $groups[$group]], Registry::GROUPS);
    }

    /**
     * @param  array<string, mixed>  $values  key => new value
     * @return list<string> keys that changed
     */
    public static function update(User $actor, array $values): array
    {
        $conferenceId = (int) $actor->conference_id;
        $clean = self::validate($conferenceId, $values);
        $settings = Settings::instance();

        $changed = [];
        DB::transaction(function () use ($clean, $conferenceId, $actor, $settings, &$changed) {
            foreach ($clean as $key => $value) {
                $entry = Registry::get($key);
                $old = $settings->get($key, $conferenceId);
                if ($entry['next'] !== null) {
                    $pending = $settings->pending($key, $conferenceId);
                    if ($old == $value && $pending === null) {
                        continue;
                    }
                    $from = self::scheduleNext($conferenceId, $key, $entry['next'], $value);
                    AuditLogger::record('settings.update', $conferenceId, $actor->id, 'conference', $conferenceId,
                        ['key' => $key, 'old' => $old, 'new' => $value, 'applies_from' => $from]);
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
            }
        });
        $settings->forget($conferenceId);

        return $changed;
    }

    /**
     * Validates every value, then the rules that join two keys. Throws one ValidationException with
     * every problem (field `values.<key>`), so nothing is saved when anything is wrong.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed> normalised values
     */
    public static function validate(int $conferenceId, array $values): array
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

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /** @return array{0: mixed, 1: ?string} [normalised value, error message] */
    private static function normalise(int $conferenceId, string $key, array $entry, mixed $value): array
    {
        if (in_array($entry['type'], ['string', 'text', 'email', 'url', 'timezone'], true)) {
            return [trim((string) $value), null];
        }
        if ($entry['type'] === 'integer') {
            return [(int) $value, null];
        }
        if ($key === 'money.default_currency') {
            $ok = Currency::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
                ->where('code', $value)->where('active', true)->exists();

            return $ok ? [(string) $value, null] : [null, 'Choose an active currency of the conference.'];
        }
        if ($entry['type'] === 'enum') {
            return in_array($value, $entry['options'] ?? [], true) ? [$value, null] : [null, 'Choose one of: '.implode(', ', $entry['options'] ?? []).'.'];
        }
        if ($entry['type'] === 'list') {
            if (! array_is_list($value) || array_filter($value, fn ($v) => ! in_array($v, $entry['options'], true)) !== []) {
                return [null, 'Choose from: '.implode(', ', $entry['options']).'.'];
            }

            return [array_values(array_filter($entry['options'], fn ($o) => in_array($o, $value, true))), null];
        }

        return match ($entry['type']) {
            'currencies' => self::denominations($conferenceId, $value),
            'fund_columns' => self::fundColumns($value),
            'figures' => self::figures($conferenceId, $value),
            'form_keys' => self::assembledForms($conferenceId, $value),
            default => [null, 'This setting cannot be changed here.'],
        };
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
            'columns.*.kind' => ['required', 'in:trust,local'],
            'columns.*.order' => ['required', 'integer', 'min:0', 'max:999'],
            'columns.*.active' => ['required', 'boolean'],
        ]);
        if ($validator->fails()) {
            return [null, $validator->errors()->first()];
        }
        $out = array_map(fn ($c) => [
            'key' => $c['key'],
            'label' => array_filter(['en' => $c['label']['en'], 'lg' => $c['label']['lg'] ?? null], fn ($v) => $v !== null && $v !== ''),
            'kind' => $c['kind'],
            'order' => (int) $c['order'],
            'active' => (bool) $c['active'],
        ], $value);
        usort($out, fn ($a, $b) => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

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
            $type = is_string($field) ? (MetricFields::of($definition)[$field] ?? null) : null;
            if ($type === null) {
                return [null, "{$figure}: the form {$source['form_key']} has no field ".(is_string($field) ? $field : '').'.'];
            }
            if ($kind === 'money' && $type !== 'currency') {
                return [null, "{$figure}: a money figure needs a money field ({$field} is {$type})."];
            }
            if ($kind === 'number' && ! MetricFields::isNumeric($type)) {
                return [null, "{$figure}: {$field} is not a number."];
            }
            $row = $source['row_key'] ?? null;
            if ($row !== null && (! is_string($row) || ! preg_match('/^[A-Za-z0-9_\/.-]{1,128}$/', $row))) {
                return [null, "{$figure}: the row key is not valid."];
            }
            $out[$figure] = array_filter(['form_key' => $source['form_key'], 'field_key' => $field, 'row_key' => $row], fn ($v) => $v !== null);
        }

        return [$out, null];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function assembledForms(int $conferenceId, mixed $value): array
    {
        if (! array_is_list($value)) {
            return [null, 'Give a list of form keys.'];
        }
        foreach ($value as $key) {
            $form = is_string($key) ? self::form($conferenceId, $key) : null;
            if (! $form || self::publishedDefinition($conferenceId, $key) === null) {
                return [null, 'The form '.(is_string($key) ? $key : '').' does not exist or has no published version.'];
            }
            if ($form->subject_level !== 'zone') {
                return [null, "The form {$key} is not filled per zone, so it has no assembled export."];
            }
        }

        return [array_values(array_unique($value)), null];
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
        $from = ReportingRules::nextEffectiveFrom($cycle);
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

    /** How the screen shows a value (the logo as its URL). */
    private static function shown(string $key, mixed $value, int $conferenceId): mixed
    {
        if ($key === 'org.logo') {
            return self::logoUrl($value);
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
            'dashboard.figures' => array_map(fn ($figure, $kind) => ['figure' => $figure, 'kind' => $kind], array_keys(Registry::FIGURES), Registry::FIGURES),
            default => $entry['options'],
        };
    }
}
