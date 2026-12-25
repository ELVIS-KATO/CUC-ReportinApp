<?php

namespace App\Services\Forms;

use App\Forms\MetricFields;
use App\Models\District;
use App\Models\Form;
use App\Models\FormHomeStat;
use App\Models\FormVersion;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\FormLabels;
use App\Support\ConferenceClock;
use App\Support\FiscalCalendar;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Home cards of a department's statistics (D41, L149; API_CONTRACT.md "Dashboard (B11)"),
 * read from the metrics table only (never the answers JSON), over the submitted reports of the
 * scope. One shape for the department dashboard, the builder's Home tab and the owner's review.
 *
 * - `kpi`: the current period of the form's cycle against the previous one;
 * - `line`: one point per period of the fiscal year up to now;
 * - `bars_zone`, `bars_district`, `donut`: by zone or by district, for the latest period with reports.
 *
 * Totals: `sum` adds the reports' figures, `average` is their mean, `latest` adds each subject's
 * most recent figure at or before the period (a stock). A figure is a scalar field's metric with no
 * row, or a table column's totals row. Amounts are added as decimals (BigDecimal), never floats.
 * The number of queries does not grow with the number of forms, statistics, districts or zones.
 */
final class HomeCards
{
    private const BY_KINDS = ['bars_zone', 'bars_district', 'donut'];

    /** Places an average is worked out to (the metrics column's scale). */
    private const SCALE = 4;

    /**
     * Cards for statistics of one form, as the builder's Home tab and the owner's review show them:
     * the conference's real metrics when the form has submitted reports, else a sample series
     * marked `sample`. Statistics the checks refuse are left out.
     *
     * @param  list<array<string, mixed>>  $stats  HomeStat rows (with or without `id`)
     * @return list<array<string, mixed>>
     */
    public static function forForm(Form $form, array $stats, string $locale = 'en'): array
    {
        $conferenceId = (int) $form->conference_id;
        $items = self::items([$form->id => $form], [$form->id => HomeStats::fields($form)], array_map(fn ($s) => ['form_id' => $form->id] + $s, $stats));
        if ($items === []) {
            return [];
        }
        $today = ConferenceClock::today($conferenceId);
        [$districts, $zones] = self::conferenceScope($conferenceId, $today);
        $real = Submission::query()->where('form_id', $form->id)->where('status', 'submitted')->exists();

        return $real
            ? self::build($items, $districts, $zones, $today, $locale, $conferenceId)
            : self::sample($items, $districts, $zones, $today, $locale, $conferenceId);
    }

    /**
     * The department dashboard's cards (`home_stats`): the active statistics of the forms, in
     * `sort` order, over the dashboard's scope.
     *
     * @param  Collection<int, Form>  $forms  the forms the caller's units own
     * @param  Collection<int, object>  $districts  `{id, name, zone_id}` in scope, in display order
     * @param  Collection<int, Zone>  $zones  in scope, in display order
     * @return list<array<string, mixed>>
     */
    public static function forDashboard(Collection $forms, Collection $districts, Collection $zones, string $anchor, string $locale, int $conferenceId): array
    {
        if ($forms->isEmpty()) {
            return [];
        }
        $stats = FormHomeStat::query()->whereIn('form_id', $forms->pluck('id'))->where('active', true)
            ->orderBy('sort')->orderBy('form_id')->orderBy('id')->get();
        if ($stats->isEmpty()) {
            return [];
        }
        $byId = $forms->keyBy('id');
        $versions = FormVersion::query()->whereIn('form_id', $stats->pluck('form_id')->unique())
            ->get(['id', 'form_id', 'version', 'definition', 'published_at'])->groupBy('form_id');
        $fields = [];
        foreach ($stats->pluck('form_id')->unique() as $formId) {
            $fields[$formId] = HomeStats::fields($byId[$formId], $versions->get($formId, collect()));
        }
        $items = self::items($byId->all(), $fields, $stats->map(fn (FormHomeStat $s) => [
            'id' => $s->id, 'form_id' => $s->form_id, 'field_key' => $s->field_key, 'kind' => $s->kind,
            'label' => $s->label, 'total' => $s->total,
        ])->all());
        if ($items === []) {
            return [];
        }

        return self::build($items, $districts, $zones, $anchor, $locale, $conferenceId);
    }

