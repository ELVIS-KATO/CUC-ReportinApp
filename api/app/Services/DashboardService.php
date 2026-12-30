<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Submission;
use App\Models\Translation;
use App\Models\TreasuryWeekTotal;
use App\Models\User;
use App\Models\Zone;
use App\Services\Forms\HomeCards;
use App\Services\Reports\LatestReports;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\Terms;
use App\Services\Treasury\TreasuryRollups;
use App\Support\ConferenceClock;
use App\Support\FiscalCalendar;
use App\Support\ReportingStart;
use App\Support\Settings\FigureSources;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Role-shaped dashboard figures (build prompt section 11.2, phase 6 L168 to L171 and L177). Figures
 * come only from the metrics table of sent reports, never the answers JSON, and compliance counts
 * from the submissions table. A money figure whose source is the treasurers' weekly reports is
 * summed month by month from the final week totals of the live churches (L313.6).
 *
 * The dashboard quarter ($period, default the quarter holding the anchor month) anchors the charts
 * and the per-zone, per-district and per-church bars; the anchor month and a range (`month`,
 * `quarter`, `ytd`) give the window of each KPI card, of the district and zone donut and of the
 * extra statistics. $zoneFilter (conference and department views) narrows the scope to one zone.
 *
 * One instance per request: the conference's forms, districts, zones and quarterly periods are read
 * once, every figure series of the response is one grouped query (one more per church on the district
 * view), and every count is one grouped query for all forms, districts or periods at once, so the
 * number of queries does not grow with the number of forms, districts, zones or periods.
 */
final class DashboardService
{
    /** `year` (phase 8, L230.4): a whole fiscal year, the current one so far. */
    public const RANGES = ['month', 'quarter', 'ytd', 'year'];

    /** The year-long ranges: the fiscal year so far (`ytd`) and a chosen fiscal year (`year`). */
    private const YEAR_RANGES = ['ytd', 'year'];

    /** The KPI cards in their order: the English label and the app catalogue key of the label. */
    public const KPIS = [
        'membership' => ['Church membership', 'dashboard.kpi_membership'],
        'baptisms' => ['Baptisms', 'dashboard.kpi_baptisms'],
        'tithe' => ['Tithe received', 'dashboard.kpi_tithe'],
        'reports_submitted' => ['Reports submitted', 'dashboard.reports_submitted'],
    ];

    /** The reserved department key of the officers' forms (owned by an office, or by no unit). */
    public const OFFICERS = 'officers';

    /** The English name of the officers' group and its app catalogue key. */
    private const OFFICERS_LABEL = ['Officers', 'forms.officers_card'];

    /** The figures this service quotes; their forms and fields are the `dashboard.figures` setting (D81, L9, L168). */
    private const FIGURES = [
        'membership', 'baptisms', 'tithe_received', 'tithe_remitted', 'statistics_report',
        'membership_opening', 'gain_profession', 'gain_letters', 'gain_adjustments',
        'loss_letters', 'loss_deaths', 'loss_apostasy', 'loss_missing', 'loss_adjustments',
        'tithe_received_m1', 'tithe_received_m2', 'tithe_received_m3',
        'tithe_remitted_m1', 'tithe_remitted_m2', 'tithe_remitted_m3', 'tithe_target',
    ];

    /** The source-key prefix of a figure read from the weekly totals (L313.6). */
    private const TREASURY = 'treasury|';

    /** Figures read over every period (the latest at or before a date, the trend and its years); the others only over the windows. */
    private const HISTORY = ['membership', 'baptisms'];

    /** Figures read per church on the district view (church rows, never a member's giving: D2). */
    private const CHURCH_FIGURES = ['membership', 'tithe_received', 'tithe_remitted', 'tithe_received_m1', 'tithe_received_m2', 'tithe_received_m3'];

    /** @var array<string, array{form: ?Form, field: ?string, row: ?string, treasury: ?array}> figure => its source */
    private array $figures = [];

    /** Every form row of the conference (any status) with its department, by id. */
    private Collection $forms;

    /** Every district of the conference (retired included), ordered by name, as stored. */
    private Collection $districtModels;

    /**
     * The same districts placed on the dashboard quarter's start (L17), built by placeOn(): plain rows
     * `{id, name, zone_id (the zone then), listed}`; the loaded models are never changed.
     */
    private Collection $districts;

    /** Every zone of the conference, ordered by sort. */
    private Collection $zones;

    /** Every quarterly period, newest first. */
    private Collection $quarters;

    /** Today in the conference's timezone (D82), `Y-m-d`. */
    private string $today;

    /** The anchor month (its first day). */
    private CarbonImmutable $month;

    private string $locale = 'en';

    /**
     * Figure series by set (`district`: the totals rows per district; `church`: the church rows per
     * church), then source key, then district or church id: list of `{p, y, s, e, c, v}` (period id,
     * year, start, end, cycle, summed value as a decimal string).
     *
     * @var array<string, array<string, array<int, list<object>>>>
     */
    private array $series = ['district' => [], 'church' => []];

    /** @var array<string, mixed> values computed once per build */
    private array $memo = [];

    /** The fiscal year of `range=year`, named by the year of its first month (L230.4). */
    private ?int $fiscalYear = null;

    /**
     * The conference view's place (L222.1): its level and the zone, district and church ids, with
     * the figures' set (`district` totals rows, or `church` rows at the church level).
     *
     * @var array{level: string, zone: ?int, district: ?int, church: ?int}
     */
    private array $place = ['level' => 'conference', 'zone' => null, 'district' => null, 'church' => null];

    private function __construct(private readonly User $user)
    {
        // With their versions' shapes: per period, which version governs it and whether its reports
        // are about districts or zones (D65, L118); with their department for the donut's chips (L171).
        $this->forms = Form::withVersionShapes(Form::query()->with('department')->orderBy('id')->get())->keyBy('id');
        $this->districtModels = District::query()->orderBy('name')->orderBy('id')->get(['id', 'conference_id', 'zone_id', 'name', 'retired_on']);
        $this->districts = collect();
        $this->zones = Zone::query()->orderBy('sort')->orderBy('id')->get(['id', 'code', 'name', 'type', 'sort']);
        $this->quarters = Period::query()->where('cycle', 'quarterly')
            ->orderByDesc('year')->orderByDesc('number')->get();
        $this->today = ConferenceClock::today((int) $user->conference_id);
        foreach (self::FIGURES as $figure) {
            // L313.6: a money figure may come from the weekly totals instead of a form field.
            $treasury = FigureSources::treasury($figure);
            $formKey = $treasury === null ? FigureSources::form($figure) : null;
            $this->figures[$figure] = [
                'form' => $formKey !== null ? $this->formByKey($formKey) : null,
                'field' => $treasury === null ? FigureSources::field($figure) : null,
                'row' => $treasury === null ? FigureSources::row($figure) : null,
                'treasury' => $treasury,
            ];
        }
    }

    /** @return array{form: ?Form, field: ?string, row: ?string, treasury: ?array} row null: a scalar field (L55) */
    private function figure(string $figure): array
    {
        return $this->figures[$figure];
    }

    /** The figure's treasury source (L313.6), or null when it reads a form field. */
    private function treasury(string $figure): ?array
    {
        return $this->figures[$figure]['treasury'] ?? null;
    }

