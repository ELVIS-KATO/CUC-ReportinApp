<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\Forms\HomeCards;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use App\Support\FiscalCalendar;
use App\Support\Settings\FigureSources;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Role-shaped dashboard figures (build prompt section 11.2). Figures come only from the
 * metrics table — never the answers JSON — and compliance counts from the submissions table.
 *
 * The optional $period anchors every figure to a selected quarterly period; $zoneFilter
 * (conference view only) narrows the whole scope to one zone.
 *
 * One instance per request: the conference's forms, districts, zones and quarterly periods are
 * read once, and every count or sum is one grouped query for all forms, districts or periods at
 * once, so the number of queries does not grow with the number of forms, districts or zones.
 */
final class DashboardService
{
    /** The figures this service quotes; their forms and fields are the `dashboard.figures` setting (D81, L9). */
    private const FIGURES = ['membership', 'baptisms', 'tithe_received', 'tithe_remitted', 'statistics_report'];

    /** @var array<string, array{form: ?Form, field: ?string, row: string}> figure => its source */
    private array $figures = [];

    /** Every form row of the conference (any status), by id. */
    private Collection $forms;

    /** Every district of the conference (retired included), ordered by name, as stored. */
    private Collection $districtModels;

    /**
     * The same districts placed on the period's start (L17), built by placeOn(): plain rows
     * `{id, name, zone_id (the zone then), listed}`; the loaded models are never changed.
     */
    private Collection $districts;

    /** Every zone of the conference, ordered by sort. */
    private Collection $zones;

    /** Every quarterly period, newest first. */
    private Collection $quarters;

    /** @var array<string, mixed> values computed once per build */
    private array $memo = [];

    private function __construct(private readonly User $user)
    {
        // With their versions' shapes: per period, which version governs it and whether its reports
        // are about districts or zones (D65, L118).
        $this->forms = Form::withVersionShapes(Form::query()->orderBy('id')->get())->keyBy('id');
        $this->districtModels = District::query()->orderBy('name')->orderBy('id')->get(['id', 'conference_id', 'zone_id', 'name', 'retired_on']);
        $this->districts = collect();
        $this->zones = Zone::query()->orderBy('sort')->orderBy('id')->get(['id', 'code', 'name', 'sort']);
        $this->quarters = Period::query()->where('cycle', 'quarterly')
            ->orderByDesc('year')->orderByDesc('number')->get();
        foreach (self::FIGURES as $figure) {
            $formKey = FigureSources::form($figure);
            $this->figures[$figure] = [
                'form' => $formKey !== null ? $this->formByKey($formKey) : null,
                'field' => FigureSources::field($figure),
                'row' => FigureSources::row($figure),
            ];
        }
    }

    /** @return array{form: ?Form, field: ?string, row: ?string} row null: a scalar field (L55) */
    private function figure(string $figure): array
    {
        return $this->figures[$figure];
    }

    /** The figure's row: `row_key IS NULL` for a scalar field, else that row (L55). */
    private static function whereRow(Builder $query, string $column, ?string $row): Builder
    {
        return $row === null ? $query->whereNull($column) : $query->where($column, $row);
    }

    /** A number figure's form when it has both a form and a field, else null (no data). */
    private function figureForm(string $figure): ?Form
    {
        $source = $this->figure($figure);

        return $source['field'] !== null ? $source['form'] : null;
    }

    /**
     * @param  string  $locale  the language of the Home statistics' labels (D41)
     * @return array<string, mixed>
     */
    public static function build(User $user, ?Period $period = null, ?int $zoneFilter = null, ?string $scope = null, string $locale = 'en'): array
    {
        return $user->withPostingMemo(fn () => (new self($user))->run($period, $zoneFilter, $scope, $locale));
    }

    /** @return array<string, mixed> */
    private function run(?Period $period, ?int $zoneFilter, ?string $scope, string $locale): array
    {
        $view = $this->roleView($scope);
        $period ??= $this->currentQuarterPeriod();
        $this->placeOn($period?->starts_on->toDateString() ?? StructureTimeline::today((int) $this->user->conference_id));
        $districtIds = $this->districtScope($view);
        $zoneIds = $this->zoneScope($view);
        if (in_array($view, ['conference', 'department'], true) && $zoneFilter !== null) {
            $districtIds = $this->districts->whereIn('id', $districtIds)->where('zone_id', $zoneFilter)->pluck('id')->values();
            $zoneIds = collect([$zoneFilter]);
        }
        $forms = $this->relevantForms($view);
        $six = $period ? $this->quartersThrough($period, 6) : collect();
        $prevQuarter = $period ? $this->quarterBefore($period) : null;
        $wide = in_array($view, ['conference', 'zone', 'department'], true) && $period !== null;

        return array_filter([
            'role_view' => $view,
            'context' => $this->context($view, $period, $zoneFilter),
            'period_summaries' => $this->periodSummaries($forms, $districtIds, $zoneIds),
            'kpis' => $this->kpis($districtIds, $period, $prevQuarter, $six),
            'membership_trend' => $this->membershipTrend($districtIds),
            'trend' => $period ? $this->trend($districtIds, $six) : null,
            'submission_status' => $period === null ? null : match ($view) {
                'conference', 'zone' => $this->submissionStatus($districtIds, $period, $six),
                'department' => $this->multiFormStatus($forms, $period, $districtIds, $zoneIds, $six, true),
                'district' => $this->multiFormStatus(
                    $this->publishedForms()->filter(fn (Form $f) => $f->subjectLevelFor($period) === 'district')->values(),
                    $period, $districtIds, $zoneIds, $six, false),
                default => null,
            },
            'tithe_by_zone' => $wide ? $this->titheByZone($districtIds, $period) : null,
            'membership_by_zone' => $wide ? $this->membershipByZone($districtIds, $period) : null,
            'tithe_by_church' => $view === 'district' && $period ? $this->titheByChurch($districtIds, $period) : null,
            'membership_by_church' => $view === 'district' && $period ? $this->membershipByChurch($districtIds, $period) : null,
            'districts' => in_array($view, ['zone', 'conference'], true)
                ? $this->districtBreakdown($forms, $districtIds)
                : null,
            'home_stats' => $view === 'department' ? $this->homeStats($forms, $districtIds, $zoneIds, $period, $locale) : null,
            // District scope only: pastors see their own district and its churches, nothing else.
        ], fn ($v) => $v !== null);
    }

