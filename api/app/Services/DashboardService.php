<?php

namespace App\Services;

use App\Models\Department;
use App\Models\DepartmentUser;
use App\Models\District;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Collection;

/**
 * Role-shaped dashboard figures (build prompt section 11.2). Figures come only from the
 * metrics table — never the answers JSON — and compliance counts from the submissions table.
 *
 * The optional $period anchors every figure to a selected quarterly period; $zoneFilter
 * (conference view only) narrows the whole scope to one zone.
 */
final class DashboardService
{
    /** field_key + row_key the flattener writes for the figures dashboards quote. */
    private const MEMBERSHIP_FIELD = 'stats.6';

    private const BAPTISMS_FIELD = 'stats.4a';

    private const TITHE_RECEIVED_FIELD = 'tithe.total_received';

    private const TITHE_REMITTED_FIELD = 'tithe.total_remitted';

    private const STATS_FORM = 'secretary_stats_q';

    private const TITHE_FORM = 'church_tithe_q';

    /** @return array<string, mixed> */
    public static function build(User $user, ?Period $period = null, ?int $zoneFilter = null, ?string $scope = null): array
    {
        $view = self::roleView($user, $scope);
        $period ??= self::currentQuarterPeriod();
        $districtIds = self::districtScope($user, $view);
        $zoneIds = self::zoneScope($user, $view);
        if ($view === 'conference' && $zoneFilter !== null) {
            $districtIds = District::query()->whereIn('id', $districtIds)->where('zone_id', $zoneFilter)->pluck('id');
            $zoneIds = collect([$zoneFilter]);
        }
        if ($view === 'department' && $zoneFilter !== null) {
            $districtIds = District::query()->whereIn('id', $districtIds)->where('zone_id', $zoneFilter)->pluck('id');
            $zoneIds = collect([$zoneFilter]);
        }
        $forms = self::relevantForms($user, $view);
        $six = $period ? self::quartersThrough($period, 6) : collect();
        $prevQuarter = $period ? self::quarterBefore($period) : null;
        $wide = in_array($view, ['conference', 'zone', 'department'], true) && $period !== null;

        return array_filter([
            'role_view' => $view,
            'context' => self::context($view, $period, $zoneFilter),
            'period_summaries' => self::periodSummaries($forms, $districtIds, $zoneIds),
            'kpis' => self::kpis($districtIds, $period, $prevQuarter, $six),
            'membership_trend' => self::membershipTrend($districtIds),
            'trend' => $period ? self::trend($districtIds, $six) : null,
            'submission_status' => $period === null ? null : match ($view) {
                'conference', 'zone' => self::submissionStatus($districtIds, $period, $six),
                'department' => self::multiFormStatus($user, $forms, $period, $districtIds, $zoneIds, $six, true),
                'district' => self::multiFormStatus(
                    $user,
                    Form::query()->where('status', 'published')->where('subject_level', 'district')->get(),
                    $period, $districtIds, $zoneIds, $six, false),
                default => null,
            },
            'tithe_by_zone' => $wide ? self::titheByZone($districtIds, $period) : null,
            'membership_by_zone' => $wide ? self::membershipByZone($districtIds, $period) : null,
            'tithe_by_church' => $view === 'district' && $period ? self::titheByChurch($districtIds, $period) : null,
            'membership_by_church' => $view === 'district' && $period ? self::membershipByChurch($districtIds, $period) : null,
            'districts' => in_array($view, ['zone', 'conference'], true)
                ? self::districtBreakdown($forms, $districtIds)
                : null,
            // District scope only: pastors see their own district and its churches, nothing else.
        ], fn ($v) => $v !== null);
    }

    private static function roleView(User $user, ?string $scope = null): string
    {
        if ($user->hasPermissionTo('reports.view.all')) {
            return 'conference';
        }
        $leadsZone = $user->zoneLeaderships()->whereNull('ends_on')->exists();
        $pastorsDistrict = $user->hasPermissionTo('reports.view.district')
            && $user->postings()->activePastorate()->exists();
        // A zone leader is always a district pastor too: with both hats the user
        // chooses the view — defaulting to their district, the daily work.
        if ($leadsZone && $pastorsDistrict) {
            return $scope === 'zone' ? 'zone' : 'district';
        }
        if ($leadsZone) {
            return 'zone';
        }
        if ($user->hasPermissionTo('reports.view.district')) {
            return 'district';
        }
        if ($user->hasPermissionTo('reports.view.owned_forms')) {
            return 'department';
        }

        return 'delegated';
    }

