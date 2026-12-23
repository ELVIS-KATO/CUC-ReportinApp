<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Form;
use App\Models\Period;
use App\Models\ReportingPolicy;
use App\Models\User;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reporting policy values (D33–D35, docs/p1/DESIGN.md 5.1): the form's own row, else the cycle's
 * row, else the code default; each the latest row effective on or before the period's start, so a
 * change never alters a period already open. Memoised per request (registered as a scoped
 * singleton).
 */
final class ReportingRules
{
    public const SEND_GATES = ['any_time', 'after_period_end', 'after_monthlies', 'after_period_end_and_monthlies'];

    public const KEYS = ['send_gate', 'send_gate_monthly_forms', 'due_rule', 'reminders', 'edit_window_hours'];

    public const CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'];

    /** Code defaults. Weekly and annual (N8, recommended, unconfirmed): due 5 days after; weekly any time, annual after the end. */
    public const DEFAULTS = [
        'send_gate' => ['weekly' => 'any_time', 'monthly' => 'any_time', 'quarterly' => 'after_period_end', 'biannual' => 'after_period_end', 'annual' => 'after_period_end'],
        // A conference's monthly forms are data (a stored policy row; CUC's from migration 300002).
        'send_gate_monthly_forms' => [],
        'due_rule' => ['type' => 'days_after_end', 'days' => 5],
        'reminders' => ['start_days_before' => 7, 'every_days' => 1, 'continue_days_after' => 5, 'weekdays' => null],
        'reminders.weekly' => ['start_days_before' => 2, 'every_days' => 1, 'continue_days_after' => 5, 'weekdays' => ['fri', 'sat']],
        'edit_window_hours' => 48,
    ];

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * Every stored row of one key for one conference, newest first (effective_from, then id): read
     * once per request, so resolving a list of forms and periods costs one query per key.
     *
     * @var array<string, Collection<int, ReportingPolicy>>
     */
    private array $rows = [];

    public static function instance(): self
    {
        return app(self::class);
    }

    public static function value(Form $form, Period $period, string $key): mixed
    {
        return self::instance()->resolve($form, $period, $key);
    }

    public function resolve(Form $form, Period $period, string $key): mixed
    {
        return $this->lookup($form, $period, $key)[0];
    }

    /** True when a stored row (form or cycle) decides the key, false when it is the code default. */
    public function hasStored(Form $form, Period $period, string $key): bool
    {
        return $this->lookup($form, $period, $key)[1];
    }

    /**
     * The value of a cycle-level rule (no form override) effective on $date, for one conference.
     * Used where no form is involved: generating periods, the legacy settings screen.
     */
    public static function cycleValue(int $conferenceId, string $cycle, string $date, string $key): mixed
    {
        $row = ReportingPolicy::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->where('scope', 'cycle')->where('cycle', $cycle)->where('key', $key)->where('effective_from', '<=', $date)
            ->orderByDesc('effective_from')->orderByDesc('id')->first();

        return $row !== null ? $row->value : self::default($key, $cycle);
    }