    /**
     * The districts listed on the date with their zone then (L17), by name, and the listed zones by
     * sort: the whole conference, as the department dashboard covers it.
     *
     * @return array{0: Collection<int, object>, 1: Collection<int, Zone>}
     */
    public static function conferenceScope(int $conferenceId, string $on): array
    {
        $listed = StructureTimeline::listedDistrictIds($on, $conferenceId);
        $districts = District::query()->whereIn('id', $listed)->orderBy('name')->orderBy('id')->get(['id', 'name', 'zone_id'])
            ->map(fn (District $d) => (object) [
                'id' => $d->id, 'name' => $d->name,
                'zone_id' => StructureTimeline::zoneOf($d->id, $on, $conferenceId) ?? (int) $d->zone_id,
            ])->values();
        $zones = Zone::query()->whereIn('id', StructureTimeline::listedZoneIds($on, $conferenceId))
            ->orderBy('sort')->orderBy('id')->get(['id', 'code', 'name', 'sort']);

        return [$districts, $zones];
    }

    /**
     * The statistics that can be drawn, each with its form and field (a giving field never is, D2).
     *
     * @param  array<int, Form>  $forms
     * @param  array<int, array<string, array<string, mixed>>>  $fields  form id => HomeStats::fields()
     * @return list<array<string, mixed>>
     */
    private static function items(array $forms, array $fields, array $stats): array
    {
        $out = [];
        foreach ($stats as $stat) {
            $form = $forms[$stat['form_id']] ?? null;
            $known = $fields[$stat['form_id']] ?? [];
            if ($form === null || HomeStats::refusal($known, (string) $stat['field_key']) !== null) {
                continue;
            }
            $field = $known[$stat['field_key']];
            $out[] = [
                'id' => $stat['id'] ?? null,
                'form' => $form,
                'field_key' => $stat['field_key'],
                'kind' => $stat['kind'],
                'label' => $stat['label'],
                'total' => $stat['total'],
                'row' => $field['read'] === MetricFields::SCALAR ? null : '_totals',
                'currency' => $field['type'] === 'currency',
                'key' => $form->id.'|'.$stat['field_key'],
            ];
        }

        return $out;
    }