    /** Whether the figure has a value per church (L223.3): the weekly totals always do. */
    private function perChurch(string $figure): bool
    {
        return $this->treasury($figure) !== null || FigureSources::perChurch($figure, (int) $this->user->conference_id);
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

    /** "form_id|field_key|row_key" of a figure's totals (null: no source); the church set leaves the row out. */
    private function sourceKey(string $set, string $figure): ?string
    {
        if ($this->treasury($figure) !== null) {
            return self::TREASURY.$figure;
        }
        $form = $this->figureForm($figure);
        if ($form === null) {
            return null;
        }
        $source = $this->figure($figure);

        return $set === 'church' ? $form->id.'|'.$source['field'] : $form->id.'|'.$source['field'].'|'.$source['row'];
    }

    /**
     * @param  string  $locale  the language of the labels (D41)
     * @param  array{month?: ?string, range?: ?string, ranges?: array<string, string>, trend_range?: ?string}  $options
     * @return array<string, mixed>
     */
    public static function build(User $user, ?Period $period = null, ?int $zoneFilter = null, ?string $scope = null, string $locale = 'en', array $options = []): array
    {
        return $user->withPostingMemo(fn () => (new self($user))->run($period, $zoneFilter, $scope, $locale, $options));
    }

    /** @return array<string, mixed> */
    private function run(?Period $period, ?int $zoneFilter, ?string $scope, string $locale, array $options): array
    {
        $this->locale = $locale;
        $view = $this->roleView($scope);
        $range = $options['range'] ?? 'ytd';
        $ranges = array_intersect_key($options['ranges'] ?? [], self::KPIS);
        $trendRange = $options['trend_range'] ?? '4q';
        $month = $options['month'] ?? null;
        $this->fiscalYear = $options['year'] ?? null;
        if ($range === 'year' && $month === null && $period === null) {
            // L230.4: a fiscal year anchors on the current month while it runs, else on its last month.
            $month = $this->yearWindow($this->fiscalYear ?? $this->fiscalYearOf($this->today))['m']->format('Y-m');
        }
        $period = $this->anchor($period, $month);
        $this->fiscalYear ??= $this->fiscalYearOf($this->month->toDateString());

        $this->placeOn($period?->starts_on->toDateString() ?? $this->today);
        $districtIds = $this->districtScope($view);
        $zoneIds = $this->zoneScope($view);
        if (in_array($view, ['conference', 'department'], true) && $zoneFilter !== null) {
            $districtIds = $this->districts->whereIn('id', $districtIds)->where('zone_id', $zoneFilter)->pluck('id')->values();
            $zoneIds = collect([$zoneFilter]);
        }
        $conference = $view === 'conference';
        if ($conference) {
            // L222.1: the officer's place; a district or a church counts the one district (reports
            // belong to a district before phase 11), the church's own rows give its figures.
            $districtFilter = $options['district'] ?? null;
            $churchFilter = $districtFilter !== null ? ($options['church'] ?? null) : null;
            $this->place = [
                'level' => $churchFilter !== null ? 'church' : ($districtFilter !== null ? 'district' : ($zoneFilter !== null ? 'zone' : 'conference')),
                'zone' => $zoneFilter, 'district' => $districtFilter, 'church' => $churchFilter,
            ];
            if ($districtFilter !== null) {
                $districtIds = collect([(int) $districtFilter]);
                $zoneIds = collect();
            }
        }
        $level = $this->place['level'];
        $set = $level === 'church' ? 'church' : 'district';
        $entities = $level === 'church' ? collect([(int) $this->place['church']]) : $districtIds;
        $forms = $this->relevantForms($view);
        // L198: on the department view a conference figure shows only from a form the caller may see.
        $sees = fn (string $figure) => $view !== 'department' || $this->seesFigure($figure);
        $six = $period ? $this->quartersThrough($period, 6) : collect();
        $trendQuarters = $period ? $this->trendQuarters($trendRange, $period) : collect();
        $window = $this->window($range);
        $wide = in_array($view, ['zone', 'department'], true) && $period !== null;
        $districtLike = in_array($view, ['district', 'zone'], true);

        // Every window this response reads: each KPI card's and the one before it, the extra cards',
        // the six charted quarters and the dashboard quarter. The figures are read once over all of them.
        $kpiWindows = [];
        foreach (array_keys(self::KPIS) as $key) {
            $w = $this->window($ranges[$key] ?? $range);
            $kpiWindows[$key] = [$w, $this->previousWindow($w)];
        }
        $spans = collect($kpiWindows)->flatten(1)->push($window)
            ->map(fn (array $w) => [$w['from'], $w['to']])
            ->merge($six->map(fn (Period $q) => [$q->starts_on->toDateString(), $q->ends_on->toDateString()]))
            ->when($period !== null, fn ($c) => $c->push([$period->starts_on->toDateString(), $period->ends_on->toDateString()]));
        $from = $spans->min(fn ($s) => $s[0]);
        $to = $spans->max(fn ($s) => $s[1]);
        $this->loadSeries($districtIds, $from, $to);
        if ($view === 'district') {
            $this->loadChurchSeries($districtIds, $from, $to);
        } elseif ($conference && in_array($level, ['district', 'church'], true)) {
            // L229.2: one district's church rows (one church's at the church level).
            $this->loadChurchSeries($districtIds, $from, $to, self::FIGURES, $this->place['church']);
        }

        $kpis = array_values(array_filter($this->kpis($view, $kpiWindows, $districtIds, $zoneIds, $forms, $six, $set, $entities),
            fn (array $card) => match ($card['key']) {
                'membership' => $sees('membership'), 'baptisms' => $sees('baptisms'), 'tithe' => $sees('tithe_received'), default => true,
            }));
        $trend = $period && ($sees('membership') || $sees('baptisms')) ? array_map(fn (array $q) => [
            ...$q, 'membership' => $sees('membership') ? $q['membership'] : null, 'baptisms' => $sees('baptisms') ? $q['baptisms'] : null,
        ], $this->trend($set, $entities, $trendQuarters)) : null;
        $department = $view === 'department';
        // L223.2: the conference view's bars follow the place and the window.
        $bars = $conference && $period !== null ? $this->placeBars($level, $districtIds, $window) : [];

        return array_filter([
            'role_view' => $view,
            'context' => $this->context($view, $period, $zoneFilter, $range, $window, $trendRange),
            // L198, D23, D52, L211.3: a department that neither owns nor receives a readable form.
            'empty' => $department ? $forms->isEmpty() : null,
            'period_summaries' => $this->periodSummaries($forms, $districtIds, $zoneIds),
            'kpis' => $kpis,
            'membership_trend' => $sees('membership') ? ($set === 'church' ? $this->churchMembershipTrend($entities) : $this->membershipTrend($districtIds)) : null,
            'trend' => $trend,
            'submission_status' => $period === null ? null : match ($view) {
                'conference' => $this->submissionStatus($districtIds, $period, $six),
                'department' => $this->multiFormStatus($forms, $this->quarterWindow($period), $period->label, $districtIds, $zoneIds, $six, true, ['district', 'zone']),
                // L171: the district's and the zone's donut follow the range.
                'district' => $this->multiFormStatus($this->publishedForms(), $window, $period->label, $districtIds, collect(), $six, false, ['district']),
                'zone' => $this->multiFormStatus($this->publishedForms(), $window, $period->label, $districtIds, $zoneIds, $six, true, ['district', 'zone']),
                default => null,
            },
            'tithe_by_zone' => $conference ? ($bars['tithe_by_zone'] ?? null) : ($wide && $sees('tithe_received') ? $this->titheByZone($districtIds, $period) : null),
            'membership_by_zone' => $conference ? ($bars['membership_by_zone'] ?? null) : ($wide && $sees('membership') ? $this->membershipByZone($districtIds, $period) : null),
            'tithe_by_church' => $conference ? ($bars['tithe_by_church'] ?? null) : ($view === 'district' && $period ? $this->titheByChurch($districtIds, $period) : null),
            'membership_by_church' => $conference ? ($bars['membership_by_church'] ?? null) : ($view === 'district' && $period ? $this->membershipByChurch($districtIds, $period) : null),
            // L177: the zone (or station) view, per district; it never offers filling.
            'tithe_by_district' => $conference ? ($bars['tithe_by_district'] ?? null) : ($view === 'zone' && $period ? $this->titheByDistrict($districtIds, $period) : null),
            'membership_by_district' => $conference ? ($bars['membership_by_district'] ?? null) : ($view === 'zone' && $period ? $this->membershipByDistrict($districtIds, $period) : null),
            'district_status' => $view === 'zone' && $period ? $this->districtStatus($districtIds) : null,
            // L223.5: the conference view no longer lists the districts; the zone view keeps them.
            'districts' => $view === 'zone' ? $this->districtBreakdown($forms, $districtIds) : null,
            'home_stats' => $department ? $this->homeStats($this->ownedForms(), $districtIds, $zoneIds, $period, $locale) : null,
            'latest' => $department ? $this->latest() : null,
            'extra' => $districtLike ? $this->extra($view, $districtIds, $window) : null,
            // District scope only: pastors see their own district and its churches, nothing else.
        ], fn ($v) => $v !== null);
    }

    /**
     * The dashboard quarter and the anchor month (contract "Phase 6", GET /dashboard): the month
     * defaults to the current one when the quarter is absent or current, else the quarter's last
     * month; the quarter defaults to the one holding the month.
     */
    private function anchor(?Period $period, ?string $month): ?Period
    {
        $current = $this->currentQuarterPeriod();
        $m = $month !== null ? CarbonImmutable::createFromFormat('!Y-m', $month) : null;
        if ($period === null) {
            $period = $m !== null ? $this->quarterHolding($m) : $current;
        }
        if ($m === null) {
            $m = $period === null || ($current !== null && $period->id === $current->id)
                ? CarbonImmutable::parse($this->today)
                : CarbonImmutable::parse($period->ends_on->toDateString());
        }
        $this->month = $m->startOfMonth();

        return $period;
    }

    /** The quarterly period holding a day, or null when none is stored. */
    private function quarterHolding(CarbonImmutable $day): ?Period
    {
        $date = $day->toDateString();

        return $this->quarters->first(fn (Period $q) => $q->starts_on->toDateString() <= $date && $q->ends_on->toDateString() >= $date);
    }

    /**
     * A range's window around a month: `month` the month, `quarter` the quarterly period holding it,
     * `ytd` the fiscal year's first day to the month's last day. `m` is the month, `q` its quarter.
     *
     * @return array{range: string, from: string, to: string, m: CarbonImmutable, q: ?Period}
     */
    private function window(string $range, ?CarbonImmutable $month = null): array
    {
        if ($range === 'year') {
            return $this->yearWindow($this->fiscalYear ?? $this->fiscalYearOf(($month ?? $this->month)->toDateString()));
        }
        $m = ($month ?? $this->month)->startOfMonth();
        $q = $this->quarterHolding($m);
        $monthEnd = $m->endOfMonth()->toDateString();
        if ($range === 'month') {
            return ['range' => 'month', 'from' => $m->toDateString(), 'to' => $monthEnd, 'm' => $m, 'q' => $q];
        }
        if ($range === 'quarter') {
            // A month with no stored quarter falls back to its calendar quarter.
            $start = $m->month(intdiv($m->month - 1, 3) * 3 + 1);

            return ['range' => 'quarter', 'from' => $q?->starts_on->toDateString() ?? $start->toDateString(),
                'to' => $q?->ends_on->toDateString() ?? $start->addMonths(2)->endOfMonth()->toDateString(), 'm' => $m, 'q' => $q];
        }

        return ['range' => 'ytd', 'from' => FiscalCalendar::yearStart($m->toDateString(), (int) $this->user->conference_id)->toDateString(),
            'to' => $monthEnd, 'm' => $m, 'q' => $q];
    }

    /**
     * A fiscal year's window (L230.4): a year that has ended counts whole, the current one from its
     * first day to the end of the current month (so far), a later one whole. `m` is the anchor
     * month: the current month while the year runs, else the year's last month.
     *
     * @return array{range: string, from: string, to: string, m: CarbonImmutable, q: ?Period}
     */
    private function yearWindow(int $fiscalYear): array
    {
        [$start, $end] = $this->fiscalYearSpan($fiscalYear);
        $running = $start->toDateString() <= $this->today && $this->today <= $end->toDateString();
        $m = ($running ? CarbonImmutable::parse($this->today) : $end)->startOfMonth();

        return ['range' => 'year', 'from' => $start->toDateString(), 'to' => $running ? $m->endOfMonth()->toDateString() : $end->toDateString(),
            'm' => $m, 'q' => $this->quarterHolding($m)];
    }

    /** The fiscal year holding a day, named by the year of its first month. */
    private function fiscalYearOf(string $day): int
    {
        return FiscalCalendar::yearStart($day, (int) $this->user->conference_id)->year;
    }

    /**
     * [first day, last day] of the fiscal year named $fiscalYear: the one holding 31 December of
     * that year, which always starts in it (the start month is 1, 4, 7 or 10).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function fiscalYearSpan(int $fiscalYear): array
    {
        $conferenceId = (int) $this->user->conference_id;
        $start = FiscalCalendar::yearStart(sprintf('%04d-12-31', $fiscalYear), $conferenceId);

        return $this->memo['fiscal'][$fiscalYear] ??= [$start, FiscalCalendar::yearEnd($start, $conferenceId)];
    }

    /** The dashboard quarter as a `quarter` window (the conference and department donuts). */
    private function quarterWindow(Period $period): array
    {
        return ['range' => 'quarter', 'from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString(),
            'm' => CarbonImmutable::parse($period->ends_on->toDateString())->startOfMonth(), 'q' => $period];
    }

    /** The window before: the previous month, the previous quarter, the same span of the previous fiscal year. */
    private function previousWindow(array $w): array
    {
        if ($w['range'] === 'month') {
            return $this->window('month', $w['m']->subMonthNoOverflow());
        }
        if ($w['range'] === 'quarter') {
            $before = $w['q'] !== null ? $this->quarterBefore($w['q']) : null;
            $start = $before !== null ? CarbonImmutable::parse($before->starts_on->toDateString()) : CarbonImmutable::parse($w['from'])->subMonthsNoOverflow(3);

            return $this->window('quarter', $start);
        }
        $conferenceId = (int) $this->user->conference_id;
        $dayBefore = CarbonImmutable::parse($w['from'])->subDay();
        $start = FiscalCalendar::yearStart($dayBefore->toDateString(), $conferenceId);
        $end = $w['m']->subYearNoOverflow()->endOfMonth();
        $end = $end->lt($dayBefore) ? $end : $dayBefore;
        $m = $end->startOfMonth();

        // `ytd` and `year` alike: the same span of the fiscal year before (a whole year: the whole year before).
        return ['range' => $w['range'], 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'm' => $m, 'q' => $this->quarterHolding($m)];
    }

    /** The dates a quarterly figure covers in a window: the month's quarter for `month`, else the window. */
    private static function quarterSpan(array $w): array
    {
        if (in_array($w['range'], self::YEAR_RANGES, true) || $w['q'] === null) {
            return [$w['from'], $w['to']];
        }

        return [$w['q']->starts_on->toDateString(), $w['q']->ends_on->toDateString()];
    }

    /** The day a window's "latest membership" is read on: the end of the month's quarter (L169), else the window's end. */
    private static function membershipDay(array $w): string
    {
        return $w['q']?->ends_on->toDateString() ?? $w['to'];
    }

    private function asOf(array $w): string
    {
        return $w['to'] < $this->today ? $w['to'] : $this->today;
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
        $end = $period?->ends_on->toDateString();
        $anchor = $end !== null && $end < $this->today ? $end : $this->today;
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
        // L198: a director who is also a pastor or a zone leader chooses "My department".
        if ($scope === 'department' && in_array('department', $this->views(), true)) {
            return 'department';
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

    /** @return list<string> the caller's views (viewsFor) */
    private function views(): array
    {
        return self::viewsFor($this->user);
    }

    /**
     * The views a user may switch between, in order: district, zone, department; officers have the
     * conference view, a delegate with none of these the delegated one. The one rule behind the
     * dashboard's `context.views` (L198) and `/me`'s `views` (L204). Reads only the user's
     * permissions and current postings (inside withPostingMemo(), the postings are one query).
     *
     * @return list<string>
     */
    public static function viewsFor(User $user): array
    {
        if ($user->hasPermissionTo('reports.view.all')) {
            return ['conference'];
        }
        $views = [];
        if ($user->hasPermissionTo('reports.view.district') && $user->hasActivePastorate()) {
            $views[] = 'district';
        }
        if ($user->currentZoneIds()->isNotEmpty()) {
            $views[] = 'zone';
        }
        if ($user->hasPermissionTo('reports.view.seen_by') && $user->currentUnitIds()->isNotEmpty()) {
            $views[] = 'department';
        }
        if ($views === [] && $user->hasPermissionTo('reports.view.district')) {
            $views[] = 'district';
        }

        return $views === [] ? [$user->hasPermissionTo('reports.view.seen_by') ? 'department' : 'delegated'] : $views;
    }

    /** The readable published forms the caller's units own (D41: their Home statistics; L198: `empty`). */
    private function ownedForms(): Collection
    {
        return $this->memo['owned'] ??= $this->publishedForms()
            ->whereIn('department_id', $this->user->currentUnitIds())
            ->filter(fn (Form $f) => $f->current_version_id !== null)->values();
    }

    /**
     * May the caller see the form a figure comes from (L198)? Its source form is owned by, sent to
     * or ticked for one of the caller's units (D27).
     */
    private function seesFigure(string $figure): bool
    {
        if ($this->treasury($figure) !== null) {
            // B16: a figure from the weekly totals is seen with a weekly treasury form.
            $units = $this->user->currentUnitIds();

            return $this->forms->contains(function (Form $f) use ($units) {
                if ($f->filler !== 'treasury' || $f->cycle !== 'weekly' || $f->current_version_id === null) {
                    return false;
                }
                $f->loadMissing('audiences');

                return RecipientResolver::viewerUnitIds($f)->intersect($units)->isNotEmpty();
            });
        }
        $form = $this->figure($figure)['form'];
        if ($form === null) {
            return false;
        }
        $form->loadMissing('audiences');

        return RecipientResolver::viewerUnitIds($form)->intersect($this->user->currentUnitIds())->isNotEmpty();
    }

    /**
     * The five latest sent reports of the caller's own units' forms (L198, L199 `unit=mine`), within
     * the caller's view, newest first: one query.
     *
     * @return list<array<string, mixed>>
     */
    private function latest(): array
    {
        $forms = RecipientResolver::visibleFormIdsQuery($this->user);

        return $forms === null ? [] : LatestReports::ofForms($this->user, $forms);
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
                ->intersect(StructureTimeline::listedZoneIds($this->memo['on'] ?? $this->today, (int) $this->user->conference_id))->values(),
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

    /** Departmental dashboards cover the forms their units own or receive (L198, D68: any section). */
    private function relevantForms(string $view): Collection
    {
        $forms = $this->publishedForms();
        if ($view === 'department') {
            $units = $this->user->currentUnitIds();
            $forms->load('audiences');
            $forms = $forms->filter(fn (Form $f) => $units->contains((int) $f->department_id)
                || RecipientResolver::recipientUnitIds($f)->intersect($units)->isNotEmpty());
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

    /** Selector data for the header chips: the chosen period, month, range and zone plus the pickable options. */
    private function context(string $view, ?Period $period, ?int $zoneFilter, string $range, array $window, string $trendRange): array
    {
        $zone = null;
        if (in_array($view, ['conference', 'department'], true) && $zoneFilter !== null) {
            $zone = $this->zones->firstWhere('id', $zoneFilter);
        }
        if ($view === 'zone') {
            // The zone or station the caller leads (the first by sort when they lead several).
            $zone = $this->zones->whereIn('id', $this->user->currentZoneIds())->first();
        }
        $zoneRow = fn (Zone $z) => ['id' => $z->id, 'code' => $z->code, 'name' => $z->name, 'type' => $z->type];
        $conference = $view === 'conference';
        $place = $conference ? [
            // L222.4: the place of the conference view, zone › district › church.
            'level' => $this->place['level'],
            'district' => $this->place['district'] !== null ? ['id' => (int) $this->place['district'],
                'name' => $this->districtModels->firstWhere('id', (int) $this->place['district'])?->name] : null,
            'church' => $this->place['church'] !== null ? ['id' => (int) $this->place['church'], 'name' => $this->churchName((int) $this->place['church'])] : null,
        ] : [];

        return [
            ...$place,
            // L230.4: the fiscal year of the window, the fiscal years with data and that year's quarters.
            'year' => $this->fiscalYear,
            'years' => $this->fiscalYears(),
            'quarters' => $this->fiscalQuarters((int) $this->fiscalYear),
            'period' => $period ? ['id' => $period->id, 'label' => $period->label] : null,
            'zone' => $zone ? $zoneRow($zone) : null,
            'periods' => $this->quarters
                ->filter(fn (Period $p) => $p->starts_on->toDateString() <= $this->today)
                ->take(8)
                ->map(fn (Period $p) => ['id' => $p->id, 'label' => $p->label])
                ->values()->all(),
            'zones' => in_array($view, ['conference', 'department'], true)
                ? $this->zones->map($zoneRow)->values()->all()
                : [],
            'range' => $range,
            'month' => $this->month->format('Y-m'),
            'window' => ['from' => $window['from'], 'to' => $window['to']],
            'trend_range' => $trendRange,
            'trend_years' => $this->trendYears(),
            'views' => $this->views(),
        ];
    }

    /**
     * The fiscal years with a sent report in the conference, and the current one always, newest
     * first (L230.4). The label is the year when the fiscal year starts in January, else its span
     * (L222.5). One query.
     *
     * @return list<array{year: int, label: string, starts_on: string, ends_on: string}>
     */
    private function fiscalYears(): array
    {
        $years = [$this->fiscalYearOf($this->today) => true];
        // Over the periods (a few per month), each probed on the submissions' period index.
        $months = Period::query()
            ->whereExists(Submission::query()->selectRaw('1')
                ->whereColumn('submissions.period_id', 'periods.id')->where('submissions.status', 'submitted'))
            ->selectRaw('year(periods.starts_on) as y, month(periods.starts_on) as m')->distinct()->toBase()->get();
        foreach ($months as $row) {
            $years[$this->fiscalYearOf(sprintf('%04d-%02d-01', (int) $row->y, (int) $row->m))] = true;
        }
        $years = array_keys($years);
        rsort($years);

        return array_map(function (int $year) {
            [$start, $end] = $this->fiscalYearSpan($year);

            return [
                'year' => $year,
                'label' => $start->month === 1 && $end->toDateString() === $start->endOfYear()->toDateString()
                    ? (string) $year : $start->format('M Y').' – '.$end->format('M Y'),
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
            ];
        }, $years);
    }

    /**
     * The quarterly periods of a fiscal year that have started, oldest first (L230.4).
     *
     * @return list<array{id: int, label: string, starts_on: string, ends_on: string}>
     */
    private function fiscalQuarters(int $fiscalYear): array
    {
        [$start, $end] = $this->fiscalYearSpan($fiscalYear);
        [$from, $to] = [$start->toDateString(), $end->toDateString()];

        return $this->quarters
            ->filter(fn (Period $p) => $p->starts_on->toDateString() >= $from && $p->starts_on->toDateString() <= $to
                && $p->starts_on->toDateString() <= $this->today)
            ->sortBy(fn (Period $p) => $p->starts_on->toDateString())
            ->map(fn (Period $p) => ['id' => $p->id, 'label' => $p->label, 'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString()])
            ->values()->all();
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

    /** The quarters the trend draws (L170): the last 4 or 8 through the dashboard quarter, or one year's. */
    private function trendQuarters(string $trendRange, Period $period): Collection
    {
        if (str_starts_with($trendRange, 'year:')) {
            $year = (int) substr($trendRange, 5);

            return $this->quarters->filter(fn (Period $p) => (int) $p->year === $year)
                ->sortBy([['year', 'asc'], ['number', 'asc']])->values();
        }

        return $this->quartersThrough($period, $trendRange === '8q' ? 8 : 4);
    }

    /** The quarterly period immediately before $period (by year/number order). */
    private function quarterBefore(Period $period): ?Period
    {
        return $this->quarters->first(fn (Period $p) => $p->year < $period->year
            || ($p->year == $period->year && $p->number < $period->number));
    }

    private function currentQuarterPeriod(): ?Period
    {
        return $this->quarters->first(fn (Period $p) => $p->starts_on->toDateString() <= $this->today);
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
        $districtSet = $districtIds->map(fn ($id) => (int) $id)->flip();
        $zoneSet = $zoneIds->map(fn ($id) => (int) $id)->flip();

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
            ->toBase()->get(['form_id', 'district_id', 'zone_id', 'is_late'])
            ->groupBy('form_id');

        $rows = [];
        foreach ($wanted as [$form, $period, $isDistrict, $expected]) {
            $sent = $counts->get($form->id, collect());
            $submitted = $sent->count();
            $late = $sent->filter(fn ($r) => (bool) $r->is_late)->count();
            $dueOn = $form->dueOn($period);
            $pastDue = $form->pastDue($period);
            $waived = 0;
            if (! ReportingStart::expects($period, (int) $this->user->conference_id)) {
                // L215.2: a period before reporting started expects only the reports sent for it.
                [$expected, $pastDue] = [$submitted, false];
            } else {
                // L230.1: a waived subject with no sent report is neither expected nor overdue.
                $sentIds = $sent->map(fn ($r) => (int) ($isDistrict ? $r->district_id : $r->zone_id))->flip();
                foreach ($this->waivedSubjects($form->id, $period->id, ! $isDistrict) as $subjectId) {
                    if (isset(($isDistrict ? $districtSet : $zoneSet)[$subjectId]) && ! isset($sentIds[$subjectId])) {
                        $waived++;
                    }
                }
                $expected -= $waived;
            }

            $rows[] = [
                'form_key' => $form->key,
                'form_title' => $form->name,
                'display_name' => $form->displayName(),
                'period_label' => $period->label,
                'due_on' => $dueOn->toDateString(),
                'expected' => $expected,
                'submitted' => $submitted,
                'late' => $late,
                'overdue' => $pastDue ? max(0, $expected - $submitted) : 0,
                'waived' => $waived,
            ];
        }

        return $rows;
    }

    /**
     * The live waivers of district and zone subjects (D64), by "form|period|level" => subject ids:
     * one query per build (L230.1: a waived subject is neither expected nor missing).
     *
     * @return array<string, list<int>>
     */
    private function waivers(): array
    {
        if (! isset($this->memo['waivers'])) {
            $out = [];
            foreach (PeriodWaiver::query()->whereIn('subject_type', ['district', 'zone'])
                ->toBase()->get(['form_id', 'period_id', 'subject_type', 'district_id', 'zone_id']) as $w) {
                $zone = $w->subject_type === 'zone';
                $id = $zone ? $w->zone_id : $w->district_id;
                if ($id !== null) {
                    $out[$w->form_id.'|'.$w->period_id.'|'.($zone ? 'zone' : 'district')][] = (int) $id;
                }
            }
            $this->memo['waivers'] = $out;
        }

        return $this->memo['waivers'];
    }

    /** @return list<int> the waived subjects of a form's period at one level */
    private function waivedSubjects(int $formId, int $periodId, bool $zone): array
    {
        return $this->waivers()[$formId.'|'.$periodId.'|'.($zone ? 'zone' : 'district')] ?? [];
    }

    private function isWaived(int $formId, int $periodId, bool $zone, int $subjectId): bool
    {
        return in_array($subjectId, $this->waivedSubjects($formId, $periodId, $zone), true);
    }

    /* ----------------------------------------------------------------------------------------
     * Figure series: read once, then summed in memory for every card, chart and bar.
     * ------------------------------------------------------------------------------------- */

    /**
     * The totals rows of every figure for the districts in scope, from sent reports only: the
     * history figures over every period, the others over the periods starting in [$from, $to].
     */
    private function loadSeries(Collection $districtIds, string $from, string $to): void
    {
        $sources = [];
        $weekly = [];
        foreach (self::FIGURES as $figure) {
            $key = $this->sourceKey('district', $figure);
            if ($key !== null && $this->treasury($figure) !== null) {
                $weekly[] = $figure;
            } elseif ($key !== null) {
                $sources[$key] = ($sources[$key] ?? false) || in_array($figure, self::HISTORY, true);
            }
        }
        $this->loadTreasury('district', $weekly, $districtIds, $from, $to);
        if ($sources === [] || $districtIds->isEmpty()) {
            return;
        }
        $rows = Metric::query()
            ->join('periods', 'periods.id', '=', 'metrics.period_id')
            ->whereIn('metrics.district_id', $districtIds)
            ->whereIn('metrics.submission_id', Submission::query()->where('status', 'submitted')->select('id'))
            ->where(function (Builder $q) use ($sources, $from, $to) {
                foreach ($sources as $key => $history) {
                    [$formId, $field, $row] = explode('|', $key, 3);
                    $q->orWhere(function (Builder $f) use ($formId, $field, $row, $history, $from, $to) {
                        self::whereRow($f->where('metrics.form_id', (int) $formId)->where('metrics.field_key', $field), 'metrics.row_key', $row === '' ? null : $row);
                        if (! $history) {
                            $f->whereBetween('periods.starts_on', [$from, $to]);
                        }
                    });
                }
            })
            ->selectRaw('metrics.district_id as entity, metrics.form_id, metrics.field_key, metrics.row_key, metrics.period_id, periods.year, periods.starts_on, periods.ends_on, periods.cycle, sum(metrics.value_num) as total')
            ->groupBy('metrics.district_id', 'metrics.form_id', 'metrics.field_key', 'metrics.row_key', 'metrics.period_id', 'periods.year', 'periods.starts_on', 'periods.ends_on', 'periods.cycle')
            ->toBase()->get();
        foreach ($rows as $r) {
            $this->series['district'][$r->form_id.'|'.$r->field_key.'|'.$r->row_key][(int) $r->entity][] = self::point($r);
        }
    }

    /**
     * The church rows (never the totals) of $figures for the districts' churches (the district view;
     * the conference view at a district or a church, L223), from sent reports; with $churchId only
     * that church's rows (read through the church_id index, L229.2). The history figures over every
     * period, the others over the periods starting in [$from, $to].
     *
     * @param  list<string>  $figures
     */
    private function loadChurchSeries(Collection $districtIds, string $from, string $to, array $figures = self::CHURCH_FIGURES, ?int $churchId = null): void
    {
        $sources = [];
        $weekly = [];
        foreach ($figures as $figure) {
            $key = $this->sourceKey('church', $figure);
            if ($key !== null && $this->treasury($figure) !== null) {
                $weekly[] = $figure;
            } elseif ($key !== null) {
                $sources[$key] = ($sources[$key] ?? false) || in_array($figure, self::HISTORY, true);
            }
        }
        $this->loadTreasury('church', $weekly, $districtIds, $from, $to, $churchId);
        if ($sources === [] || $districtIds->isEmpty()) {
            return;
        }
        $rows = Metric::query()
            ->join('periods', 'periods.id', '=', 'metrics.period_id')
            ->when($churchId !== null, fn (Builder $q) => $q->where('metrics.church_id', $churchId), fn (Builder $q) => $q->whereIn('metrics.district_id', $districtIds))
            ->whereNotNull('metrics.church_id')->where('metrics.row_key', '!=', FigureSources::TOTALS_ROW)
            ->whereIn('metrics.submission_id', Submission::query()->where('status', 'submitted')->select('id'))
            ->where(function (Builder $q) use ($sources, $from, $to) {
                foreach ($sources as $key => $history) {
                    [$formId, $field] = explode('|', $key, 2);
                    $q->orWhere(function (Builder $f) use ($formId, $field, $history, $from, $to) {
                        $f->where('metrics.form_id', (int) $formId)->where('metrics.field_key', $field);
                        if (! $history) {
                            $f->whereBetween('periods.starts_on', [$from, $to]);
                        }
                    });
                }
            })
            ->selectRaw('metrics.church_id as entity, metrics.form_id, metrics.field_key, metrics.period_id, periods.year, periods.starts_on, periods.ends_on, periods.cycle, sum(metrics.value_num) as total')
            ->groupBy('metrics.church_id', 'metrics.form_id', 'metrics.field_key', 'metrics.period_id', 'periods.year', 'periods.starts_on', 'periods.ends_on', 'periods.cycle')
            ->toBase()->get();
        foreach ($rows as $r) {
            $this->series['church'][$r->form_id.'|'.$r->field_key][(int) $r->entity][] = self::point($r);
        }
    }

    /**
     * L313.6, B16: the figures read from the treasurers' weekly reports, as monthly points per
     * district (`district` set) or per church (`church` set): the final week totals whose Sabbath
     * falls in the month, in the default currency, of the churches live on the month's first day
     * (L307.4). `_m1` to `_m3` keep the first, second or third month of each quarter. One grouped
     * query per distinct source; sums in DECIMAL with brick/math, never in floating point.
     *
     * @param  list<string>  $figures
     */
    private function loadTreasury(string $set, array $figures, Collection $districtIds, string $from, string $to, ?int $churchId = null): void
    {
        if ($figures === [] || $districtIds->isEmpty()) {
            return;
        }
        $live = Church::withTrashed()->whereNotNull('treasury_live_from')
            ->when($churchId !== null, fn ($q) => $q->whereKey($churchId))
            ->get(['id', 'treasury_live_from'])
            ->mapWithKeys(fn (Church $c) => [(int) $c->id => $c->treasury_live_from->toDateString()]);
        if ($live->isEmpty()) {
            return;
        }
        $first = CarbonImmutable::parse($from)->startOfMonth()->toDateString();
        $months = Period::query()->where('cycle', 'monthly')->whereBetween('starts_on', [$first, $to])->get(['id', 'year', 'starts_on'])
            ->keyBy(fn (Period $p) => $p->starts_on->format('Y-m'));
        $currency = TreasuryRollups::currency((int) $this->user->conference_id);
        $entity = $set === 'church' ? 'church_id' : 'district_id';
        $read = [];
        foreach ($figures as $figure) {
            $source = (array) $this->treasury($figure);
            $measure = (string) ($source['measure'] ?? 'total');
            $selector = TreasuryRollups::selectorOf($source);
            $column = match ($measure) {
                'remitted' => 'remitted',
                'local' => 'retained',
                default => 'amount',
            };
            $rows = $read[json_encode([$selector, $measure])] ??= (function () use ($selector, $measure, $column, $live, $currency, $districtIds, $churchId, $first, $to, $entity) {
                $query = TreasuryWeekTotal::query()->where('is_final', true)
                    ->whereIn('church_id', $live->keys()->all())
                    ->when($currency !== '', fn ($q) => $q->where('currency_code', $currency))
                    ->when($churchId === null, fn ($q) => $q->whereIn('district_id', $districtIds))
                    ->whereBetween('sabbath_on', [$first, $to]);
                TreasuryRollups::select($query, $selector, $measure);

                return $query->selectRaw("{$entity} as entity, church_id, date_format(sabbath_on, '%Y-%m') as ym, sum({$column}) as total")
                    ->groupBy($entity, 'church_id', 'ym')->toBase()->get();
            })();
            $k = preg_match('/_m([123])$/', $figure, $m) === 1 ? (int) $m[1] : null;
            $sums = [];
            foreach ($rows as $r) {
                $start = $r->ym.'-01';
                $month = (int) substr((string) $r->ym, 5, 2);
                if ($r->entity === null || ($live[(int) $r->church_id] ?? '9999-12-31') > $start || ($k !== null && ($month - 1) % 3 + 1 !== $k)) {
                    continue;
                }
                $sums[(int) $r->entity][$r->ym] = ($sums[(int) $r->entity][$r->ym] ?? BigDecimal::zero())->plus(BigDecimal::of((string) ($r->total ?? '0')));
            }
            foreach ($sums as $id => $byMonth) {
                ksort($byMonth);
                foreach ($byMonth as $ym => $sum) {
                    $start = CarbonImmutable::parse($ym.'-01');
                    $period = $months->get($ym);
                    $this->series[$set][self::TREASURY.$figure][$id][] = (object) [
                        'p' => (int) ($period?->id ?? 0),
                        'y' => (int) ($period?->year ?? $start->year),
                        's' => $start->toDateString(),
                        'e' => $start->endOfMonth()->toDateString(),
                        'c' => 'monthly',
                        'v' => (string) $sum->toScale(4, RoundingMode::HalfUp),
                    ];
                }
            }
        }
    }

    private static function point(object $r): object
    {
        return (object) [
            'p' => (int) $r->period_id,
            'y' => (int) $r->year,
            's' => substr((string) $r->starts_on, 0, 10),
            'e' => substr((string) $r->ends_on, 0, 10),
            'c' => (string) $r->cycle,
            'v' => $r->total === null ? null : (string) $r->total,
        ];
    }

    /** @return array<int, list<object>> entity => the figure's points (only the given entities, when given) */
    private function points(string $set, string $figure, ?iterable $entities = null): array
    {
        $key = $this->sourceKey($set, $figure);
        $all = $key === null ? [] : ($this->series[$set][$key] ?? []);
        if ($entities === null) {
            return $all;
        }
        $out = [];
        foreach ($entities as $id) {
            if (isset($all[(int) $id])) {
                $out[(int) $id] = $all[(int) $id];
            }
        }

        return $out;
    }

    /**
     * entity => the figure summed over the periods starting inside [$from, $to]; with $covering also
     * a longer period holding the whole window (a quarter for a month). Null when the figure has no source.
     *
     * @return ?array<int, string>
     */
    private function sumsIn(string $set, string $figure, string $from, string $to, ?iterable $entities = null, bool $covering = false): ?array
    {
        if ($this->sourceKey($set, $figure) === null) {
            return null;
        }
        $out = [];
        foreach ($this->points($set, $figure, $entities) as $id => $points) {
            $sum = null;
            foreach ($points as $pt) {
                if ($pt->v !== null && (($pt->s >= $from && $pt->s <= $to) || ($covering && $pt->s <= $from && $pt->e >= $to))) {
                    $sum = self::add($sum, $pt->v);
                }
            }
            if ($sum !== null) {
                $out[$id] = $sum;
            }
        }

        return $out;
    }

    /** @return array<int, string> entity => the value of the figure's latest period ending on or before $day */
    private function latestOn(string $set, string $figure, string $day, ?iterable $entities = null): array
    {
        $out = [];
        foreach ($this->points($set, $figure, $entities) as $id => $points) {
            $best = null;
            foreach ($points as $pt) {
                if ($pt->v !== null && $pt->e <= $day && ($best === null || [$pt->e, $pt->s] > [$best->e, $best->s])) {
                    $best = $pt;
                }
            }
            if ($best !== null) {
                $out[$id] = $best->v;
            }
        }

        return $out;
    }

    /** @return array<int, string> period id => the figure summed over the entities */
    private function byPeriod(string $set, string $figure, ?iterable $entities = null): array
    {
        $monthly = $this->treasury($figure) !== null;
        $out = [];
        foreach ($this->points($set, $figure, $entities) as $points) {
            foreach ($points as $pt) {
                // L313.6: a month of the weekly totals counts in the quarter holding it.
                $p = $monthly ? $this->quarterHolding(CarbonImmutable::parse($pt->s))?->id : $pt->p;
                if ($pt->v !== null && $p !== null) {
                    $out[$p] = self::add($out[$p] ?? null, $pt->v);
                }
            }
        }

        return $out;
    }

    /**
     * Tithe received or remitted ($base) over a window, per entity, by the KPI rule (contract
     * "Phase 6", kpis.tithe): `quarter` the month's quarter; `month` the month's detail column of the
     * quarter (`_m1` to `_m3`) when all three are configured, else the quarter; `ytd` the year's
     * periods before the quarter in full plus the quarter's months up to the month (detail), else the
     * quarter in full.
     *
     * @return array{0: ?array<int, string>, 1: ?string} [entity => sum, or null without a source; source_cycle]
     */
    private function titheIn(string $set, string $base, array $w, ?iterable $entities = null): array
    {
        if ($this->sourceKey($set, $base) === null) {
            return [null, null];
        }
        if ($this->treasury($base) !== null) {
            // L313.6: the weekly totals are monthly, so every range is the months inside its window.
            return [$this->sumsIn($set, $base, $w['from'], $w['to'], $entities), 'monthly'];
        }
        $q = $w['q'];
        if ($q === null) {
            return [$this->sumsIn($set, $base, $w['from'], $w['to'], $entities, $w['range'] === 'month'), 'quarterly'];
        }
        $qFrom = $q->starts_on->toDateString();
        $qTo = $q->ends_on->toDateString();
        $k = self::monthIndex($q, $w['m']);
        $detail = $k !== null && collect([1, 2, 3])->every(fn (int $i) => $this->sourceKey($set, "{$base}_m{$i}") !== null);
        if ($w['range'] === 'quarter') {
            return [$this->sumsIn($set, $base, $qFrom, $qTo, $entities), 'quarterly'];
        }
        if ($w['range'] === 'month') {
            return $detail
                ? [$this->sumsIn($set, "{$base}_m{$k}", $qFrom, $qTo, $entities), 'monthly']
                : [$this->sumsIn($set, $base, $w['from'], $w['to'], $entities, true), 'quarterly'];
        }
        $parts = $qFrom > $w['from']
            ? [$this->sumsIn($set, $base, $w['from'], CarbonImmutable::parse($qFrom)->subDay()->toDateString(), $entities)]
            : [];
        if ($detail) {
            // L193: the year so far starts on the fiscal start, which is always a quarter's first
            // month; months of the quarter before it are left out.
            $first = $qFrom < $w['from'] ? (self::monthIndex($q, CarbonImmutable::parse($w['from'])->startOfMonth()) ?? 1) : 1;
            foreach ($first <= $k ? range($first, $k) : [] as $i) {
                $parts[] = $this->sumsIn($set, "{$base}_m{$i}", $qFrom, $qTo, $entities);
            }
        } else {
            $parts[] = $this->sumsIn($set, $base, $qFrom, $qTo, $entities);
        }

        return [self::merge($parts), $detail ? 'monthly' : 'quarterly'];
    }

    /** The month's place in its quarter (1 to 3), or null when the month is outside it. */
    private static function monthIndex(Period $quarter, CarbonImmutable $month): ?int
    {
        $start = CarbonImmutable::parse($quarter->starts_on->toDateString());
        $k = ($month->year - $start->year) * 12 + $month->month - $start->month + 1;

        return $k >= 1 && $k <= 3 ? $k : null;
    }

    /** Decimal string sum; null + null is null. */
    private static function add(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return (string) BigDecimal::of($a)->plus($b);
    }

    /** @param  list<?array<int, string>>  $parts  @return array<int, string> entity-wise sums */
    private static function merge(array $parts): array
    {
        $out = [];
        foreach ($parts as $part) {
            foreach ($part ?? [] as $id => $v) {
                $out[$id] = self::add($out[$id] ?? null, $v);
            }
        }

        return $out;
    }

    /** The sum of an entity map, as a float; $empty when there is no source (null map). */
    private static function total(?array $sums, ?float $empty = 0.0): ?float
    {
        if ($sums === null) {
            return $empty;
        }
        $sum = null;
        foreach ($sums as $v) {
            $sum = self::add($sum, $v);
        }

        return $sum === null ? 0.0 : (float) $sum;
    }

    /** $a × $factor ÷ $b rounded to $places, null when $b is 0 or either is null. */
    private static function ratio(?float $a, ?float $b, int $places, float $factor = 1.0): ?float
    {
        if ($a === null || $b === null || $b == 0.0) {
            return null;
        }

        return round($a * $factor / $b, $places);
    }

    /* ----------------------------------------------------------------------------------------
     * KPI cards, trend and labels.
     * ------------------------------------------------------------------------------------- */

    /**
     * The four KPI cards (L169), each over its own range. The figures are read from $set (`district`
     * totals rows, or `church` rows at the conference view's church level, L223.3) for $entities.
     * On the conference view each card adds `place` and `available`, and the tithe card `target`.
     *
     * @param  array<string, array{0: array, 1: array}>  $windows  KPI key => [window, previous window]
     * @return list<array<string, mixed>>
     */
    private function kpis(string $view, array $windows, Collection $districtIds, Collection $zoneIds, Collection $forms, Collection $six, string $set = 'district', ?Collection $entities = null): array
    {
        $entities ??= $districtIds;
        $currency = Settings::instance()->get('money.default_currency');
        $reportZones = $view === 'district' ? collect() : $zoneIds;
        $reportForms = $forms->pluck('id');
        $reportSpans = collect($windows['reports_submitted'])->map(fn (array $w) => [$w['from'], $w['to']])
            ->merge($six->map(fn (Period $q) => [$q->starts_on->toDateString(), $q->ends_on->toDateString()]));
        $reports = $this->reportCounts($districtIds, $reportZones, $reportForms, $reportSpans->min(fn ($s) => $s[0]), $reportSpans->max(fn ($s) => $s[1]));
        $count = fn (string $from, string $to) => array_sum(array_filter($reports, fn ($e) => $e >= $from && $e <= $to, ARRAY_FILTER_USE_KEY));
        $conference = $view === 'conference';
        $available = fn (string $figure) => $set !== 'church' || $this->perChurch($figure);

        $out = [];
        foreach (self::KPIS as $key => [$label, $labelKey]) {
            [$w, $before] = $windows[$key];
            $figure = match ($key) {
                'membership' => 'membership', 'baptisms' => 'baptisms', 'tithe' => 'tithe_received', default => null,
            };
            $has = $figure === null || $available($figure);
            [$value, $previous, $unit, $cycle, $spark] = match (true) {
                ! $has => [null, null, $key === 'tithe' ? $currency : null, $key === 'tithe' ? null : 'quarterly', []],
                $key === 'membership' => [
                    self::total($this->latestOn($set, 'membership', self::membershipDay($w), $entities)),
                    self::total($this->latestOn($set, 'membership', in_array($w['range'], self::YEAR_RANGES, true)
                        // Year so far: against the membership at the end of the previous fiscal year.
                        ? CarbonImmutable::parse($w['from'])->subDay()->toDateString()
                        : self::membershipDay($before), $entities)),
                    null, 'quarterly', $this->spark($set, $entities, 'membership', $six),
                ],
                $key === 'baptisms' => [
                    self::total($this->sumsIn($set, 'baptisms', self::quarterSpan($w)[0], self::quarterSpan($w)[1], $entities)),
                    self::total($this->sumsIn($set, 'baptisms', self::quarterSpan($before)[0], self::quarterSpan($before)[1], $entities)),
                    null, 'quarterly', $this->spark($set, $entities, 'baptisms', $six),
                ],
                $key === 'tithe' => (function () use ($w, $before, $set, $entities, $currency, $six) {
                    [$now, $cycle] = $this->titheIn($set, 'tithe_received', $w, $entities);
                    [$then] = $this->titheIn($set, 'tithe_received', $before, $entities);

                    return [self::total($now, null), self::total($then, null), $currency, $cycle, $this->spark($set, $entities, 'tithe_received', $six)];
                })(),
                default => [
                    $count($w['from'], $w['to']),
                    $count($before['from'], $before['to']),
                    null, null,
                    $six->map(fn (Period $q) => $count($q->starts_on->toDateString(), $q->ends_on->toDateString()))->values()->all(),
                ],
            };
            $card = [
                'key' => $key,
                'label' => $this->label($labelKey, $label),
                'label_key' => $labelKey,
                'value' => $value,
                'previous' => $previous,
                'unit' => $unit,
                'spark' => $spark,
                'range' => $w['range'],
                'from' => $w['from'],
                'to' => $w['to'],
                'as_of' => $this->asOf($w),
                'source_cycle' => $cycle,
            ];
            if ($conference) {
                // L223.3: reports belong to a district before phase 11, so one church's card counts its district's.
                $card['place'] = $this->placeOf($key === 'reports_submitted' && $set === 'church' ? 'district' : $this->place['level']);
                $card['available'] = $has;
                if ($key === 'tithe') {
                    $card['target'] = $has && $available('tithe_target') ? $this->titheTarget($set, $entities, $w) : null;
                }
            }
            $out[] = $card;
        }

        return $out;
    }

    /** `{type, id, name}` of the conference view's place at a level (L223.1). */
    private function placeOf(string $level): array
    {
        return match ($level) {
            'church' => ['type' => 'church', 'id' => (int) $this->place['church'], 'name' => $this->churchName((int) $this->place['church'])],
            'district' => ['type' => 'district', 'id' => (int) $this->place['district'],
                'name' => $this->districtModels->firstWhere('id', (int) $this->place['district'])?->name],
            'zone' => ['type' => 'zone', 'id' => (int) $this->place['zone'], 'name' => $this->zones->firstWhere('id', (int) $this->place['zone'])?->name],
            default => ['type' => 'conference', 'id' => null, 'name' => null],
        };
    }

    private function churchName(int $churchId): ?string
    {
        return $this->memo['church_name'][$churchId] ??= Church::query()->whereKey($churchId)->value('name');
    }

    /**
     * Tithe received against the quarterly target (L223.4, Q43): the summed `tithe_target` of the
     * window's quarters (a month: its quarter) that have a target above 0, against the tithe received
     * in those quarters; null with no target set. The officer Home's tithe card and the district and
     * zone Homes' `extra.tithe_ratios` (L168) both read it (L234.6).
     *
     * @return array{amount: float, received: float, pct: ?float}|null
     */
    private function titheTarget(string $set, Collection $entities, array $w): ?array
    {
        [$from, $to] = self::quarterSpan($w);
        $target = null;
        $received = null;
        $receivedPoints = $this->points($set, 'tithe_received', $entities);
        $monthly = $this->treasury('tithe_received') !== null;
        foreach ($this->points($set, 'tithe_target', $entities) as $id => $points) {
            foreach ($points as $pt) {
                if ($pt->v === null || $pt->s < $from || $pt->s > $to || BigDecimal::of($pt->v)->isLessThanOrEqualTo(0)) {
                    continue;
                }
                $target = self::add($target, $pt->v);
                foreach ($receivedPoints[$id] ?? [] as $r) {
                    // L313.6: received from the weekly totals is monthly: the months inside the target's period.
                    $same = $monthly ? ($r->s >= $pt->s && $r->s <= $pt->e) : $r->p === $pt->p;
                    if ($same && $r->v !== null) {
                        $received = self::add($received, $r->v);
                    }
                }
            }
        }
        if ($target === null) {
            return null;
        }
        $amount = (float) $target;
        $got = (float) ($received ?? 0);

        return ['amount' => $amount, 'received' => $got, 'pct' => self::ratio($got, $amount, 1, 100.0)];
    }

    /**
     * Sent reports by their period's end day (`Y-m-d` => count), for the view's subjects: district
     * reports of the districts in scope and zone reports of the zones in scope (one query).
     *
     * @return array<string, int>
     */
    private function reportCounts(Collection $districtIds, Collection $zoneIds, Collection $formIds, string $from, string $to): array
    {
        if (($districtIds->isEmpty() && $zoneIds->isEmpty()) || $formIds->isEmpty()) {
            return [];
        }

        return Submission::query()
            ->join('periods', 'periods.id', '=', 'submissions.period_id')
            ->where('submissions.status', 'submitted')
            ->whereIn('submissions.form_id', $formIds)
            ->whereBetween('periods.ends_on', [$from, $to])
            ->where(function (Builder $q) use ($districtIds, $zoneIds) {
                if ($districtIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $d) => $d->where('submissions.subject_type', 'district')->whereIn('submissions.district_id', $districtIds));
                }
                if ($zoneIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $z) => $z->where('submissions.subject_type', 'zone')->whereIn('submissions.zone_id', $zoneIds));
                }
            })
            ->selectRaw('periods.ends_on as ends_on, count(*) as n')
            ->groupBy('periods.ends_on')
            ->toBase()->get()
            ->mapWithKeys(fn ($r) => [substr((string) $r->ends_on, 0, 10) => (int) $r->n])
            ->all();
    }

    /** A figure's totals in each of the six charted quarters (oldest first), from $set for $entities. */
    private function spark(string $set, Collection $entities, string $figure, Collection $six): array
    {
        if ($six->isEmpty()) {
            return [];
        }
        $sums = $this->byPeriod($set, $figure, $entities);

        return $six->map(fn (Period $p) => (float) ($sums[$p->id] ?? 0))->values()->all();
    }

    /** A label in the request's language: a saved app translation of its catalogue key, else English. */
    private function label(string $key, string $english): string
    {
        if ($this->locale === 'en') {
            return $english;
        }
        $this->memo['labels'] ??= Translation::withoutGlobalScope('conference')
            ->where('conference_id', $this->user->conference_id)->where('namespace', 'app')->where('locale', $this->locale)
            ->whereIn('key', [...array_column(self::KPIS, 1), self::OFFICERS_LABEL[1]])
            ->pluck('value', 'key')->all();
        $value = $this->memo['labels'][$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $english;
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

    /**
     * Membership and baptisms reported in each quarter of the trend range (L170), oldest first, from
     * $set for $entities; at the church level a figure with no church rows is null (L223.3).
     */
    private function trend(string $set, Collection $entities, Collection $quarters): array
    {
        $perChurch = fn (string $figure) => $set !== 'church' || FigureSources::perChurch($figure, (int) $this->user->conference_id);
        $membership = $perChurch('membership') ? $this->byPeriod($set, 'membership', $entities) : null;
        $baptisms = $perChurch('baptisms') ? $this->byPeriod($set, 'baptisms', $entities) : null;

        return $quarters->map(fn (Period $p) => [
            'period_id' => $p->id,
            'label' => $p->label,
            'year' => (int) $p->year,
            'number' => (int) $p->number,
            'membership' => $membership === null ? null : (float) ($membership[$p->id] ?? 0),
            'baptisms' => $baptisms === null ? null : (float) ($baptisms[$p->id] ?? 0),
        ])->values()->all();
    }

    /**
     * One church's membership for the last four stats periods with data, oldest first (the
     * conference view's church level, L223.3); empty when membership has no church rows.
     *
     * @return list<array{period_id: int, label: string, value: float}>
     */
    private function churchMembershipTrend(Collection $churchIds): array
    {
        if (! FigureSources::perChurch('membership', (int) $this->user->conference_id)) {
            return [];
        }
        $sums = collect($this->byPeriod('church', 'membership', $churchIds))->sortKeysDesc()->take(4);
        $periods = $this->quarters->whereIn('id', $sums->keys());
        if ($periods->count() !== $sums->count()) {
            $periods = Period::query()->whereIn('id', $sums->keys())->get();
        }

        return $periods->sortBy([['year', 'asc'], ['number', 'asc']])
            ->map(fn (Period $p) => ['period_id' => $p->id, 'label' => $p->label, 'value' => (float) ($sums[$p->id] ?? 0)])
            ->values()->all();
    }

    /** The years, newest first, with membership or baptisms figures in the view's scope (the trend menu). */
    private function trendYears(): array
    {
        $years = [];
        foreach (self::HISTORY as $figure) {
            foreach ($this->points('district', $figure) as $points) {
                foreach ($points as $pt) {
                    $years[$pt->y] = true;
                }
            }
        }
        $years = array_keys($years);
        rsort($years);

        return $years;
    }

    /* ----------------------------------------------------------------------------------------
     * Submission status (L171): sent, missing only once past due, not due yet apart.
     * ------------------------------------------------------------------------------------- */

    /** A form's department `{key, name}`, null for an officer's form (MyFormsList's rule). */
    private static function departmentOf(Form $form): ?array
    {
        return MyFormsList::departmentOf($form->department);
    }

    /** The donut-chip group of a form: its department, or the reserved `officers`. */
    private static function groupOf(Form $form): string
    {
        return (self::departmentOf($form) ?? ['key' => self::OFFICERS])['key'];
    }

    /**
     * `by_department` rows from per-form rows, by the departments' sort, the officers last; names
     * in the request's language (term `department.<key>`).
     *
     * @param  list<array{0: Form, 1: array<string, int>}>  $rows
     * @return list<array<string, mixed>>
     */
    private function byDepartment(array $rows): array
    {
        $groups = [];
        foreach ($rows as [$form, $counts]) {
            $key = self::groupOf($form);
            $groups[$key] ??= ['sort' => $key === self::OFFICERS ? PHP_INT_MAX : (int) ($form->department?->sort ?? 0), 'counts' => array_fill_keys(['expected', 'on_time', 'late', 'missing', 'not_due', 'waived'], 0)];
            foreach ($groups[$key]['counts'] as $k => $v) {
                $groups[$key]['counts'][$k] = $v + (int) ($counts[$k] ?? 0);
            }
        }
        uksort($groups, fn ($a, $b) => [$groups[$a]['sort'], $a] <=> [$groups[$b]['sort'], $b]);
        $conferenceId = (int) $this->user->conference_id;
        $out = [];
        foreach ($groups as $key => $group) {
            $out[] = ['key' => $key, 'name' => $key === self::OFFICERS
                ? $this->label(self::OFFICERS_LABEL[1], self::OFFICERS_LABEL[0])
                : Terms::get($conferenceId, "department.{$key}", $this->locale)] + $group['counts'];
        }

        return $out;
    }

    /** Is the report past its due date (end of the due day, conference time)? */
    private static function pastDue(Form $form, Period $period): bool
    {
        return $form->pastDue($period);
    }

    /**
     * Headline submission status of the conference view: the statistics report at the dashboard
     * quarter, headline counts plus a per-zone breakdown.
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
        $pastDue = self::pastDue($form, $period);
        $split = fn (int $unsent) => $pastDue ? [$unsent, 0] : [0, $unsent];
        // L215.2: a period before reporting started expects only the reports sent for it.
        $expects = ReportingStart::expects($period, (int) $this->user->conference_id);

        $zones = $this->zones->whereIn('id', $districts->keys());
        $onTime = 0;
        $late = 0;
        $waived = 0;
        $byZone = $zones->map(function (Zone $zone) use ($form, $period, $districts, $submitted, $split, $expects, &$onTime, &$late, &$waived) {
            $expected = $districts->get($zone->id, collect())->count();
            $zOnTime = 0;
            $zLate = 0;
            $zWaived = 0;
            foreach ($districts->get($zone->id, collect()) as $district) {
                if ($submitted->has($district->id)) {
                    $submitted[$district->id] ? $zLate++ : $zOnTime++;
                } elseif ($expects && $this->isWaived($form->id, $period->id, false, $district->id)) {
                    // L230.1: a waived district is neither expected nor missing.
                    $zWaived++;
                }
            }
            $onTime += $zOnTime;
            $late += $zLate;
            $waived += $zWaived;
            $expected = $expects ? $expected - $zWaived : $zOnTime + $zLate;
            [$missing, $notDue] = $split($expected - $zOnTime - $zLate);

            return [
                'zone_id' => $zone->id,
                'code' => $zone->code,
                'name' => $zone->name,
                'expected' => $expected,
                'on_time' => $zOnTime,
                'late' => $zLate,
                'missing' => $missing,
                'not_due' => $notDue,
                'waived' => $zWaived,
            ];
        })->values()->all();

        $expected = $expects ? $districtIds->count() - $waived : $onTime + $late;
        [$missing, $notDue] = $split($expected - $onTime - $late);
        $counts = ['expected' => $expected, 'on_time' => $onTime, 'late' => $late, 'missing' => $missing, 'not_due' => $notDue, 'waived' => $waived];
        $window = $this->quarterWindow($period);

        return [
            'form_key' => $form->key,
            'form_title' => $form->name,
            'display_name' => $form->displayName(),
            'period_label' => $period->label,
            'due_on' => $form->dueOn($period)->toDateString(),
            ...$counts,
            'range' => $window['range'],
            'from' => $window['from'],
            'to' => $window['to'],
            'by_zone' => $byZone,
            'by_department' => $this->byDepartment([[$form, $counts]]),
            'spark' => $this->submittedSpark($districtIds, $form->id, $six),
        ];
    }

    /** @return list<string> the cycles of the form: its row's, then its published versions' (D70) */
    private static function cyclesOf(Form $form): array
    {
        return collect([$form->cycle])
            ->merge($form->versions->whereNotNull('published_at')->pluck('cycle'))
            ->filter()->unique()->values()->all();
    }

    /**
     * Periods of $cycles ending inside the window or any charted quarter, read in one query (the
     * status and its spark filter them).
     */
    private function periodsEnding(Collection $cycles, array $w, Collection $six): Collection
    {
        $from = $six->map(fn (Period $q) => $q->starts_on->toDateString())->push($w['from'])->min();
        $to = $six->map(fn (Period $q) => $q->ends_on->toDateString())->push($w['to'])->max();

        return Period::query()->whereIn('cycle', $cycles)->whereBetween('ends_on', [$from, $to])->get();
    }

    /** $periods whose ends_on is inside $quarter's dates (inclusive). */
    private static function endingIn(Collection $periods, Period $quarter): Collection
    {
        $from = $quarter->starts_on->toDateString();
        $to = $quarter->ends_on->toDateString();

        return $periods->filter(fn (Period $p) => $p->ends_on->toDateString() >= $from && $p->ends_on->toDateString() <= $to);
    }

    /**
     * Submission status across a set of forms at once (department view: the owned forms over the
     * dashboard quarter; district and zone views: every readable form over the range window, L171).
     * For each form, every period of its cycles ending inside the window counts, at the subject level
     * of the version governing it ($levels: the levels counted); a zone-level period counts zones, a
     * district-level one districts. A period the form was not open for (L145), or that ends before
     * the form's first version applies (L201; one rule with the roster, L211.4), counts only the
     * reports sent for it. An unsent report is
     * `missing` once past its due date, else `not_due`.
     *
     * @param  list<string>  $levels
     */
    private function multiFormStatus(
        Collection $forms, array $w, string $periodLabel,
        Collection $districtIds, Collection $zoneIds, Collection $six, bool $withZones, array $levels,
    ): ?array {
        $forms = $forms->values();
        if ($forms->isEmpty()) {
            return null;
        }

        $districtZone = $this->districts->whereIn('id', $districtIds)->pluck('zone_id', 'id');
        $zoneRows = $this->zones->whereIn('id', $zoneIds)->keyBy('id');
        $periods = $this->periodsEnding($forms->flatMap(fn (Form $f) => self::cyclesOf($f))->unique()->values(), $w, $six);
        $inWindow = $periods->filter(fn (Period $p) => $p->ends_on->toDateString() >= $w['from'] && $p->ends_on->toDateString() <= $w['to']);
        $counted = []; // form id => list of [Period, is zone level, open]
        foreach ($forms as $form) {
            foreach (self::cyclesOf($form) as $cycle) {
                foreach ($inWindow->where('cycle', $cycle) as $p) {
                    // Another cycle of the form's versions counts only where a version of it governs.
                    if ($cycle !== $form->cycle && ! $form->appliesToPeriod($p)) {
                        continue;
                    }
                    $level = $form->subjectLevelFor($p);
                    if (! in_array($level, $levels, true)) {
                        continue;
                    }
                    $open = $form->countsAsOpen($p);
                    $counted[$form->id][] = [$p, $level === 'zone', $open];
                }
            }
        }

        // One query for every form's sent reports in the window, grouped in memory.
        $pairs = collect($counted)->flatMap(fn ($entries, $formId) => collect($entries)->map(fn ($e) => [$formId, $e[0]->id, $e[1]]));
        $zonePairs = $pairs->filter(fn ($p) => $p[2]);
        $districtPairs = $pairs->reject(fn ($p) => $p[2]);
        $subs = $pairs->isEmpty() ? collect() : Submission::query()
            ->whereIn('period_id', $pairs->pluck(1)->unique()->values())
            ->where('status', 'submitted')
            ->where(function (Builder $q) use ($zonePairs, $districtPairs, $zoneIds, $districtIds) {
                if ($zonePairs->isNotEmpty() && $zoneIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $z) => $z->where('subject_type', 'zone')
                        ->whereIn('form_id', $zonePairs->pluck(0)->unique()->values())->whereIn('zone_id', $zoneIds));
                }
                if ($districtPairs->isNotEmpty() && $districtIds->isNotEmpty()) {
                    $q->orWhere(fn (Builder $d) => $d->where('subject_type', 'district')
                        ->whereIn('form_id', $districtPairs->pluck(0)->unique()->values())->whereIn('district_id', $districtIds));
                }
            })
            ->get(['id', 'form_id', 'period_id', 'district_id', 'zone_id', 'subject_type', 'is_late'])
            ->groupBy(fn (Submission $s) => $s->form_id.'|'.$s->period_id);
        $this->memo['status'] = ['counted' => $counted, 'subs' => $subs];

        $zero = fn () => ['expected' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0, 'not_due' => 0, 'waived' => 0];
        $totals = $zero();
        $perZone = [];
        $byForm = [];
        $groupRows = [];
        $dueDates = collect();
        $formIds = collect();

        foreach ($forms as $form) {
            if (! isset($counted[$form->id])) {
                continue;
            }
            $formIds->push($form->id);
            $row = $zero();
            foreach ($counted[$form->id] as [$p, $isZone, $open]) {
                $dueDates->push($form->dueOn($p));
                $pastDue = self::pastDue($form, $p);
                $sent = $subs->get($form->id.'|'.$p->id, collect())->keyBy(fn (Submission $s) => $isZone ? (int) $s->zone_id : (int) $s->district_id);
                // Every subject owes one report this period, grouped under its zone (zone-level
                // periods owe one per zone; district ones one per district).
                foreach ($isZone ? $zoneIds : $districtIds as $subjectId) {
                    $s = $sent->get((int) $subjectId);
                    if ($s === null && ! $open) {
                        continue;
                    }
                    // L230.1: a waived subject with no sent report is counted apart, never expected.
                    $waived = $s === null && $this->isWaived($form->id, $p->id, $isZone, (int) $subjectId);
                    $state = $s !== null ? ($s->is_late ? 'late' : 'on_time') : ($waived ? 'waived' : ($pastDue ? 'missing' : 'not_due'));
                    $row['expected'] += $waived ? 0 : 1;
                    $row[$state]++;
                    if ($withZones) {
                        $zid = $isZone ? (int) $subjectId : ($districtZone[$subjectId] ?? null);
                        if ($zid !== null) {
                            $perZone[$zid] ??= $zero();
                            $perZone[$zid]['expected'] += $waived ? 0 : 1;
                            $perZone[$zid][$state]++;
                        }
                    }
                }
            }
            foreach ($row as $k => $v) {
                $totals[$k] += $v;
            }
            $byForm[] = ['form_key' => $form->key, 'form_title' => $form->name, 'display_name' => $form->displayName(), 'department' => self::departmentOf($form)] + $row;
            $groupRows[] = [$form, $row];
        }

        if ($byForm === []) {
            return null;
        }

        $byZone = $withZones
            ? $zoneRows->map(fn (Zone $z) => ['zone_id' => $z->id, 'code' => $z->code, 'name' => $z->name] + ($perZone[$z->id] ?? $zero()))
                ->values()->all()
            : [];

        $title = $this->statusTitle();

        return [
            'form_key' => null,
            'form_title' => $title,
            'display_name' => $title,
            'period_label' => $periodLabel,
            'due_on' => $dueDates->isNotEmpty() ? $dueDates->max()->toDateString() : $w['to'],
            ...$totals,
            'range' => $w['range'],
            'from' => $w['from'],
            'to' => $w['to'],
            'by_zone' => $byZone,
            'by_form' => $byForm,
            'by_department' => $this->byDepartment($groupRows),
            'spark' => $this->multiSpark($periods, $districtIds, $zoneIds, $formIds, $six),
        ];
    }

    /**
     * Which forms each district of the zone has sent (L177): per district, for each readable
     * district-level form, the latest started period of its cycles ending inside the window. A form
     * not open for that period with no report is left out. Read from the zone donut's counts.
     *
     * @return list<array<string, mixed>>
     */
    private function districtStatus(Collection $districtIds): array
    {
        ['counted' => $counted, 'subs' => $subs] = $this->memo['status'] ?? ['counted' => [], 'subs' => collect()];
        $latest = [];
        foreach ($counted as $formId => $entries) {
            $started = array_filter($entries, fn ($e) => ! $e[1] && $e[0]->starts_on->toDateString() <= $this->today);
            usort($started, fn ($a, $b) => [$b[0]->starts_on->toDateString(), $b[0]->ends_on->toDateString()] <=> [$a[0]->starts_on->toDateString(), $a[0]->ends_on->toDateString()]);
            if ($started !== []) {
                $latest[$formId] = $started[0];
            }
        }
        $ids = $districtIds->map(fn ($id) => (int) $id)->flip();
        // L193: a report's id only when this caller may open it (one query for the card).
        $sentIds = [];
        foreach ($latest as $formId => [$period]) {
            foreach ($subs->get($formId.'|'.$period->id, collect()) as $s) {
                $sentIds[] = $s->id;
            }
        }
        $openable = $sentIds === [] ? collect() : ReportScope::submissionsQuery($this->user)->whereIn('id', $sentIds)->pluck('id')->flip();

        return $this->districts->filter(fn ($d) => isset($ids[$d->id]))->map(function ($district) use ($latest, $subs, $openable) {
            $forms = [];
            $counts = ['sent' => 0, 'missing' => 0, 'not_due' => 0, 'waived' => 0];
            foreach ($latest as $formId => [$period, , $open]) {
                $form = $this->forms->get($formId);
                $sent = $subs->get($formId.'|'.$period->id, collect())->first(fn (Submission $s) => (int) $s->district_id === $district->id);
                if ($sent === null && ! $open) {
                    continue;
                }
                $status = $sent !== null ? ($sent->is_late ? 'late' : 'on_time') : (self::pastDue($form, $period) ? 'missing' : 'not_due');
                // L230.1: a waived form keeps its status, is marked and counted apart.
                $waived = $sent === null && $this->isWaived((int) $formId, $period->id, false, $district->id);
                $counts[$sent !== null ? 'sent' : ($waived ? 'waived' : $status)]++;
                $forms[] = [
                    'key' => $form->key,
                    'title' => $form->name,
                    'display_name' => $form->displayName(),
                    'department' => self::departmentOf($form),
                    'period' => ['id' => $period->id, 'label' => $period->label, 'due_on' => $form->dueOn($period)->toDateString()],
                    'status' => $status,
                    'waived' => $waived,
                    // Null unless the caller may open the report (L193).
                    'submission_id' => $sent !== null && isset($openable[$sent->id]) ? $sent->id : null,
                ];
            }

            return ['district' => ['id' => $district->id, 'name' => $district->name]] + $counts + ['forms' => $forms];
        })->values()->all();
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

    /* ----------------------------------------------------------------------------------------
     * Bars per church, district and zone (the dashboard quarter).
     * ------------------------------------------------------------------------------------- */

    /**
     * The conference view's bars (L223.2): by zone for the conference, by district for a zone, by
     * church for a district, none for one church; each over the window. Tithe follows the tithe
     * card's rule (L169), membership is the latest figure at or before the window's membership day.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function placeBars(string $level, Collection $districtIds, array $w): array
    {
        $day = self::membershipDay($w);
        if ($level === 'church') {
            return [];
        }
        if ($level === 'district') {
            $churches = $this->churchesOf($districtIds);
            $ids = $churches->pluck('id');
            [$received] = $this->titheIn('church', 'tithe_received', $w, $ids);
            [$remitted] = $this->titheIn('church', 'tithe_remitted', $w, $ids);
            $membership = $this->latestOn('church', 'membership', $day, $ids);

            return [
                'tithe_by_church' => $churches->map(fn ($c) => ['church_id' => $c->id, 'name' => $c->name,
                    'received' => (float) ($received[$c->id] ?? 0), 'remitted' => (float) ($remitted[$c->id] ?? 0)])->values()->all(),
                'membership_by_church' => $churches->map(fn ($c) => ['church_id' => $c->id, 'name' => $c->name,
                    'membership' => (float) ($membership[$c->id] ?? 0)])->values()->all(),
            ];
        }
        [$received] = $this->titheIn('district', 'tithe_received', $w, $districtIds);
        [$remitted] = $this->titheIn('district', 'tithe_remitted', $w, $districtIds);
        $membership = $this->latestOn('district', 'membership', $day, $districtIds);
        if ($level === 'zone') {
            $total = max(1.0, self::total($membership));

            return [
                'tithe_by_district' => $this->districtRows($districtIds)->map(fn ($d) => ['district_id' => $d->id, 'name' => $d->name,
                    'received' => (float) ($received[$d->id] ?? 0), 'remitted' => (float) ($remitted[$d->id] ?? 0)])->values()->all(),
                'membership_by_district' => $this->districtRows($districtIds)->map(fn ($d) => ['district_id' => $d->id, 'name' => $d->name,
                    'membership' => (float) ($membership[$d->id] ?? 0),
                    'share_pct' => round(((float) ($membership[$d->id] ?? 0)) / $total * 100, 1)])->values()->all(),
            ];
        }
        $districtZone = $this->districts->pluck('zone_id', 'id');
        $byZone = function (?array $sums) use ($districtZone): array {
            $out = [];
            foreach ($sums ?? [] as $districtId => $sum) {
                $zoneId = (int) ($districtZone[$districtId] ?? 0);
                $out[$zoneId] = self::add($out[$zoneId] ?? null, $sum);
            }

            return $out;
        };
        [$zReceived, $zRemitted, $zMembers] = [$byZone($received), $byZone($remitted), $byZone($membership)];
        $total = max(1.0, self::total($zMembers));
        $zones = $this->zonesOf($districtIds);

        return [
            'tithe_by_zone' => $zones->map(fn (Zone $z) => ['zone_id' => $z->id, 'code' => $z->code, 'name' => $z->name,
                'received' => (float) ($zReceived[$z->id] ?? 0), 'remitted' => (float) ($zRemitted[$z->id] ?? 0)])->values()->all(),
            'membership_by_zone' => $zones->map(fn (Zone $z) => ['zone_id' => $z->id, 'code' => $z->code, 'name' => $z->name,
                'membership' => (float) ($zMembers[$z->id] ?? 0),
                'share_pct' => round(((float) ($zMembers[$z->id] ?? 0)) / $total * 100, 1)])->values()->all(),
        ];
    }

    /** Received vs remitted tithe per church for the pastor's district(s), dashboard quarter. */
    private function titheByChurch(Collection $districtIds, Period $period): array
    {
        $churches = $this->churchesOf($districtIds);
        [$from, $to] = [$period->starts_on->toDateString(), $period->ends_on->toDateString()];
        $received = $this->sumsIn('church', 'tithe_received', $from, $to, $churches->pluck('id')) ?? [];
        $remitted = $this->sumsIn('church', 'tithe_remitted', $from, $to, $churches->pluck('id')) ?? [];

        return $churches->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'received' => (float) ($received[$church->id] ?? 0),
            'remitted' => (float) ($remitted[$church->id] ?? 0),
        ])->values()->all();
    }

    /** Reported membership per church for the pastor's district(s), dashboard quarter. */
    private function membershipByChurch(Collection $districtIds, Period $period): array
    {
        $churches = $this->churchesOf($districtIds);
        $membership = $this->sumsIn('church', 'membership', $period->starts_on->toDateString(), $period->ends_on->toDateString(), $churches->pluck('id')) ?? [];

        return $churches->map(fn ($church) => [
            'church_id' => $church->id,
            'name' => $church->name,
            'membership' => (float) ($membership[$church->id] ?? 0),
        ])->values()->all();
    }

    /** Active churches of the given districts, ordered the same as ChurchFiguresController. */
    private function churchesOf(Collection $districtIds): Collection
    {
        $on = $this->memo['on'] ?? $this->today;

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

    /** Received vs remitted tithe per zone for the dashboard quarter (each district under its zone then, L17). */
    private function titheByZone(Collection $districtIds, Period $period): array
    {
        [$from, $to] = [$period->starts_on->toDateString(), $period->ends_on->toDateString()];
        $districtZone = $this->districts->pluck('zone_id', 'id');
        $perZone = function (string $figure) use ($districtIds, $from, $to, $districtZone) {
            $out = [];
            foreach ($this->sumsIn('district', $figure, $from, $to, $districtIds) ?? [] as $districtId => $sum) {
                $zoneId = (int) ($districtZone[$districtId] ?? 0);
                $out[$zoneId] = self::add($out[$zoneId] ?? null, $sum);
            }

            return $out;
        };
        $received = $perZone('tithe_received');
        $remitted = $perZone('tithe_remitted');

        return $this->zonesOf($districtIds)->map(fn (Zone $zone) => [
            'zone_id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'received' => (float) ($received[$zone->id] ?? 0),
            'remitted' => (float) ($remitted[$zone->id] ?? 0),
        ])->values()->all();
    }

    /** Membership (latest-at-or-before per district) grouped by zone, with share %. */
    private function membershipByZone(Collection $districtIds, Period $period): array
    {
        $perDistrict = collect($this->latestOn('district', 'membership', $period->ends_on->toDateString(), $districtIds))->map(fn ($v) => (float) $v);
        $districtZone = $this->districts->whereIn('id', $districtIds)->pluck('zone_id', 'id');

        $perZone = $perDistrict->groupBy(fn ($v, $districtId) => $districtZone[$districtId] ?? 0, true)->map->sum();
        $total = max(1, $perZone->sum());

        return $this->zonesOf($districtIds)->map(fn (Zone $zone) => [
            'zone_id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'membership' => (float) ($perZone[$zone->id] ?? 0),
            'share_pct' => round(((float) ($perZone[$zone->id] ?? 0)) / $total * 100, 1),
        ])->values()->all();
    }

    /** The districts in scope, by name. */
    private function districtRows(Collection $districtIds): Collection
    {
        $ids = $districtIds->map(fn ($id) => (int) $id)->flip();

        return $this->districts->filter(fn ($d) => isset($ids[$d->id]))->values();
    }

    /** Zone view (L177): tithe received and remitted per district of the zone, dashboard quarter. */
    private function titheByDistrict(Collection $districtIds, Period $period): array
    {
        [$from, $to] = [$period->starts_on->toDateString(), $period->ends_on->toDateString()];
        $received = $this->sumsIn('district', 'tithe_received', $from, $to, $districtIds) ?? [];
        $remitted = $this->sumsIn('district', 'tithe_remitted', $from, $to, $districtIds) ?? [];

        return $this->districtRows($districtIds)->map(fn ($d) => [
            'district_id' => $d->id,
            'name' => $d->name,
            'received' => (float) ($received[$d->id] ?? 0),
            'remitted' => (float) ($remitted[$d->id] ?? 0),
        ])->all();
    }

    /** Zone view (L177): each district's latest membership at or before the dashboard quarter, with its share. */
    private function membershipByDistrict(Collection $districtIds, Period $period): array
    {
        $membership = $this->latestOn('district', 'membership', $period->ends_on->toDateString(), $districtIds);
        $total = max(1.0, self::total($membership));

        return $this->districtRows($districtIds)->map(fn ($d) => [
            'district_id' => $d->id,
            'name' => $d->name,
            'membership' => (float) ($membership[$d->id] ?? 0),
            'share_pct' => round(((float) ($membership[$d->id] ?? 0)) / $total * 100, 1),
        ])->all();
    }

    /* ----------------------------------------------------------------------------------------
     * Extra statistics (L168): district and zone views, over the range window.
     * ------------------------------------------------------------------------------------- */

    private function extra(string $view, Collection $districtIds, array $w): array
    {
        $currency = Settings::instance()->get('money.default_currency');

        return [
            'range' => $w['range'],
            'from' => $w['from'],
            'to' => $w['to'],
            'as_of' => $this->asOf($w),
            'membership_growth' => $this->membershipGrowth($districtIds, $w),
            'tithe_per_member' => $this->tithePerMember($view, $districtIds, $w, $currency),
            'tithe_ratios' => $this->titheRatios($districtIds, $w, $currency),
        ];
    }

    /**
     * Opening against closing membership over the window's quarters (month: its quarter), with the
     * gains and losses of those quarters. Each district opens with its first quarter with a report in
     * the window and closes with its last. Baptisms are the statistics report's only (no double counting).
     */
    private function membershipGrowth(Collection $districtIds, array $w): array
    {
        [$from, $to] = self::quarterSpan($w);
        $hasOpening = $this->sourceKey('district', 'membership_opening') !== null;
        $opening = null;
        $closing = null;
        $openingPoints = $this->points('district', 'membership_opening', $districtIds);
        foreach ($this->points('district', 'membership', $districtIds) as $districtId => $points) {
            $inside = array_values(array_filter($points, fn ($pt) => $pt->v !== null && $pt->s >= $from && $pt->s <= $to));
            if ($inside === []) {
                continue;
            }
            usort($inside, fn ($a, $b) => [$a->s, $a->e] <=> [$b->s, $b->e]);
            $closing = self::add($closing, end($inside)->v);
            $first = $inside[0];
            foreach ($openingPoints[$districtId] ?? [] as $pt) {
                if ($pt->p === $first->p && $pt->v !== null) {
                    $opening = self::add($opening, $pt->v);
                }
            }
        }
        $sum = fn (string $figure) => $this->sourceKey('district', $figure) === null
            ? null : self::total($this->sumsIn('district', $figure, $from, $to, $districtIds));
        $gains = ['baptism' => $sum('baptisms'), 'profession_of_faith' => $sum('gain_profession'),
            'letters_in' => $sum('gain_letters'), 'adjustments' => $sum('gain_adjustments')];
        $losses = ['letters_out' => $sum('loss_letters'), 'deaths' => $sum('loss_deaths'), 'apostasy' => $sum('loss_apostasy'),
            'missing' => $sum('loss_missing'), 'adjustments' => $sum('loss_adjustments')];
        $opening = $hasOpening && $opening !== null ? (float) $opening : null;
        $closing = $closing !== null ? (float) $closing : null;

        return [
            'opening' => $opening,
            'closing' => $closing,
            'net' => $opening !== null && $closing !== null ? $closing - $opening : null,
            'source_cycle' => 'quarterly',
            'gains' => $gains + ['total' => (float) array_sum(array_filter($gains, fn ($v) => $v !== null))],
            'losses' => $losses + ['total' => (float) array_sum(array_filter($losses, fn ($v) => $v !== null))],
        ];
    }

    /**
     * Tithe received in the window ÷ the latest membership at or before the month's quarter: one bar
     * per church on the district view, per district on the zone view, with the scope's average.
     * Church and district totals only: no member's giving is read (D2).
     */
    private function tithePerMember(string $view, Collection $districtIds, array $w, ?string $currency): array
    {
        $day = self::membershipDay($w);
        if ($view === 'district') {
            $set = 'church';
            $rows = $this->churchesOf($districtIds)->map(fn ($c) => (object) ['id' => $c->id, 'name' => $c->name]);
        } else {
            $set = 'district';
            $rows = $this->districtRows($districtIds)->map(fn ($d) => (object) ['id' => $d->id, 'name' => $d->name]);
        }
        $ids = $rows->pluck('id');
        [$tithe, $cycle] = $this->titheIn($set, 'tithe_received', $w, $ids);
        $membership = $this->latestOn($set, 'membership', $day, $ids);

        $totalTithe = null;
        $totalMembers = null;
        $by = $rows->map(function ($row) use ($tithe, $membership, &$totalTithe, &$totalMembers) {
            $t = $tithe === null ? null : (float) ($tithe[$row->id] ?? 0);
            $m = isset($membership[$row->id]) ? (float) $membership[$row->id] : null;
            if ($t !== null) {
                $totalTithe = ($totalTithe ?? 0.0) + $t;
            }
            if ($m !== null) {
                $totalMembers = ($totalMembers ?? 0.0) + $m;
            }

            return ['id' => $row->id, 'name' => $row->name, 'tithe' => $t, 'membership' => $m, 'per_member' => self::ratio($t, $m, 2)];
        })->values()->all();

        return [
            'level' => $view === 'district' ? 'church' : 'district',
            'unit' => $currency,
            'source_cycle' => $cycle,
            'by' => $by,
            'average' => self::ratio($totalTithe, $totalMembers, 2),
        ];
    }

    /**
     * Tithe remitted ÷ received over the window, and received ÷ the quarterly target in the
     * district quarters (month: its quarter) that have a target above 0.
     */
    private function titheRatios(Collection $districtIds, array $w, ?string $currency): array
    {
        [$received, $cycle] = $this->titheIn('district', 'tithe_received', $w, $districtIds);
        [$remitted] = $this->titheIn('district', 'tithe_remitted', $w, $districtIds);
        $received = $received === null ? null : self::total($received);
        $remitted = $remitted === null ? null : self::total($remitted);

        // L234.6: the officer Home's tithe target and these ratios are one rule.
        $target = $this->titheTarget('district', $districtIds, $w);

        return [
            'unit' => $currency,
            'source_cycle' => $cycle,
            'received' => $received,
            'remitted' => $remitted,
            'remitted_pct' => self::ratio($remitted, $received, 1, 100.0),
            'target' => $target['amount'] ?? null,
            'target_received' => $target['received'] ?? null,
            'target_pct' => $target['pct'] ?? null,
        ];
    }

    /**
     * Per-district compliance across the current set of latest periods (zone/conference views). A
     * period before reporting started (L215.2) counts only where the district sent its report.
     */
    private function districtBreakdown(Collection $forms, Collection $districtIds): array
    {
        $latest = $this->latestStarted();
        $latestPeriodIds = [];
        foreach ($forms as $form) {
            $period = $latest->get($form->cycle);
            if ($period && $form->subjectLevelFor($period) === 'district') {
                $latestPeriodIds[] = [$form->id, $period->id, $form->pastDue($period),
                    ReportingStart::expects($period, (int) $this->user->conference_id)];
            }
        }
        if ($latestPeriodIds === []) {
            return [];
        }

        // district id => "form|period" => sent reports.
        $sent = Submission::query()
            ->where('status', 'submitted')
            ->whereIn('district_id', $districtIds)
            ->where(fn ($q) => collect($latestPeriodIds)->each(fn ($fp) => $q->orWhere(
                fn ($qq) => $qq->where('form_id', $fp[0])->where('period_id', $fp[1])
            )))
            ->selectRaw('district_id, form_id, period_id, count(*) as n')
            ->groupBy('district_id', 'form_id', 'period_id')
            ->get()
            ->groupBy('district_id')
            ->map(fn (Collection $rows) => $rows->mapWithKeys(fn ($r) => [$r->form_id.'|'.$r->period_id => (int) $r->n]));

        $owed = array_values(array_filter($latestPeriodIds, fn ($fp) => $fp[3]));
        $notOwed = array_values(array_filter($latestPeriodIds, fn ($fp) => ! $fp[3]));
        $anyPastDue = collect($owed)->contains(fn ($fp) => $fp[2]);

        return $this->districts
            ->whereIn('id', $districtIds)
            ->map(function (object $d) use ($sent, $owed, $notOwed, $anyPastDue) {
                $mine = $sent->get($d->id, collect());
                $count = fn (array $pairs) => array_sum(array_map(fn ($fp) => (int) $mine->get($fp[0].'|'.$fp[1], 0), $pairs));
                $sentOwed = $count($owed);
                $sentOther = $count($notOwed);
                // L230.1: an owed report that is waived and not sent is neither expected nor overdue.
                $waived = count(array_filter($owed, fn ($fp) => (int) $mine->get($fp[0].'|'.$fp[1], 0) === 0
                    && $this->isWaived((int) $fp[0], (int) $fp[1], false, $d->id)));

                return [
                    'id' => $d->id,
                    'name' => $d->name,
                    'submitted' => $sentOwed + $sentOther,
                    'expected' => count($owed) + $sentOther - $waived,
                    'overdue' => $anyPastDue ? count($owed) - $sentOwed - $waived : 0,
                    'waived' => $waived,
                ];
            })
            ->values()
            ->all();
    }
}