    /**
     * The Home statistics of the forms the department owns (D41, L149): their active cards over the
     * view's scope, as of the end of the chosen quarter (or today, when that is earlier).
     *
     * @return list<array<string, mixed>>
     */
    private function homeStats(Collection $forms, Collection $districtIds, Collection $zoneIds, ?Period $period, string $locale): array
    {
        $conferenceId = (int) $this->user->conference_id;
        $today = ConferenceClock::today($conferenceId);
        $end = $period?->ends_on->toDateString();
        $anchor = $end !== null && $end < $today ? $end : $today;
        $ids = $districtIds->flip();

        return HomeCards::forDashboard(
            $forms,
            $this->districts->filter(fn ($d) => isset($ids[$d->id]))->values(),
            $this->zones->whereIn('id', $zoneIds)->values(),
            $anchor, $locale, $conferenceId,
        );
    }

    /** The structure on the date (L17): each district's zone then and whether it is listed. */
    private function placeOn(string $on): void
    {
        $this->memo['on'] = $on;
        $conferenceId = (int) $this->user->conference_id;
        $listed = array_flip(StructureTimeline::listedDistrictIds($on, $conferenceId));
        $this->districts = $this->districtModels->map(fn (District $district) => (object) [
            'id' => $district->id,
            'name' => $district->name,
            'zone_id' => StructureTimeline::zoneOf($district->id, $on, $conferenceId) ?? (int) $district->zone_id,
            'listed' => isset($listed[$district->id]),
        ])->values();
    }

    private function roleView(?string $scope = null): string
    {
        $user = $this->user;
        if ($user->hasPermissionTo('reports.view.all')) {
            return 'conference';
        }
        $leadsZone = $user->currentZoneIds()->isNotEmpty();
        $pastorsDistrict = $user->hasPermissionTo('reports.view.district')
            && $user->hasActivePastorate();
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
        if ($user->hasPermissionTo('reports.view.seen_by')) {
            return 'department';
        }

        return 'delegated';
    }

    /** Districts this user's view covers — the scope every metric and count runs over. */
    private function districtScope(string $view): Collection
    {
        $active = $this->districts->where('listed', true);

        return match ($view) {
            'conference', 'department' => $active->pluck('id')->values(),
            'zone' => $active->whereIn('zone_id', $this->user->currentZoneIds())->pluck('id')->values(),
            'district' => $this->user->currentDistrictIds(),
            'delegated' => $this->delegatedDistrictIds(),
            default => collect(),
        };
    }

    private function zoneScope(string $view): Collection
    {
        return match ($view) {
            'conference', 'department' => $this->zones->pluck('id')
                ->intersect(StructureTimeline::listedZoneIds($this->memo['on'] ?? StructureTimeline::today((int) $this->user->conference_id), (int) $this->user->conference_id))->values(),
            'zone' => $this->user->currentZoneIds(),
            default => collect(),
        };
    }

    private function delegatedDistrictIds(): Collection
    {
        $ids = collect();
        foreach (ReportScope::activeDelegations($this->user) as $delegation) {
            if ($delegation->scope_type === 'district') {
                $ids->push($delegation->scope_id);
            } elseif ($delegation->scope_type === 'zone') {
                $ids = $ids->merge($this->districts->where('zone_id', $delegation->scope_id)->pluck('id'));
            } elseif ($delegation->scope_type === 'conference') {
                $ids = $ids->merge($this->districts->pluck('id'));
            }
        }

        return $ids->unique()->values();
    }

    private function publishedForms(): Collection
    {
        // Readable (L145): a retired form's old reports still count on every dashboard.
        return $this->forms->whereIn('status', Form::READABLE)->values();
    }

    /** Any-status form row by key (the figure forms need not be published). */
    private function formByKey(string $key): ?Form
    {
        return $this->forms->firstWhere('key', $key);
    }