    /**
     * Memoised per request: [value, stored?]. One lookup serves both resolve() and hasStored(), and
     * every lookup of a key reads the same preloaded rows, so a list of forms and periods costs one
     * query per key in all (no N+1).
     *
     * @return array{0: mixed, 1: bool}
     */
    private function lookup(Form $form, Period $period, string $key): array
    {
        $memoKey = "{$form->id}:{$period->id}:{$key}";
        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey];
        }
        $start = self::startOf($period);
        $rows = $this->rowsFor($key)->filter(fn (ReportingPolicy $r) => $r->effective_from->toDateString() <= $start);
        $row = $rows->first(fn (ReportingPolicy $r) => $r->scope === 'form' && (int) $r->form_id === (int) $form->id)
            ?? $rows->first(fn (ReportingPolicy $r) => $r->scope === 'cycle' && $r->cycle === $period->cycle);

        return $this->memo[$memoKey] = $row !== null ? [$row->value, true] : [self::default($key, $period->cycle), false];
    }

    /** The date a period's rules are read at; an unsaved period without a start uses its end. */
    private static function startOf(Period $period): string
    {
        return ($period->starts_on ?? $period->ends_on ?? ConferenceClock::now())->toDateString();
    }

    public static function default(string $key, ?string $cycle): mixed
    {
        if ($key === 'send_gate') {
            return self::DEFAULTS['send_gate'][$cycle] ?? 'any_time';
        }
        if ($key === 'reminders' && $cycle === 'weekly') {
            return self::DEFAULTS['reminders.weekly'];
        }

        return self::DEFAULTS[$key];
    }

    /** The first day of the first period of $cycle that starts after today: when a change takes effect. */
    public static function nextEffectiveFrom(string $cycle): string
    {
        $today = ConferenceClock::today();
        $next = Period::query()->where('cycle', $cycle)->where('starts_on', '>', $today)->orderBy('starts_on')->value('starts_on');

        return $next ? Carbon::parse($next)->toDateString() : ConferenceClock::now()->addDay()->toDateString();
    }

    /**
     * Store a policy value from the next period on (D33) and audit before/after. $from overrides the
     * date only for a form that has no reports yet (a new form's own rule applies at once). A cycle
     * due rule also moves the due_on of the periods it governs (they have not started, D33).
     */
    public static function put(User $actor, string $scope, ?string $cycle, ?Form $form, string $key, mixed $value, ?string $note = null, ?string $from = null): ReportingPolicy
    {
        self::assertValid($key, $value);
        $cycle = $scope === 'form' ? $form->cycle : $cycle;
        $from ??= self::nextEffectiveFrom($cycle);
        $before = ReportingPolicy::query()->where('scope', $scope)->where('cycle', $scope === 'cycle' ? $cycle : null)
            ->where('form_id', $form?->id)->where('key', $key)->where('effective_from', '<=', $from)
            ->orderByDesc('effective_from')->value('value');

        $row = ReportingPolicy::query()->updateOrCreate(
            ['scope' => $scope, 'cycle' => $scope === 'cycle' ? $cycle : null, 'form_id' => $form?->id, 'key' => $key, 'effective_from' => $from],
            ['value' => $value, 'created_by' => $actor->id, 'note' => $note],
        );
        AuditLogger::record('reporting_policy.update', $actor->conference_id, $actor->id, 'reporting_policy', $row->id, [
            'scope' => $scope, 'cycle' => $cycle, 'form' => $form?->key, 'key' => $key,
            'before' => $before, 'after' => $value, 'effective_from' => $from,
        ]);
        if ($scope === 'cycle' && $key === 'due_rule') {
            self::recomputeDueDates($cycle, $from);
        }
        // Drop only this request's memo: forgetting every scoped instance would also drop the
        // CurrentConference context, and a second put() in the same request would then lose it.
        app()->forgetInstance(self::class);

        return $row;
    }

    /** DESIGN 5.1: future periods' due_on follows the cycle due rule in force at their start. */
    private static function recomputeDueDates(string $cycle, string $from): void
    {
        $conferenceId = app(CurrentConference::class)->id();
        if ($conferenceId === null) {
            return;
        }
        foreach (Period::query()->where('cycle', $cycle)->where('starts_on', '>=', $from)->get() as $period) {
            $days = (int) (self::cycleValue($conferenceId, $cycle, $period->starts_on->toDateString(), 'due_rule')['days'] ?? 5);
            $period->update(['due_on' => $period->ends_on->copy()->addDays($days)->toDateString()]);
        }
    }

    /** Cycles the old single settings (due offset, reminder days) applied to. */
    public const LEGACY_CYCLES = ['monthly', 'quarterly', 'biannual'];

    /**
     * The old settings screen's fields (GET/PUT /admin/settings, GET /my/forms meta) read from one
     * cycle's rules (monthly by default) on $date: the due offset, and the reminder window as one-element lists
     * (an empty list = no reminders on that side of the due date).
     *
     * @return array{due_offset_days: int, reminder_days_before: list<int>, reminder_days_after: list<int>}
     */
    public static function legacySettings(int $conferenceId, string $date, string $cycle = 'monthly'): array
    {
        $due = self::cycleValue($conferenceId, $cycle, $date, 'due_rule');
        $reminders = self::cycleValue($conferenceId, $cycle, $date, 'reminders');
        $on = self::remindersEnabled($reminders);
        $before = (int) ($reminders['start_days_before'] ?? 0);
        $after = (int) ($reminders['continue_days_after'] ?? 0);

        return [
            'due_offset_days' => (int) ($due['days'] ?? 5),
            'reminder_days_before' => $on && $before > 0 ? [$before] : [],
            'reminder_days_after' => $on && $after > 0 ? [$after] : [],
        ];
    }

    /**
     * A reminders rule from the old lists of days before and after the due date. The window runs
     * from the largest "before" to the largest "after"; an empty list means none on that side, and
     * both empty switch reminders off (the old meaning of an empty setting). Frequency and weekdays
     * are kept from $current.
     *
     * @param  list<int>  $before
     * @param  list<int>  $after
     */
    public static function remindersFromLegacy(array $before, array $after, array $current): array
    {
        return [
            'start_days_before' => $before === [] ? 0 : max(array_map('intval', $before)),
            'every_days' => max(1, (int) ($current['every_days'] ?? 1)),
            'continue_days_after' => $after === [] ? 0 : max(array_map('intval', $after)),
            'weekdays' => $current['weekdays'] ?? null,
            'enabled' => $before !== [] || $after !== [],
        ];
    }

    /** Reminders switched off by the rule (`enabled: false`), e.g. copied from an emptied legacy setting. */
    public static function remindersEnabled(array $rule): bool
    {
        return ($rule['enabled'] ?? true) !== false;
    }

    public static function assertValid(string $key, mixed $value): void
    {
        $ok = match ($key) {
            'send_gate' => is_string($value) && in_array($value, self::SEND_GATES, true),
            'send_gate_monthly_forms' => is_array($value) && array_filter($value, fn ($v) => ! is_string($v)) === [],
            'due_rule' => is_array($value) && ($value['type'] ?? null) === 'days_after_end' && is_int($value['days'] ?? null) && $value['days'] >= 0 && $value['days'] <= 120,
            'reminders' => is_array($value) && is_int($value['start_days_before'] ?? null) && is_int($value['every_days'] ?? null)
                && $value['every_days'] >= 1 && is_int($value['continue_days_after'] ?? null)
                && $value['start_days_before'] >= 0 && $value['continue_days_after'] >= 0
                && (! isset($value['weekdays']) || (is_array($value['weekdays']) && array_diff($value['weekdays'], ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']) === []))
                && (! array_key_exists('enabled', $value) || is_bool($value['enabled'])),
            'edit_window_hours' => is_int($value) && $value >= 0 && $value <= 24 * 30,
            default => false,
        };
        if (! $ok) {
            throw AppException::invalid('invalid_policy_value', 'value');
        }
    }

    /** The current conference's rows of $key (tenant scope applies), newest first. */
    private function rowsFor(string $key): Collection
    {
        $memoKey = (app(CurrentConference::class)->id() ?? 0).':'.$key;

        return $this->rows[$memoKey] ??= ReportingPolicy::query()->where('key', $key)
            ->orderByDesc('effective_from')->orderByDesc('id')->get();
    }

    /** Forget this request's memo after a policy row is written, so later reads see it. */
    public static function forget(): void
    {
        if (app()->resolved(self::class)) {
            app()->forgetInstance(self::class);
        }
    }
}