    /**
     * The cards from the conference's metrics.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function build(array $items, Collection $districts, Collection $zones, string $anchor, string $locale, int $conferenceId): array
    {
        $windows = self::windows($items, $anchor, $conferenceId);
        $districtIds = $districts->pluck('id')->all();
        $zoneIds = $zones->pluck('id')->all();
        $base = fn () => Metric::query()
            ->join('submissions', 'submissions.id', '=', 'metrics.submission_id')
            ->join('periods', 'periods.id', '=', 'metrics.period_id')
            ->where('submissions.status', 'submitted')
            ->whereNull('submissions.deleted_at')
            ->whereNull('periods.deleted_at')
            ->whereNotNull('metrics.value_num')
            ->where(fn (Builder $q) => $q->whereIn('metrics.district_id', $districtIds)
                ->orWhere(fn (Builder $z) => $z->whereNull('metrics.district_id')->whereIn('metrics.zone_id', $zoneIds)));
        // One OR branch per figure (form, field, row), narrowed by $extra.
        $sources = function (Builder $query, array $subset, callable $extra): Builder {
            $seen = [];

            return $query->where(function (Builder $w) use ($subset, $extra, &$seen) {
                foreach ($subset as $item) {
                    if (isset($seen[$item['key']])) {
                        continue;
                    }
                    $seen[$item['key']] = true;
                    $w->orWhere(function (Builder $s) use ($item, $extra) {
                        $s->where('metrics.form_id', $item['form']->id)->where('metrics.field_key', $item['field_key']);
                        $item['row'] === null ? $s->whereNull('metrics.row_key') : $s->where('metrics.row_key', $item['row']);
                        $extra($s, $item);
                    });
                }
            });
        };
        $usable = array_values(array_filter($items, fn ($i) => $windows[$i['form']->cycle]['current'] !== null));
        if ($usable === []) {
            return array_map(fn ($i) => self::card($i, $locale, null, null, null, [], [], false), $items);
        }

        // The latest period with reports of each figure drawn by zone or district.
        $byItems = array_values(array_filter($usable, fn ($i) => in_array($i['kind'], self::BY_KINDS, true)));
        $latestWithData = [];
        if ($byItems !== []) {
            $found = $sources($base(), $byItems, fn (Builder $s, array $i) => $s->whereIn('metrics.period_id', $windows[$i['form']->cycle]['all']->pluck('id')))
                ->toBase()->selectRaw('metrics.form_id, metrics.field_key, metrics.period_id')
                ->groupBy('metrics.form_id', 'metrics.field_key', 'metrics.period_id')->get();
            foreach ($byItems as $item) {
                $ids = $found->where('form_id', $item['form']->id)->where('field_key', $item['field_key'])->pluck('period_id')->map(fn ($id) => (int) $id)->all();
                $latestWithData[$item['key']] = $windows[$item['form']->cycle]['all']->filter(fn (Period $p) => in_array($p->id, $ids, true))->last();
            }
        }

        // Where each figure's read starts: the window (the fiscal year and the period before the
        // current one), or earlier for a zone or district figure whose latest reports are older.
        $from = [];
        foreach ($usable as $item) {
            $window = $windows[$item['form']->cycle];
            $at = $latestWithData[$item['key']] ?? null;
            $before = $at ? $window['all']->filter(fn (Period $p) => $p->starts_on->lt($at->starts_on))->last() : null;
            // Two cards of one figure (a KPI and a donut) read it once, from the earlier start.
            $from[$item['key']] = collect([$from[$item['key']] ?? null, $window['from'], $at?->starts_on->toDateString(), $before?->starts_on->toDateString()])->filter()->min();
        }

        // Every figure from there on.
        $rows = $sources($base(), $usable, fn (Builder $s, array $i) => $s->whereIn('metrics.period_id',
            $windows[$i['form']->cycle]['all']->filter(fn (Period $p) => $p->starts_on->toDateString() >= $from[$i['key']])->pluck('id')->values(),
        ))->toBase()->get([
            'metrics.form_id', 'metrics.field_key', 'metrics.period_id', 'metrics.district_id', 'metrics.zone_id',
            'submissions.subject_key', 'metrics.value_num', 'periods.starts_on',
        ]);

        // `latest`: each subject's last figure before that carries in.
        $latestItems = array_values(array_filter($usable, fn ($i) => $i['total'] === 'latest'));
        if ($latestItems !== []) {
            $before = fn (Builder $s, array $i) => $s->where('periods.cycle', $i['form']->cycle)
                ->where('periods.starts_on', '<', $from[$i['key']]);
            $last = $sources($base(), $latestItems, $before)->toBase()
                ->selectRaw('submissions.subject_key as last_subject, metrics.form_id as last_form, metrics.field_key as last_field, max(periods.starts_on) as last_on')
                ->groupBy('submissions.subject_key', 'metrics.form_id', 'metrics.field_key');
            $carried = $sources($base(), $latestItems, $before)
                ->joinSub($last, 'last', fn ($join) => $join->on('last.last_subject', '=', 'submissions.subject_key')
                    ->on('last.last_form', '=', 'metrics.form_id')->on('last.last_field', '=', 'metrics.field_key')
                    ->on('last.last_on', '=', 'periods.starts_on'))
                ->toBase()->get([
                    'metrics.form_id', 'metrics.field_key', 'metrics.period_id', 'metrics.district_id', 'metrics.zone_id',
                    'submissions.subject_key', 'metrics.value_num', 'periods.starts_on',
                ]);
            $rows = $rows->concat($carried);
        }
        $rows = $rows->map(function ($r) {
            $r->starts_on = substr((string) $r->starts_on, 0, 10);

            return $r;
        })->groupBy(fn ($r) => $r->form_id.'|'.$r->field_key);

        $zoneOf = $districts->pluck('zone_id', 'id');
        $cards = [];
        foreach ($items as $item) {
            $window = $windows[$item['form']->cycle];
            $data = $rows->get($item['key'], collect());
            $by = in_array($item['kind'], self::BY_KINDS, true);
            $period = $by ? ($latestWithData[$item['key']] ?? null) : $window['current'];
            if ($period === null) {
                $cards[] = self::card($item, $locale, null, null, null, [], self::groups($item, $districts, $zones, $data, null, $zoneOf), false);

                continue;
            }
            $previous = $window['all']->filter(fn (Period $p) => $p->starts_on->lt($period->starts_on))->last();
            $series = $item['kind'] === 'line'
                ? $window['year']->map(fn (Period $p) => ['label' => $p->label, 'value' => self::number(self::figure($data, $item['total'], $p)) ?? 0.0])->values()->all()
                : [];
            $cards[] = self::card(
                $item, $locale, $period,
                self::number(self::figure($data, $item['total'], $period)),
                $previous ? self::number(self::figure($data, $item['total'], $previous)) : null,
                $series,
                $by ? self::groups($item, $districts, $zones, $data, $period, $zoneOf) : [],
                false,
            );
        }

        return $cards;
    }

    /**
     * Sample cards (the preview of a form with no submitted report): the same shape over the real
     * periods, zones and districts, with made-up figures that are the same at every call.
     *
     * @return list<array<string, mixed>>
     */
    private static function sample(array $items, Collection $districts, Collection $zones, string $anchor, string $locale, int $conferenceId): array
    {
        $windows = self::windows($items, $anchor, $conferenceId);
        $cards = [];
        foreach ($items as $item) {
            $window = $windows[$item['form']->cycle];
            $seed = crc32($item['form']->key.'.'.$item['field_key']);
            $scale = $item['currency'] ? 100000 : 1;
            $at = fn (string $salt) => (float) ((($seed ^ crc32($salt)) % 60 + 20) * $scale);
            $labels = $window['year']->pluck('label')->all();
            if (count($labels) < 2) {
                $labels = $window['all']->take(-4)->pluck('label')->all();
            }
            $series = array_map(fn (string $label) => ['label' => $label, 'value' => $at('p'.$label)], $labels);
            $value = $series === [] ? $at('value') : end($series)['value'];
            $previous = count($series) > 1 ? $series[count($series) - 2]['value'] : $at('previous');
            $by = match ($item['kind']) {
                'bars_district' => $districts->map(fn ($d) => ['name' => $d->name, 'value' => $at('d'.$d->id)])->values()->all(),
                'bars_zone', 'donut' => $zones->map(fn (Zone $z) => ['name' => $z->name, 'value' => $at('z'.$z->id)])->values()->all(),
                default => [],
            };
            $cards[] = self::card($item, $locale, $window['current'], $value, $previous, $item['kind'] === 'line' ? $series : [], $by, true);
        }

        return $cards;
    }