    /** Departmental dashboards cover only the forms their departments own. */
    private function relevantForms(string $view): Collection
    {
        $forms = $this->publishedForms();
        if ($view === 'department') {
            $departmentIds = $this->user->currentUnitIds();
            $forms = $forms->whereIn('department_id', $departmentIds);
        }
        if ($view === 'delegated') {
            $delegations = ReportScope::activeDelegations($this->user);
            $formIds = $delegations->pluck('form_id')->filter();
            $hasBlanket = $delegations->contains(fn ($d) => $d->form_id === null);
            if (! $hasBlanket) {
                $forms = $forms->whereIn('id', $formIds);
            }
        }

        return $forms->values();
    }

    /** Selector data for the header chips: the chosen period/zone plus the pickable options. */
    private function context(string $view, ?Period $period, ?int $zoneFilter): array
    {
        $zone = null;
        if (in_array($view, ['conference', 'department'], true) && $zoneFilter !== null) {
            $zone = $this->zones->firstWhere('id', $zoneFilter);
        }
        $today = ConferenceClock::today($this->user->conference_id);

        return [
            'period' => $period ? ['id' => $period->id, 'label' => $period->label] : null,
            'zone' => $zone ? ['id' => $zone->id, 'code' => $zone->code, 'name' => $zone->name] : null,
            'periods' => $this->quarters
                ->filter(fn (Period $p) => $p->starts_on->toDateString() <= $today)
                ->take(8)
                ->map(fn (Period $p) => ['id' => $p->id, 'label' => $p->label])
                ->values()->all(),
            'zones' => in_array($view, ['conference', 'department'], true)
                ? $this->zones
                    ->map(fn (Zone $z) => ['id' => $z->id, 'code' => $z->code, 'name' => $z->name])
                    ->values()->all()
                : [],
        ];
    }

    /** True when $p is $period or comes before it (by year, then number). */
    private static function atOrBefore(Period $p, Period $period): bool
    {
        return $p->year < $period->year || ($p->year == $period->year && $p->number <= $period->number);
    }

    /** The $n quarterly periods ending at (and including) $period, oldest first. */
    private function quartersThrough(Period $period, int $n): Collection
    {
        return $this->quarters
            ->filter(fn (Period $p) => self::atOrBefore($p, $period))
            ->take($n)
            ->reverse()
            ->values();
    }

    /** The quarterly period immediately before $period (by year/number order). */
    private function quarterBefore(Period $period): ?Period
    {
        return $this->quarters->first(fn (Period $p) => $p->year < $period->year
            || ($p->year == $period->year && $p->number < $period->number));
    }

    private function currentQuarterPeriod(): ?Period
    {
        $today = ConferenceClock::today($this->user->conference_id);

        return $this->quarters->first(fn (Period $p) => $p->starts_on->toDateString() <= $today);
    }

    /** The latest started period of every published form's cycle, keyed by cycle (one query). */
    private function latestStarted(): Collection
    {
        return $this->memo['latest_started'] ??= Period::latestStartedByCycle($this->publishedForms()->pluck('cycle'));
    }