    /** Districts this user's view covers — the scope every metric and count runs over. */
    private static function districtScope(User $user, string $view): Collection
    {
        return match ($view) {
            'conference', 'department' => District::query()->where('status', 'active')->pluck('id'),
            'zone' => District::query()
                ->whereIn('zone_id', $user->zoneLeaderships()->whereNull('ends_on')->pluck('zone_id'))
                ->where('status', 'active')->pluck('id'),
            'district' => $user->postings()->where('status', 'active')->pluck('district_id'),
            'delegated' => self::delegatedDistrictIds($user),
            default => collect(),
        };
    }

    private static function zoneScope(User $user, string $view): Collection
    {
        return match ($view) {
            'conference', 'department' => Zone::query()->pluck('id'),
            'zone' => $user->zoneLeaderships()->whereNull('ends_on')->pluck('zone_id'),
            default => collect(),
        };
    }

    private static function delegatedDistrictIds(User $user): Collection
    {
        $ids = collect();
        foreach (ReportScope::activeDelegations($user) as $delegation) {
            if ($delegation->scope_type === 'district') {
                $ids->push($delegation->scope_id);
            } elseif ($delegation->scope_type === 'zone') {
                $ids = $ids->merge(District::query()->where('zone_id', $delegation->scope_id)->pluck('id'));
            } elseif ($delegation->scope_type === 'conference') {
                $ids = $ids->merge(District::query()->pluck('id'));
            }
        }

        return $ids->unique()->values();
    }

    /** Departmental dashboards cover only the forms their departments own. */
    private static function relevantForms(User $user, string $view): Collection
    {
        $forms = Form::query()->where('status', 'published')->get();
        if ($view === 'department') {
            $departmentIds = DepartmentUser::query()->where('user_id', $user->id)->pluck('department_id');
            $forms = $forms->whereIn('department_id', $departmentIds);
        }
        if ($view === 'delegated') {
            $formIds = ReportScope::activeDelegations($user)->pluck('form_id')->filter();
            $hasBlanket = ReportScope::activeDelegations($user)->contains(fn ($d) => $d->form_id === null);
            if (! $hasBlanket) {
                $forms = $forms->whereIn('id', $formIds);
            }
        }

        return $forms->values();
    }

    /** Selector data for the header chips: the chosen period/zone plus the pickable options. */
    private static function context(string $view, ?Period $period, ?int $zoneFilter): array
    {
        $zone = null;
        if (in_array($view, ['conference', 'department'], true) && $zoneFilter !== null) {
            $zone = Zone::query()->find($zoneFilter);
        }

        return [
            'period' => $period ? ['id' => $period->id, 'label' => $period->label] : null,
            'zone' => $zone ? ['id' => $zone->id, 'code' => $zone->code, 'name' => $zone->name] : null,
            'periods' => Period::query()
                ->where('cycle', 'quarterly')
                ->where('starts_on', '<=', now()->toDateString())
                ->orderByDesc('year')->orderByDesc('number')
                ->limit(8)->get(['id', 'label'])
                ->map(fn (Period $p) => ['id' => $p->id, 'label' => $p->label])
                ->values()->all(),
            'zones' => in_array($view, ['conference', 'department'], true)
                ? Zone::query()->orderBy('sort')->get(['id', 'code', 'name'])
                    ->map(fn (Zone $z) => ['id' => $z->id, 'code' => $z->code, 'name' => $z->name])
                    ->values()->all()
                : [],
        ];
    }

    /** The $n quarterly periods ending at (and including) $period, oldest first. */
    private static function quartersThrough(Period $period, int $n): Collection
    {
        return Period::query()
            ->where('cycle', 'quarterly')
            ->where(fn ($q) => $q->where('year', '<', $period->year)
                ->orWhere(fn ($qq) => $qq->where('year', $period->year)->where('number', '<=', $period->number)))
            ->orderByDesc('year')->orderByDesc('number')
            ->limit($n)
            ->get()
            ->reverse()
            ->values();
    }