    /**
     * Per cycle: every started period (oldest first), the current and previous one, the fiscal
     * year's and the window read in full (from the earlier of the fiscal year's start and the
     * previous period's start).
     *
     * @return array<string, array{all: Collection, current: ?Period, previous: ?Period, year: Collection, window: Collection, from: ?string}>
     */
    private static function windows(array $items, string $anchor, int $conferenceId): array
    {
        $cycles = collect($items)->map(fn ($i) => $i['form']->cycle)->unique()->values();
        $periods = Period::query()->whereIn('cycle', $cycles)->where('starts_on', '<=', $anchor)
            ->orderBy('starts_on')->orderBy('id')->get(['id', 'cycle', 'year', 'number', 'label', 'starts_on', 'ends_on'])
            ->groupBy('cycle');
        $yearStart = FiscalCalendar::yearStart($anchor, $conferenceId)->toDateString();
        $out = [];
        foreach ($cycles as $cycle) {
            $all = $periods->get($cycle, collect())->values();
            $current = $all->last();
            $previous = $all->count() > 1 ? $all[$all->count() - 2] : null;
            $year = $all->filter(fn (Period $p) => $p->starts_on->toDateString() >= $yearStart)->values();
            $from = collect([$yearStart, $previous?->starts_on?->toDateString(), $current?->starts_on?->toDateString()])->filter()->min();
            $out[$cycle] = [
                'all' => $all, 'current' => $current, 'previous' => $previous, 'year' => $year,
                'window' => $all->filter(fn (Period $p) => $p->starts_on->toDateString() >= $from)->values(),
                'from' => $current === null ? null : $from,
            ];
        }

        return $out;
    }