    /**
     * One row per (form, its latest started period): how many subjects in scope owe a report,
     * how many are in, how many missed the date.
     */
    private function periodSummaries(Collection $forms, Collection $districtIds, Collection $zoneIds): array
    {
        $latest = $this->latestStarted();
        $wanted = [];
        foreach ($forms as $form) {
            $period = $latest->get($form->cycle);
            if (! $period) {
                continue;
            }
            $isDistrict = $form->subjectLevelFor($period) === 'district';
            $expected = $isDistrict ? $districtIds->count() : $zoneIds->count();
            if ($expected === 0) {
                continue;
            }
            $wanted[] = [$form, $period, $isDistrict, $expected];
        }
        if ($wanted === []) {
            return [];
        }

        // One grouped count for every (form, period): district forms count districts, the others zones.
        $pairs = fn (Builder $q, bool $district) => $q->where(function (Builder $p) use ($wanted, $district) {
            foreach ($wanted as [$form, $period, $isDistrict]) {
                if ($isDistrict === $district) {
                    $p->orWhere(fn (Builder $x) => $x->where('form_id', $form->id)->where('period_id', $period->id));
                }
            }
        });
        $hasDistrict = collect($wanted)->contains(fn ($w) => $w[2]);
        $hasZone = collect($wanted)->contains(fn ($w) => ! $w[2]);
        $counts = Submission::query()
            ->where('status', 'submitted')
            ->where(function (Builder $q) use ($pairs, $hasDistrict, $hasZone, $districtIds, $zoneIds) {
                if ($hasDistrict) {
                    $q->orWhere(fn (Builder $d) => $pairs($d->whereIn('district_id', $districtIds), true));
                }
                if ($hasZone) {
                    $q->orWhere(fn (Builder $z) => $pairs($z->whereIn('zone_id', $zoneIds), false));
                }
            })
            ->selectRaw('form_id, count(*) as n, sum(case when is_late = 1 then 1 else 0 end) as late')
            ->groupBy('form_id')
            ->get()
            ->keyBy('form_id');

        $rows = [];
        foreach ($wanted as [$form, $period, , $expected]) {
            $submitted = (int) ($counts->get($form->id)?->n ?? 0);
            $late = (int) ($counts->get($form->id)?->late ?? 0);
            $dueOn = $form->dueOn($period);
            $pastDue = $dueOn->copy()->endOfDay()->isPast();

            $rows[] = [
                'form_key' => $form->key,
                'form_title' => $form->name,
                'period_label' => $period->label,
                'due_on' => $dueOn->toDateString(),
                'expected' => $expected,
                'submitted' => $submitted,
                'late' => $late,
                'overdue' => $pastDue ? max(0, $expected - $submitted) : 0,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function kpis(Collection $districtIds, ?Period $period, ?Period $prevQuarter, Collection $six): array
    {
        $tithe = $this->titheTotals($districtIds, $period, $prevQuarter);
        $baptisms = $period ? $this->baptismsTotals($districtIds, $period) : null;

        return [
            [
                'key' => 'membership',
                'label' => 'Church membership',
                'value' => $this->membershipLatest($districtIds, $period)->sum(),
                'previous' => $prevQuarter ? $this->membershipLatest($districtIds, $prevQuarter)->sum() : null,
                'unit' => null,
                'spark' => $this->sparkSeries($districtIds, 'membership', $six),
            ],
            [
                'key' => 'baptisms_ytd',
                'label' => 'Baptisms this year',
                'value' => $baptisms ? $baptisms[0] : 0.0,
                'previous' => $baptisms ? $baptisms[1] : null,
                'unit' => null,
                'spark' => $this->sparkSeries($districtIds, 'baptisms', $six),
            ],
            [
                'key' => 'tithe_received_quarter',
                'label' => 'Tithe received this quarter',
                'value' => $tithe[0],
                'previous' => $tithe[1],
                'unit' => Settings::instance()->get('money.default_currency'),
                'spark' => $this->sparkSeries($districtIds, 'tithe_received', $six),
            ],
        ];
    }

    /** Per-period _totals sum of one metric field across the six charted quarters (oldest first). */
    private function sparkSeries(Collection $districtIds, string $figure, Collection $periods): array
    {
        if ($periods->isEmpty()) {
            return [];
        }
        $sums = $this->periodMetricSums($districtIds, $figure, $periods);

        return $periods->map(fn (Period $p) => (float) ($sums[$p->id] ?? 0))->values()->all();
    }

    /**
     * _totals sums of $fieldKey for $formKey over the six charted quarters, by period_id. Every
     * series the KPIs and the trend chart draw comes from one grouped query.
     */
    private function periodMetricSums(Collection $districtIds, string $figure, Collection $six): Collection
    {
        $form = $this->figureForm($figure);
        if (! $form || $districtIds->isEmpty() || $six->isEmpty()) {
            return collect();
        }
        $this->memo['series'] ??= $this->seriesSums($districtIds, $six);
        $source = $this->figure($figure);

        return $this->memo['series']->get($form->id.'|'.$source['field'].'|'.$source['row'], collect());
    }

    /** "form_id|field_key|row_key" => (period_id => sum) for the charted figure series (one query). */
    private function seriesSums(Collection $districtIds, Collection $six): Collection
    {
        $sources = collect(['membership', 'baptisms', 'tithe_received'])
            ->filter(fn ($figure) => $this->figureForm($figure) !== null)
            ->map(fn ($figure) => [$this->figure($figure)['form']->id, $this->figure($figure)['field'], $this->figure($figure)['row']])
            ->unique(fn ($s) => implode('|', $s))->values();
        if ($sources->isEmpty()) {
            return collect();
        }

        return Metric::query()
            ->where(function (Builder $q) use ($sources) {
                foreach ($sources as [$formId, $field, $row]) {
                    $q->orWhere(fn (Builder $f) => self::whereRow($f->where('form_id', $formId)->where('field_key', $field), 'row_key', $row));
                }
            })
            ->whereIn('district_id', $districtIds)
            ->whereIn('period_id', $six->pluck('id'))
            ->selectRaw('form_id, field_key, row_key, period_id, sum(value_num) as total')
            ->groupBy('form_id', 'field_key', 'row_key', 'period_id')
            ->get()
            ->groupBy(fn ($row) => $row->form_id.'|'.$row->field_key.'|'.$row->row_key)
            ->map(fn ($rows) => $rows->pluck('total', 'period_id'));
    }

    /**
     * Membership definition (shared by the KPI and membership_by_zone):
     * for each district, the stats.6 _totals metric of its LATEST period at or before
     * $period — district_id => value. The rows up to the selected quarter are read once and
     * serve the previous quarter too.
     */
    private function membershipLatest(Collection $districtIds, ?Period $period): Collection
    {
        $form = $this->figureForm('membership');
        if (! $form || ! $period || $districtIds->isEmpty()) {
            return collect();
        }
        $rows = $this->membershipRows($form->id, $districtIds, $period);

        return $rows
            ->filter(fn ($row) => $row->p_year < $period->year
                || ($row->p_year == $period->year && $row->p_number <= $period->number))
            ->groupBy('district_id')
            ->map(fn ($rows) => (float) $rows->sortByDesc('ord')->first()->value_num);
    }

    /** stats.6 _totals rows of the districts at or before the latest $period asked for (read once). */
    private function membershipRows(int $formId, Collection $districtIds, Period $period): Collection
    {
        $through = $this->memo['membership_through'] ?? null;
        if ($through !== null && self::atOrBefore($period, $through)) {
            return $this->memo['membership_rows'];
        }
        $rows = Metric::query()
            ->join('periods', 'metrics.period_id', '=', 'periods.id')
            ->where('metrics.form_id', $formId)
            ->where('metrics.field_key', $this->figure('membership')['field'])
            ->where(fn (Builder $r) => self::whereRow($r, 'metrics.row_key', $this->figure('membership')['row']))
            ->whereIn('metrics.district_id', $districtIds)
            ->where(fn ($q) => $q->where('periods.year', '<', $period->year)
                ->orWhere(fn ($qq) => $qq->where('periods.year', $period->year)->where('periods.number', '<=', $period->number)))
            ->selectRaw('metrics.district_id, metrics.value_num, (periods.year * 10 + periods.number) as ord, periods.year as p_year, periods.number as p_number')
            ->get();
        $this->memo['membership_through'] = $period;

        return $this->memo['membership_rows'] = $rows;
    }

    /**
     * Membership totals for the last four stats periods with data, oldest first — the
     * aggregate series the dashboard's line chart draws (spec 7.8 dashboard charts).
     *
     * @return list<array{period_id: int, label: string, value: float}>
     */
    private function membershipTrend(Collection $districtIds): array
    {
        $form = $this->figureForm('membership');
        if (! $form || $districtIds->isEmpty()) {
            return [];
        }

        // Sums per period with data; the four highest period ids are the trend's periods.
        $sums = Metric::query()
            ->where('form_id', $form->id)->where('field_key', $this->figure('membership')['field'])->where(fn (Builder $r) => self::whereRow($r, 'row_key', $this->figure('membership')['row']))
            ->whereIn('district_id', $districtIds)
            ->selectRaw('period_id, sum(value_num) as total')
            ->groupBy('period_id')
            ->pluck('total', 'period_id')
            ->sortKeysDesc()
            ->take(4);
        if ($sums->isEmpty()) {
            return [];
        }
        $periodIds = $sums->keys();

        $periods = $this->quarters->whereIn('id', $periodIds);
        if ($periods->count() !== $periodIds->count()) {
            $periods = Period::query()->whereIn('id', $periodIds)->get();
        }

        return $periods
            ->sortBy([['year', 'asc'], ['number', 'asc']])
            ->map(fn (Period $p) => ['period_id' => $p->id, 'label' => $p->label, 'value' => (float) ($sums[$p->id] ?? 0)])
            ->values()
            ->all();
    }

    /** Membership + baptisms reported in each of the six charted quarters (oldest first). */
    private function trend(Collection $districtIds, Collection $six): array
    {
        $membership = $this->periodMetricSums($districtIds, 'membership', $six);
        $baptisms = $this->periodMetricSums($districtIds, 'baptisms', $six);

        return $six->map(fn (Period $p) => [
            'period_id' => $p->id,
            'label' => $p->label,
            'membership' => (float) ($membership[$p->id] ?? 0),
            'baptisms' => (float) ($baptisms[$p->id] ?? 0),
        ])->values()->all();
    }

    /**
     * Baptisms reported in the fiscal year holding $period and in the fiscal year before (L7;
     * January start: the calendar year): [this year, last year]. A period counts in the year its
     * start date falls in.
     */
    private function baptismsTotals(Collection $districtIds, Period $period): array
    {
        $form = $this->figureForm('baptisms');
        if (! $form || $districtIds->isEmpty()) {
            return [0.0, 0.0];
        }
        $conferenceId = (int) $form->conference_id;
        $start = FiscalCalendar::yearStart($period->starts_on->toDateString(), $conferenceId);
        $end = FiscalCalendar::yearEnd($start, $conferenceId);
        $previousStart = FiscalCalendar::yearStart($start->subDay()->toDateString(), $conferenceId);

        $sums = Metric::query()
            ->join('periods as by_year', 'by_year.id', '=', 'metrics.period_id')
            ->where('metrics.form_id', $form->id)
            ->where('metrics.field_key', $this->figure('baptisms')['field'])->where(fn (Builder $r) => self::whereRow($r, 'metrics.row_key', $this->figure('baptisms')['row']))
            ->whereIn('metrics.district_id', $districtIds)
            ->whereHas('period', fn ($q) => $q->whereBetween('starts_on', [$previousStart->toDateString(), $end->toDateString()]))
            ->selectRaw('case when by_year.starts_on >= ? then 1 else 0 end as current_year, sum(metrics.value_num) as total', [$start->toDateString()])
            ->groupBy('current_year')
            ->pluck('total', 'current_year');

        return [(float) ($sums[1] ?? 0), (float) ($sums[0] ?? 0)];
    }

    /** Tithe received in the selected and the previous quarter: [selected, previous] (null when not computed). */
    private function titheTotals(Collection $districtIds, ?Period $period, ?Period $prevQuarter): array
    {
        $form = $this->figureForm('tithe_received');
        if (! $form || $districtIds->isEmpty() || (! $period && ! $prevQuarter)) {
            return [null, null];
        }

        $sums = Metric::query()
            ->where('form_id', $form->id)->whereIn('period_id', collect([$period?->id, $prevQuarter?->id])->filter()->values())
            ->where('field_key', $this->figure('tithe_received')['field'])->where(fn (Builder $r) => self::whereRow($r, 'row_key', $this->figure('tithe_received')['row']))
            ->whereIn('district_id', $districtIds)
            ->selectRaw('period_id, sum(value_num) as total')
            ->groupBy('period_id')
            ->pluck('total', 'period_id');

        return [
            $period ? (float) ($sums[$period->id] ?? 0) : null,
            $prevQuarter ? (float) ($sums[$prevQuarter->id] ?? 0) : null,
        ];
    }

    /**
     * Headline submission status: the statistics report at the selected period, headline
     * counts plus a per-zone breakdown (conference/zone views).
     */
    private function submissionStatus(Collection $districtIds, Period $period, Collection $six): ?array
    {
        $form = $this->figure('statistics_report')['form'];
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

        $districts = $this->districts->whereIn('id', $districtIds)->groupBy('zone_id');

        $zones = $this->zones->whereIn('id', $districts->keys());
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
            'spark' => $this->submittedSpark($districtIds, $form->id, $six),
        ];
    }

    /**
     * Periods of $cycles whose ends_on falls inside the selected quarter or any charted quarter,
     * read in one query (multi-form status and its spark filter them per window).
     */
    private function windowPeriods(Collection $cycles, Period $quarter, Collection $six): Collection
    {
        $windows = $six->concat([$quarter]);
        $from = $windows->map(fn (Period $q) => $q->starts_on->toDateString())->min();
        $to = $windows->map(fn (Period $q) => $q->ends_on->toDateString())->max();

        return Period::query()
            ->whereIn('cycle', $cycles)
            ->whereBetween('ends_on', [$from, $to])
            ->get();
    }

    /** $periods whose ends_on is inside $quarter's dates (inclusive). */
    private static function endingIn(Collection $periods, Period $quarter): Collection
    {
        $from = $quarter->starts_on->toDateString();
        $to = $quarter->ends_on->toDateString();

        return $periods->filter(fn (Period $p) => $p->ends_on->toDateString() >= $from && $p->ends_on->toDateString() <= $to);
    }

    /**
     * Submission status across a set of forms at once (department view: the user's owned
     * forms; pastor view: every published district-level form). For each form, every period
     * of the form's own cycle whose ends_on falls inside the selected quarter counts —
     * a monthly form contributes 3 periods, a quarterly 1. Zone-level forms count zones.
     */
    private function multiFormStatus(
        Collection $forms, Period $quarter,
        Collection $districtIds, Collection $zoneIds, Collection $six, bool $withZones,
    ): ?array {
        $forms = $forms->values();
        if ($forms->isEmpty()) {
            return null;
        }

        $districtZone = $this->districts->whereIn('id', $districtIds)->pluck('zone_id', 'id');
        $zoneRows = $this->zones->whereIn('id', $zoneIds)->keyBy('id');
        $window = $this->windowPeriods($forms->pluck('cycle')->unique()->values(), $quarter, $six);
        $inQuarter = self::endingIn($window, $quarter);

        $formPeriods = [];
        $zoneLevel = []; // form id => its reports in this quarter are about zones (the period's version)
        foreach ($forms as $form) {
            $periods = $inQuarter->where('cycle', $form->cycle)->values();
            if ($periods->isNotEmpty()) {
                $formPeriods[$form->id] = $periods;
                $zoneLevel[$form->id] = $form->subjectLevelFor($periods->last()) === 'zone';
            }
        }

        // One query for every form's submitted reports in the quarter, grouped in memory.
        $zoneFormIds = $forms->filter(fn (Form $f) => isset($formPeriods[$f->id]) && $zoneLevel[$f->id])->pluck('id');
        $districtFormIds = $forms->filter(fn (Form $f) => isset($formPeriods[$f->id]) && ! $zoneLevel[$f->id])->pluck('id');
        $allSubs = $formPeriods === [] ? collect() : Submission::query()
            ->whereIn('period_id', $inQuarter->pluck('id'))
            ->where('status', 'submitted')
            ->where(function (Builder $q) use ($zoneFormIds, $districtFormIds, $zoneIds, $districtIds) {
                if ($zoneFormIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $z) => $z->whereIn('form_id', $zoneFormIds)->whereIn('zone_id', $zoneIds));
                }
                if ($districtFormIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $d) => $d->whereIn('form_id', $districtFormIds)->whereIn('district_id', $districtIds));
                }
            })
            ->get(['form_id', 'period_id', 'district_id', 'zone_id', 'is_late'])
            ->groupBy('form_id');

        $expected = 0;
        $onTime = 0;
        $late = 0;
        $perZone = []; // zone_id => [expected, on_time, late]
        $byForm = [];
        $dueDates = collect();
        $formIds = collect();

        foreach ($forms as $form) {
            $periods = $formPeriods[$form->id] ?? null;
            if ($periods === null) {
                continue;
            }
            $formIds->push($form->id);
            $isZone = $zoneLevel[$form->id];
            $subjectCount = $isZone ? $zoneIds->count() : $districtIds->count();
            $subs = $allSubs->get($form->id, collect())->groupBy('period_id');

            $row = ['form_key' => $form->key, 'form_title' => $form->name, 'expected' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0];
            foreach ($periods as $p) {
                $row['expected'] += $subjectCount;
                $dueDates->push($form->dueOn($p));
                if ($withZones) {
                    // Every subject owes one report this period, grouped under its zone
                    // (zone-level forms owe one per zone; district forms one per district).
                    foreach ($isZone ? $zoneIds : $districtZone->values() as $zoneId) {
                        $perZone[$zoneId]['expected'] = ($perZone[$zoneId]['expected'] ?? 0) + 1;
                    }
                }
                foreach ($subs->get($p->id, collect()) as $s) {
                    $subjectId = $isZone ? $s->zone_id : $s->district_id;
                    $isLate = (bool) $s->is_late;
                    $isLate ? $row['late']++ : $row['on_time']++;
                    if ($withZones) {
                        $zid = $isZone ? $subjectId : ($districtZone[$subjectId] ?? null);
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
            'form_title' => $this->statusTitle(),
            'period_label' => $quarter->label,
            'due_on' => $dueDates->isNotEmpty() ? $dueDates->max()->toDateString() : $quarter->ends_on->toDateString(),
            'expected' => $expected,
            'on_time' => $onTime,
            'late' => $late,
            'missing' => $expected - $onTime - $late,
            'by_zone' => $byZone,
            'by_form' => $byForm,
            'spark' => $this->multiSpark($window, $districtIds, $zoneIds, $formIds, $six),
        ];
    }

    /** Card title for a multi-form status: the user's department name(s), else their district. */
    private function statusTitle(): string
    {
        $unitIds = $this->user->currentUnitIds();
        $names = $unitIds->isEmpty() ? collect() : Department::query()
            ->whereIn('id', $unitIds)
            ->orderBy('name')->pluck('name');
        if ($names->isNotEmpty()) {
            return $names->join(' · ');
        }

        return $this->user->activePastoratePosting()?->district?->name ?? '';
    }

    /** Submitted counts per quarter of $six across a set of forms (multi-status spark). */
    private function multiSpark(Collection $window, Collection $districtIds, Collection $zoneIds, Collection $formIds, Collection $six): array
    {
        if ($six->isEmpty() || $formIds->isEmpty()) {
            return [];
        }
        // period_id => quarter index for every period inside any quarter's window.
        $map = [];
        $allIds = collect();
        foreach ($six->values() as $i => $q) {
            $ids = self::endingIn($window, $q)->pluck('id');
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
    private function titheByChurch(Collection $districtIds, Period $period): array
    {
        $received = $this->churchFigure($districtIds, $period, 'tithe_received');
        $remitted = $this->churchFigure($districtIds, $period, 'tithe_remitted');

        return $this->churchesOf($districtIds)->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'received' => (float) ($received[$church->id] ?? 0),
            'remitted' => (float) ($remitted[$church->id] ?? 0),
        ])->values()->all();
    }

    /** Reported membership per church for the pastor's district(s), selected quarter. */
    private function membershipByChurch(Collection $districtIds, Period $period): array
    {
        $membership = $this->churchFigure($districtIds, $period, 'membership');

        return $this->churchesOf($districtIds)->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'membership' => (float) ($membership[$church->id] ?? 0),
        ])->values()->all();
    }

    /** church_id => sum of one figure in the selected quarter (empty when the figure has no source). */
    private function churchFigure(Collection $districtIds, Period $period, string $figure): Collection
    {
        $form = $this->figureForm($figure);
        if (! $form || $districtIds->isEmpty()) {
            return collect();
        }
        $field = $this->figure($figure)['field'];

        return $this->churchSums($districtIds, $period)->get($form->id, collect())
            ->map(fn ($byField) => $byField[$field] ?? null)->filter(fn ($v) => $v !== null);
    }

    /**
     * Per-church sums of the church figures (tithe received/remitted, membership) from submitted
     * reports in the selected quarter, one query for both cards: form_id => church_id => field_key => sum.
     */
    private function churchSums(Collection $districtIds, Period $period): Collection
    {
        if (isset($this->memo['church_sums'])) {
            return $this->memo['church_sums'];
        }
        $fields = [];
        foreach (['tithe_received', 'tithe_remitted', 'membership'] as $figure) {
            if ($form = $this->figureForm($figure)) {
                $fields[$form->id][] = $this->figure($figure)['field'];
            }
        }
        $fields = array_map(fn ($keys) => array_values(array_unique($keys)), $fields);

        return $this->memo['church_sums'] = Metric::query()
            ->where('period_id', $period->id)
            ->where(function (Builder $q) use ($fields) {
                foreach ($fields as $formId => $keys) {
                    $q->orWhere(fn (Builder $f) => $f->where('form_id', $formId)->whereIn('field_key', $keys));
                }
            })
            ->whereNotNull('church_id')->where('row_key', '!=', '_totals')
            ->whereIn('district_id', $districtIds)
            ->whereIn('submission_id', Submission::query()->where('status', 'submitted')->select('id'))
            ->selectRaw('form_id, church_id, field_key, sum(value_num) as total')
            ->groupBy('form_id', 'church_id', 'field_key')
            ->get()
            ->groupBy('form_id')
            ->map(fn ($rows) => $rows->groupBy('church_id')->map(fn ($r) => $r->pluck('total', 'field_key')));
    }

    /** Active churches of the given districts, ordered the same as ChurchFiguresController. */
    private function churchesOf(Collection $districtIds): Collection
    {
        $on = $this->memo['on'] ?? StructureTimeline::today((int) $this->user->conference_id);

        return $this->memo['churches'] ??= Church::query()
            ->whereIn('id', StructureTimeline::churchIdsOf($districtIds, $on, (int) $this->user->conference_id))
            ->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'district_id']);
    }

    /** Submitted-per-quarter counts for the stats form across the six charted periods. */
    private function submittedSpark(Collection $districtIds, int $formId, Collection $six): array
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

    /** Zones of the given districts, ordered by sort. */
    private function zonesOf(Collection $districtIds): Collection
    {
        $zoneIds = $this->districts->whereIn('id', $districtIds)->pluck('zone_id')->unique();

        return $this->zones->whereIn('id', $zoneIds)->values();
    }

    /** Received vs remitted tithe per zone for the selected period (the tithe figures' totals rows). */
    private function titheByZone(Collection $districtIds, Period $period): array
    {
        $zones = $this->zonesOf($districtIds);
        $districtZone = $this->districts->pluck('zone_id', 'id');
        $sources = collect(['tithe_received', 'tithe_remitted'])
            ->filter(fn ($figure) => $this->figureForm($figure) !== null)
            ->mapWithKeys(fn ($figure) => [$figure => [$this->figure($figure)['form']->id, $this->figure($figure)['field'], $this->figure($figure)['row']]]);

        $sums = $sources->isNotEmpty() && $districtIds->isNotEmpty()
            ? Metric::query()
                ->where('metrics.period_id', $period->id)
                ->where(function (Builder $q) use ($sources) {
                    foreach ($sources as [$formId, $field, $row]) {
                        $q->orWhere(fn (Builder $f) => self::whereRow($f->where('metrics.form_id', $formId)->where('metrics.field_key', $field), 'metrics.row_key', $row));
                    }
                })
                ->whereIn('metrics.district_id', $districtIds)
                ->selectRaw('metrics.district_id, metrics.form_id, metrics.field_key, metrics.row_key, sum(metrics.value_num) as total')
                ->groupBy('metrics.district_id', 'metrics.form_id', 'metrics.field_key', 'metrics.row_key')
                ->get()
                // Zone of each district on the period's start (L17), summed per zone in PHP.
                ->groupBy(fn ($r) => (int) ($districtZone[$r->district_id] ?? 0))
                ->map(fn ($rows) => $rows->groupBy(fn ($r) => $r->form_id.'|'.$r->field_key.'|'.$r->row_key)
                    ->map(fn ($group) => $group->reduce(fn ($carry, $r) => $r->total === null ? $carry : ($carry === null ? $r->total : (string) BigDecimal::of((string) $carry)->plus((string) $r->total)))))
            : collect();
        $sum = fn (Zone $zone, string $figure) => isset($sources[$figure])
            ? (float) ($sums[$zone->id][implode('|', $sources[$figure])] ?? 0)
            : 0.0;

        return $zones->map(fn (Zone $zone) => [
            'zone_id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'received' => $sum($zone, 'tithe_received'),
            'remitted' => $sum($zone, 'tithe_remitted'),
        ])->values()->all();
    }

    /** Membership (latest-at-or-before per district) grouped by zone, with share %. */
    private function membershipByZone(Collection $districtIds, Period $period): array
    {
        $perDistrict = $this->membershipLatest($districtIds, $period);
        $zones = $this->zonesOf($districtIds);
        $districtZone = $this->districts->whereIn('id', $districtIds)->pluck('zone_id', 'id');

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

    /** Per-district compliance across the current set of latest periods (zone/conference views). */
    private function districtBreakdown(Collection $forms, Collection $districtIds): array
    {
        $latest = $this->latestStarted();
        $latestPeriodIds = [];
        foreach ($forms as $form) {
            $period = $latest->get($form->cycle);
            if ($period && $form->subjectLevelFor($period) === 'district') {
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

        return $this->districts
            ->whereIn('id', $districtIds)
            ->map(fn (object $d) => [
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