    /** The quarterly period immediately before $period (by year/number order). */
    private static function quarterBefore(Period $period): ?Period
    {
        return Period::query()
            ->where('cycle', 'quarterly')
            ->where(fn ($q) => $q->where('year', '<', $period->year)
                ->orWhere(fn ($qq) => $qq->where('year', $period->year)->where('number', '<', $period->number)))
            ->orderByDesc('year')->orderByDesc('number')
            ->first();
    }

    /**
     * One row per (form, its latest started period): how many subjects in scope owe a report,
     * how many are in, how many missed the date.
     */
    private static function periodSummaries(Collection $forms, Collection $districtIds, Collection $zoneIds): array
    {
        $rows = [];
        foreach ($forms as $form) {
            $period = Period::query()
                ->where('cycle', $form->cycle)
                ->where('starts_on', '<=', now()->toDateString())
                ->orderByDesc('year')->orderByDesc('number')
                ->first();
            if (! $period) {
                continue;
            }

            $isDistrict = $form->subject_level === 'district';
            $expected = $isDistrict ? $districtIds->count() : $zoneIds->count();
            if ($expected === 0) {
                continue;
            }

            $base = Submission::query()
                ->where('form_id', $form->id)
                ->where('period_id', $period->id)
                ->where('status', 'submitted');
            $base = $isDistrict
                ? $base->whereIn('district_id', $districtIds)
                : $base->whereIn('zone_id', $zoneIds);

            $submitted = (clone $base)->count();
            $late = (clone $base)->where('is_late', true)->count();
            $pastDue = $form->dueOn($period)->endOfDay()->isPast();

            $rows[] = [
                'form_key' => $form->key,
                'form_title' => $form->name,
                'period_label' => $period->label,
                'due_on' => $form->dueOn($period)->toDateString(),
                'expected' => $expected,
                'submitted' => $submitted,
                'late' => $late,
                'overdue' => $pastDue ? max(0, $expected - $submitted) : 0,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private static function kpis(Collection $districtIds, ?Period $period, ?Period $prevQuarter, Collection $six): array
    {
        return [
            [
                'key' => 'membership',
                'label' => 'Church membership',
                'value' => self::membershipLatest($districtIds, $period)->sum(),
                'previous' => $prevQuarter ? self::membershipLatest($districtIds, $prevQuarter)->sum() : null,
                'unit' => null,
                'spark' => self::sparkSeries($districtIds, self::STATS_FORM, self::MEMBERSHIP_FIELD, $six),
            ],
            [
                'key' => 'baptisms_ytd',
                'label' => 'Baptisms this year',
                'value' => $period ? self::baptismsTotal($districtIds, (int) $period->year) : 0.0,
                'previous' => $period ? self::baptismsTotal($districtIds, (int) $period->year - 1) : null,
                'unit' => null,
                'spark' => self::sparkSeries($districtIds, self::STATS_FORM, self::BAPTISMS_FIELD, $six),
            ],
            [
                'key' => 'tithe_received_quarter',
                'label' => 'Tithe received this quarter',
                'value' => self::titheTotal($districtIds, $period),
                'previous' => self::titheTotal($districtIds, $prevQuarter),
                'unit' => 'UGX',
                'spark' => self::sparkSeries($districtIds, self::TITHE_FORM, self::TITHE_RECEIVED_FIELD, $six),
            ],
        ];
    }

    /** Per-period _totals sum of one metric field across the six charted quarters (oldest first). */
    private static function sparkSeries(Collection $districtIds, string $formKey, string $fieldKey, Collection $periods): array
    {
        if ($periods->isEmpty()) {
            return [];
        }
        $sums = self::periodMetricSums($districtIds, $formKey, $fieldKey, $periods->pluck('id'));

        return $periods->map(fn (Period $p) => (float) ($sums[$p->id] ?? 0))->values()->all();
    }

    /** _totals sums of $fieldKey for $formKey, grouped by period_id. */
    private static function periodMetricSums(Collection $districtIds, string $formKey, string $fieldKey, Collection $periodIds): Collection
    {
        $formId = Form::query()->where('key', $formKey)->value('id');
        if (! $formId || $districtIds->isEmpty() || $periodIds->isEmpty()) {
            return collect();
        }

        return Metric::query()
            ->where('form_id', $formId)
            ->where('field_key', $fieldKey)->where('row_key', '_totals')
            ->whereIn('district_id', $districtIds)
            ->whereIn('period_id', $periodIds)
            ->selectRaw('period_id, sum(value_num) as total')
            ->groupBy('period_id')
            ->pluck('total', 'period_id');
    }

    /**
     * Membership definition (shared by the KPI and membership_by_zone):
     * for each district, the stats.6 _totals metric of its LATEST period at or before
     * $period — one grouped query returning district_id => value.
     */
    private static function membershipLatest(Collection $districtIds, ?Period $period): Collection
    {
        $formId = Form::query()->where('key', self::STATS_FORM)->value('id');
        if (! $formId || ! $period || $districtIds->isEmpty()) {
            return collect();
        }

        return Metric::query()
            ->join('periods', 'metrics.period_id', '=', 'periods.id')
            ->where('metrics.form_id', $formId)
            ->where('metrics.field_key', self::MEMBERSHIP_FIELD)
            ->where('metrics.row_key', '_totals')
            ->whereIn('metrics.district_id', $districtIds)
            ->where(fn ($q) => $q->where('periods.year', '<', $period->year)
                ->orWhere(fn ($qq) => $qq->where('periods.year', $period->year)->where('periods.number', '<=', $period->number)))
            ->selectRaw('metrics.district_id, metrics.value_num, (periods.year * 10 + periods.number) as ord')
            ->get()
            ->groupBy('district_id')
            ->map(fn ($rows) => (float) $rows->sortByDesc('ord')->first()->value_num);
    }

    /**
     * Membership totals for the last four stats periods with data, oldest first — the
     * aggregate series the dashboard's line chart draws (spec 7.8 dashboard charts).
     *
     * @return list<array{period_id: int, label: string, value: float}>
     */
    private static function membershipTrend(Collection $districtIds): array
    {
        $formId = Form::query()->where('key', self::STATS_FORM)->value('id');
        if (! $formId || $districtIds->isEmpty()) {
            return [];
        }

        $periodIds = Metric::query()
            ->where('form_id', $formId)->where('field_key', self::MEMBERSHIP_FIELD)->where('row_key', '_totals')
            ->whereIn('district_id', $districtIds)
            ->distinct()->orderByDesc('period_id')->limit(4)
            ->pluck('period_id');
        if ($periodIds->isEmpty()) {
            return [];
        }

        $sums = Metric::query()
            ->where('form_id', $formId)->whereIn('period_id', $periodIds)
            ->where('field_key', self::MEMBERSHIP_FIELD)->where('row_key', '_totals')
            ->whereIn('district_id', $districtIds)
            ->selectRaw('period_id, sum(value_num) as total')
            ->groupBy('period_id')
            ->pluck('total', 'period_id');

        return Period::query()
            ->whereIn('id', $periodIds)
            ->orderBy('year')->orderBy('number')
            ->get()
            ->map(fn (Period $p) => ['period_id' => $p->id, 'label' => $p->label, 'value' => (float) ($sums[$p->id] ?? 0)])
            ->values()
            ->all();
    }

    /** Membership + baptisms reported in each of the six charted quarters (oldest first). */
    private static function trend(Collection $districtIds, Collection $six): array
    {
        $membership = self::periodMetricSums($districtIds, self::STATS_FORM, self::MEMBERSHIP_FIELD, $six->pluck('id'));
        $baptisms = self::periodMetricSums($districtIds, self::STATS_FORM, self::BAPTISMS_FIELD, $six->pluck('id'));

        return $six->map(fn (Period $p) => [
            'period_id' => $p->id,
            'label' => $p->label,
            'membership' => (float) ($membership[$p->id] ?? 0),
            'baptisms' => (float) ($baptisms[$p->id] ?? 0),
        ])->values()->all();
    }

    private static function baptismsTotal(Collection $districtIds, int $year): float
    {
        $formId = Form::query()->where('key', self::STATS_FORM)->value('id');
        if (! $formId || $districtIds->isEmpty()) {
            return 0.0;
        }

        return (float) Metric::query()
            ->where('form_id', $formId)
            ->where('field_key', self::BAPTISMS_FIELD)->where('row_key', '_totals')
            ->whereIn('district_id', $districtIds)
            ->whereHas('period', fn ($q) => $q->where('year', $year))
            ->sum('value_num');
    }

    private static function titheTotal(Collection $districtIds, ?Period $period): ?float
    {
        $formId = Form::query()->where('key', self::TITHE_FORM)->value('id');
        if (! $formId || ! $period || $districtIds->isEmpty()) {
            return null;
        }

        return (float) Metric::query()
            ->where('form_id', $formId)->where('period_id', $period->id)
            ->where('field_key', self::TITHE_RECEIVED_FIELD)->where('row_key', '_totals')
            ->whereIn('district_id', $districtIds)
            ->sum('value_num');
    }

    /**
     * Headline submission status: secretary_stats_q at the selected period, headline
     * counts plus a per-zone breakdown (conference/zone views).
     */
    private static function submissionStatus(Collection $districtIds, Period $period, Collection $six): ?array
    {
        $form = Form::query()->where('key', self::STATS_FORM)->first();
        if (! $form) {
            return null;
        }

        $submitted = Submission::query()
            ->where('form_id', $form->id)
            ->where('period_id', $period->id)
            ->where('status', 'submitted')
            ->whereIn('district_id', $districtIds)
            ->selectRaw('district_id, is_late')
            ->pluck('is_late', 'district_id');

        $districts = District::query()
            ->whereIn('id', $districtIds)
            ->get(['id', 'zone_id'])
            ->groupBy('zone_id');

        $zones = Zone::query()->whereIn('id', $districts->keys())->orderBy('sort')->get();
        $onTime = 0;
        $late = 0;
        $byZone = $zones->map(function (Zone $zone) use ($districts, $submitted, &$onTime, &$late) {
            $expected = $districts->get($zone->id, collect())->count();
            $zOnTime = 0;
            $zLate = 0;
            foreach ($districts->get($zone->id, collect()) as $district) {
                if ($submitted->has($district->id)) {
                    $submitted[$district->id] ? $zLate++ : $zOnTime++;
                }
            }
            $onTime += $zOnTime;
            $late += $zLate;

            return [
                'zone_id' => $zone->id,
                'code' => $zone->code,
                'name' => $zone->name,
                'expected' => $expected,
                'on_time' => $zOnTime,
                'late' => $zLate,
                'missing' => $expected - $zOnTime - $zLate,
            ];
        })->values()->all();

        $expected = $districtIds->count();

        return [
            'form_key' => $form->key,
            'form_title' => $form->name,
            'period_label' => $period->label,
            'due_on' => $form->dueOn($period)->toDateString(),
            'expected' => $expected,
            'on_time' => $onTime,
            'late' => $late,
            'missing' => $expected - $onTime - $late,
            'by_zone' => $byZone,
            'spark' => self::submittedSpark($districtIds, $form->id, $six),
        ];
    }

    /**
     * Submission status across a set of forms at once (department view: the user's owned
     * forms; pastor view: every published district-level form). For each form, every period
     * of the form's own cycle whose ends_on falls inside the selected quarter counts —
     * a monthly form contributes 3 periods, a quarterly 1. Zone-level forms count zones.
     */
    private static function multiFormStatus(
        User $user, Collection $forms, Period $quarter,
        Collection $districtIds, Collection $zoneIds, Collection $six, bool $withZones,
    ): ?array {
        $forms = $forms->values();
        if ($forms->isEmpty()) {
            return null;
        }

        $districtZone = District::query()->whereIn('id', $districtIds)->pluck('zone_id', 'id');
        $zoneRows = Zone::query()->whereIn('id', $zoneIds)->orderBy('sort')->get()->keyBy('id');

        $expected = 0;
        $onTime = 0;
        $late = 0;
        $perZone = []; // zone_id => [expected, on_time, late]
        $byForm = [];
        $dueDates = collect();
        $windowPeriods = collect(); // period_id of every windowed period (for the spark query)
        $formIds = collect();

        foreach ($forms as $form) {
            $periods = Period::query()
                ->where('cycle', $form->cycle)
                ->whereBetween('ends_on', [$quarter->starts_on->toDateString(), $quarter->ends_on->toDateString()])
                ->get();
            if ($periods->isEmpty()) {
                continue;
            }
            $formIds->push($form->id);
            $windowPeriods = $windowPeriods->merge($periods->pluck('id'));
            $zoneLevel = $form->subject_level === 'zone';
            $subjectCount = $zoneLevel ? $zoneIds->count() : $districtIds->count();

            $subs = Submission::query()
                ->where('form_id', $form->id)
                ->whereIn('period_id', $periods->pluck('id'))
                ->where('status', 'submitted')
                ->when($zoneLevel, fn ($q) => $q->whereIn('zone_id', $zoneIds))
                ->when(! $zoneLevel, fn ($q) => $q->whereIn('district_id', $districtIds))
                ->get(['period_id', 'district_id', 'zone_id', 'is_late'])
                ->groupBy('period_id');

            $row = ['form_key' => $form->key, 'form_title' => $form->name, 'expected' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0];
            foreach ($periods as $p) {
                $row['expected'] += $subjectCount;
                $dueDates->push($form->dueOn($p));
                if ($withZones) {
                    // Every subject owes one report this period, grouped under its zone
                    // (zone-level forms owe one per zone; district forms one per district).
                    foreach ($zoneLevel ? $zoneIds : $districtZone->values() as $zoneId) {
                        $perZone[$zoneId]['expected'] = ($perZone[$zoneId]['expected'] ?? 0) + 1;
                    }
                }
                foreach ($subs->get($p->id, collect()) as $s) {
                    $subjectId = $zoneLevel ? $s->zone_id : $s->district_id;
                    $isLate = (bool) $s->is_late;
                    $isLate ? $row['late']++ : $row['on_time']++;
                    if ($withZones) {
                        $zid = $zoneLevel ? $subjectId : ($districtZone[$subjectId] ?? null);
                        if ($zid !== null) {
                            $perZone[$zid][$isLate ? 'late' : 'on_time'] = ($perZone[$zid][$isLate ? 'late' : 'on_time'] ?? 0) + 1;
                        }
                    }
                }
            }
            $row['missing'] = $row['expected'] - $row['on_time'] - $row['late'];
            $expected += $row['expected'];
            $onTime += $row['on_time'];
            $late += $row['late'];
            $byForm[] = $row;
        }

        if ($byForm === []) {
            return null;
        }

        $byZone = $withZones
            ? $zoneRows->map(fn (Zone $z) => [
                'zone_id' => $z->id,
                'code' => $z->code,
                'name' => $z->name,
                'expected' => (int) ($perZone[$z->id]['expected'] ?? 0),
                'on_time' => (int) ($perZone[$z->id]['on_time'] ?? 0),
                'late' => (int) ($perZone[$z->id]['late'] ?? 0),
                'missing' => (int) ($perZone[$z->id]['expected'] ?? 0)
                    - (int) ($perZone[$z->id]['on_time'] ?? 0) - (int) ($perZone[$z->id]['late'] ?? 0),
            ])->values()->all()
            : [];

        return [
            'form_key' => null,
            'form_title' => self::statusTitle($user),
            'period_label' => $quarter->label,
            'due_on' => $dueDates->isNotEmpty() ? $dueDates->max()->toDateString() : $quarter->ends_on->toDateString(),
            'expected' => $expected,
            'on_time' => $onTime,
            'late' => $late,
            'missing' => $expected - $onTime - $late,
            'by_zone' => $byZone,
            'by_form' => $byForm,
            'spark' => self::multiSpark($forms, $districtIds, $zoneIds, $formIds, $six),
        ];
    }

    /** Card title for a multi-form status: the user's department name(s), else their district. */
    private static function statusTitle(User $user): string
    {
        $names = Department::query()
            ->whereIn('id', DepartmentUser::query()->where('user_id', $user->id)->pluck('department_id'))
            ->orderBy('name')->pluck('name');
        if ($names->isNotEmpty()) {
            return $names->join(' · ');
        }
        $district = $user->postings()->where('status', 'active')->with('district')->first()?->district?->name;

        return $district ?? '';
    }

    /** Submitted counts per quarter of $six across a set of forms (multi-status spark). */
    private static function multiSpark(Collection $forms, Collection $districtIds, Collection $zoneIds, Collection $formIds, Collection $six): array
    {
        if ($six->isEmpty() || $formIds->isEmpty()) {
            return [];
        }
        $cycles = $forms->pluck('cycle')->unique()->values();
        // period_id => quarter index for every period inside any quarter's window.
        $map = [];
        $allIds = collect();
        foreach ($six->values() as $i => $q) {
            $ids = Period::query()->whereIn('cycle', $cycles)
                ->whereBetween('ends_on', [$q->starts_on->toDateString(), $q->ends_on->toDateString()])
                ->pluck('id');
            foreach ($ids as $id) {
                $map[$id] = $i;
            }
            $allIds = $allIds->merge($ids);
        }
        if ($allIds->isEmpty()) {
            return array_fill(0, $six->count(), 0);
        }
        $counts = Submission::query()
            ->whereIn('form_id', $formIds)
            ->where('status', 'submitted')
            ->whereIn('period_id', $allIds)
            ->where(fn ($q) => $q->whereIn('district_id', $districtIds)->orWhereIn('zone_id', $zoneIds))
            ->selectRaw('period_id, count(*) as n')
            ->groupBy('period_id')
            ->pluck('n', 'period_id');

        $spark = array_fill(0, $six->count(), 0);
        foreach ($counts as $periodId => $n) {
            if (isset($map[$periodId])) {
                $spark[$map[$periodId]] += (int) $n;
            }
        }

        return $spark;
    }

    /** Received vs remitted tithe per church for the pastor's district(s), selected quarter. */
    private static function titheByChurch(Collection $districtIds, Period $period): array
    {
        $formId = Form::query()->where('key', self::TITHE_FORM)->value('id');
        $sums = $formId && $districtIds->isNotEmpty()
            ? Metric::query()
                ->where('form_id', $formId)->where('period_id', $period->id)
                ->whereNotNull('church_id')->where('row_key', '!=', '_totals')
                ->whereIn('field_key', [self::TITHE_RECEIVED_FIELD, self::TITHE_REMITTED_FIELD])
                ->whereIn('district_id', $districtIds)
                ->whereIn('submission_id', Submission::query()->where('status', 'submitted')->select('id'))
                ->selectRaw('church_id, field_key, sum(value_num) as total')
                ->groupBy('church_id', 'field_key')
                ->get()->groupBy('church_id')->map(fn ($rows) => $rows->pluck('total', 'field_key'))
            : collect();

        return self::churchesOf($districtIds)->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'received' => (float) ($sums[$church->id][self::TITHE_RECEIVED_FIELD] ?? 0),
            'remitted' => (float) ($sums[$church->id][self::TITHE_REMITTED_FIELD] ?? 0),
        ])->values()->all();
    }

    /** Reported membership per church for the pastor's district(s), selected quarter. */
    private static function membershipByChurch(Collection $districtIds, Period $period): array
    {
        $formId = Form::query()->where('key', self::STATS_FORM)->value('id');
        $sums = $formId && $districtIds->isNotEmpty()
            ? Metric::query()
                ->where('form_id', $formId)->where('period_id', $period->id)
                ->where('field_key', self::MEMBERSHIP_FIELD)->where('row_key', '!=', '_totals')
                ->whereNotNull('church_id')
                ->whereIn('district_id', $districtIds)
                ->whereIn('submission_id', Submission::query()->where('status', 'submitted')->select('id'))
                ->selectRaw('church_id, sum(value_num) as total')
                ->groupBy('church_id')
                ->pluck('total', 'church_id')
            : collect();

        return self::churchesOf($districtIds)->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'membership' => (float) ($sums[$church->id] ?? 0),
        ])->values()->all();
    }

    /** Active churches of the given districts, ordered the same as ChurchFiguresController. */
    private static function churchesOf(Collection $districtIds): Collection
    {
        return \App\Models\Church::query()
            ->whereIn('district_id', $districtIds)
            ->where('active', true)
            ->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'district_id']);
    }

    /** Submitted-per-quarter counts for the stats form across the six charted periods. */
    private static function submittedSpark(Collection $districtIds, int $formId, Collection $six): array
    {
        if ($six->isEmpty() || $districtIds->isEmpty()) {
            return [];
        }
        $counts = Submission::query()
            ->where('form_id', $formId)
            ->where('status', 'submitted')
            ->whereIn('district_id', $districtIds)
            ->whereIn('period_id', $six->pluck('id'))
            ->selectRaw('period_id, count(*) as n')
            ->groupBy('period_id')
            ->pluck('n', 'period_id');

        return $six->map(fn (Period $p) => (int) ($counts[$p->id] ?? 0))->values()->all();
    }

    /** Received vs remitted tithe per zone for the selected period (church_tithe_q metrics). */
    private static function titheByZone(Collection $districtIds, Period $period): array
    {
        $formId = Form::query()->where('key', self::TITHE_FORM)->value('id');
        $zoneIds = District::query()->whereIn('id', $districtIds)->distinct()->pluck('zone_id');
        $zones = Zone::query()->whereIn('id', $zoneIds)->orderBy('sort')->get();

        $sums = $formId && $districtIds->isNotEmpty()
            ? Metric::query()
                ->join('districts', 'metrics.district_id', '=', 'districts.id')
                ->where('metrics.form_id', $formId)
                ->where('metrics.period_id', $period->id)
                ->where('metrics.row_key', '_totals')
                ->whereIn('metrics.field_key', [self::TITHE_RECEIVED_FIELD, self::TITHE_REMITTED_FIELD])
                ->whereIn('metrics.district_id', $districtIds)
                ->selectRaw('districts.zone_id, metrics.field_key, sum(metrics.value_num) as total')
                ->groupBy('districts.zone_id', 'metrics.field_key')
                ->get()
                ->groupBy('zone_id')
                ->map(fn ($rows) => $rows->pluck('total', 'field_key'))
            : collect();

        return $zones->map(fn (Zone $zone) => [
            'zone_id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'received' => (float) ($sums[$zone->id][self::TITHE_RECEIVED_FIELD] ?? 0),
            'remitted' => (float) ($sums[$zone->id][self::TITHE_REMITTED_FIELD] ?? 0),
        ])->values()->all();
    }

    /** Membership (latest-at-or-before per district) grouped by zone, with share %. */
    private static function membershipByZone(Collection $districtIds, Period $period): array
    {
        $perDistrict = self::membershipLatest($districtIds, $period);
        $zoneIds = District::query()->whereIn('id', $districtIds)->distinct()->pluck('zone_id');
        $zones = Zone::query()->whereIn('id', $zoneIds)->orderBy('sort')->get();
        $districtZone = District::query()->whereIn('id', $districtIds)->pluck('zone_id', 'id');

        $perZone = $perDistrict->groupBy(fn ($v, $districtId) => $districtZone[$districtId] ?? 0)->map->sum();
        $total = max(1, $perZone->sum());

        return $zones->map(fn (Zone $zone) => [
            'zone_id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'membership' => (float) ($perZone[$zone->id] ?? 0),
            'share_pct' => round(((float) ($perZone[$zone->id] ?? 0)) / $total * 100, 1),
        ])->values()->all();
    }

    private static function currentQuarterPeriod(): ?Period
    {
        return Period::query()
            ->where('cycle', 'quarterly')
            ->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('year')->orderByDesc('number')
            ->first();
    }

    /** Per-district compliance across the current set of latest periods (zone/conference views). */
    private static function districtBreakdown(Collection $forms, Collection $districtIds): array
    {
        $latestPeriodIds = [];
        foreach ($forms->where('subject_level', 'district') as $form) {
            $period = Period::query()
                ->where('cycle', $form->cycle)
                ->where('starts_on', '<=', now()->toDateString())
                ->orderByDesc('year')->orderByDesc('number')
                ->first();
            if ($period) {
                $latestPeriodIds[] = [$form->id, $period->id, $form->dueOn($period)->endOfDay()->isPast()];
            }
        }
        if ($latestPeriodIds === []) {
            return [];
        }

        $submitted = Submission::query()
            ->where('status', 'submitted')
            ->whereIn('district_id', $districtIds)
            ->where(fn ($q) => collect($latestPeriodIds)->each(fn ($fp) => $q->orWhere(
                fn ($qq) => $qq->where('form_id', $fp[0])->where('period_id', $fp[1])
            )))
            ->selectRaw('district_id, count(*) as n')
            ->groupBy('district_id')
            ->pluck('n', 'district_id');

        $anyPastDue = collect($latestPeriodIds)->contains(fn ($fp) => $fp[2]);

        return District::query()
            ->whereIn('id', $districtIds)
            ->orderBy('name')
            ->get()
            ->map(fn (District $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'submitted' => (int) ($submitted[$d->id] ?? 0),
                'expected' => count($latestPeriodIds),
                'overdue' => $anyPastDue ? count($latestPeriodIds) - (int) ($submitted[$d->id] ?? 0) : 0,
            ])
            ->values()
            ->all();
    }

}