    /**
     * The figure of a period: `sum` and `average` over the reports of that period; `latest` adds
     * each subject's most recent figure at or before it. Null when no report has the figure.
     */
    private static function figure(Collection $rows, string $total, Period $period): ?BigDecimal
    {
        $values = [];
        if ($total === 'latest') {
            $at = $period->starts_on->toDateString();
            $bySubject = [];
            foreach ($rows as $row) {
                if ($row->starts_on > $at) {
                    continue;
                }
                if (! isset($bySubject[$row->subject_key]) || $bySubject[$row->subject_key][0] < $row->starts_on) {
                    $bySubject[$row->subject_key] = [$row->starts_on, $row->value_num];
                }
            }
            $values = array_column($bySubject, 1);
        } else {
            foreach ($rows as $row) {
                if ((int) $row->period_id === $period->id) {
                    $values[] = $row->value_num;
                }
            }
        }
        if ($values === []) {
            return null;
        }
        $sum = BigDecimal::zero();
        foreach ($values as $value) {
            $sum = $sum->plus(BigDecimal::of((string) $value));
        }

        return $total === 'average' ? $sum->dividedBy(count($values), self::SCALE, RoundingMode::HALF_UP) : $sum;
    }

    /**
     * `by` for the zone and district kinds: every zone (by sort) or district (by name) of the scope,
     * 0 where none of its reports has the figure. A district's figures count in its zone of the
     * scope's date; a zone's own reports count in that zone.
     *
     * @return list<array{name: string, value: float}>
     */
    private static function groups(array $item, Collection $districts, Collection $zones, Collection $rows, ?Period $period, Collection $zoneOf): array
    {
        if (! in_array($item['kind'], self::BY_KINDS, true)) {
            return [];
        }
        $district = $item['kind'] === 'bars_district';
        $grouped = $rows->groupBy(fn ($r) => $district
            ? (int) $r->district_id
            : (int) ($r->district_id !== null ? ($zoneOf[$r->district_id] ?? $r->zone_id) : $r->zone_id));
        $value = fn (int $id) => $period === null ? 0.0
            : (self::number(self::figure($grouped->get($id, collect()), $item['total'], $period)) ?? 0.0);

        return ($district
            ? $districts->map(fn ($d) => ['name' => $d->name, 'value' => $value((int) $d->id)])
            : $zones->map(fn (Zone $z) => ['name' => $z->name, 'value' => $value((int) $z->id)])
        )->values()->all();
    }

    /** @return array<string, mixed> a HomeCard */
    private static function card(array $item, string $locale, ?Period $period, ?float $value, ?float $previous, array $series, array $by, bool $sample): array
    {
        return [
            'id' => $item['id'],
            'form_key' => $item['form']->key,
            'field_key' => $item['field_key'],
            'kind' => $item['kind'],
            'label' => FormLabels::text($item['label'], $locale),
            'total' => $item['total'],
            'value' => $value,
            'previous' => $previous,
            'period' => $period ? ['id' => $period->id, 'label' => $period->label] : null,
            'unit' => $item['currency'] ? Settings::instance()->get('money.default_currency', (int) $item['form']->conference_id) : null,
            'series' => $series,
            'by' => $by,
            'sample' => $sample,
        ];
    }

    private static function number(?BigDecimal $value): ?float
    {
        return $value === null ? null : $value->toFloat();
    }
}
