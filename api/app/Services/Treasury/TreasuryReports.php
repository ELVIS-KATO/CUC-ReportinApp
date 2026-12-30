<?php

namespace App\Services\Treasury;

use App\Models\Church;
use App\Models\District;
use App\Models\Giver;
use App\Models\Period;
use App\Models\Submission;
use App\Models\TreasuryWeekTotal;
use App\Services\Structure\StructureTimeline;
use App\Support\FiscalCalendar;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The generated treasury documents (L308): the tithe and offering register (#19) of a church for a
 * month or quarter, from the cash books of its final weeks, one row per giver; and the Sabbath
 * collections analysis (#20) of a district for a fiscal year, from the week totals. Neither is
 * typed; both print through TreasuryDocument (PDF and Excel from one model). Never "late" (D53).
 */
final class TreasuryReports
{
    /** @return array{document: array, meta: array} */
    public static function register(Church $church, Period $period): array
    {
        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();
        $weeks = GiverRows::submissions($church, true, $from, $to)
            ->filter(fn (Submission $s) => $s->finalised_at !== null && ($d = GiverRows::sabbathOf($s->period)) !== null && $d >= $from && $d <= $to);
        $funds = [];
        $rows = [];
        // L315.5.7: the church's givers once, so a merged giver's kept one is found in memory.
        $merges = Giver::query()->withTrashed()->where('church_id', $church->id)->pluck('merged_into_id', 'id')->all();
        $kept = [];
        foreach ($weeks as $submission) {
            $answers = (array) $submission->answers;
            foreach (GiverRows::tables((array) $submission->formVersion->definition) as $table) {
                foreach ($table['money'] as $m) {
                    $funds[$m['key']] ??= $m['label'];
                }
                foreach ((array) ($answers[$table['section']] ?? []) as $i => $row) {
                    if (! is_int($i) || ! is_array($row)) {
                        continue;
                    }
                    $cell = (array) ($row[$table['giver']] ?? []);
                    $id = isset($cell['giver_id']) ? ($kept[(int) $cell['giver_id']] ??= self::keptId((int) $cell['giver_id'], $merges)) : null;
                    $key = $id === null ? 'loose' : 'g'.$id;
                    $rows[$key] ??= ['giver_id' => $id, 'name' => $id === null ? __('cuc.treasury.loose_cash') : '', 'gender' => $cell['gender'] ?? '', 'amounts' => []];
                    foreach ($table['money'] as $m) {
                        $rows[$key]['amounts'][$m['key']] = BigDecimal::of($rows[$key]['amounts'][$m['key']] ?? '0')->plus(GiverRows::decimal($row[$m['key']] ?? null));
                    }
                }
            }
        }
        // The name of the kept giver as the list shows it today; anonymised givers stay blank.
        $names = Giver::query()->withTrashed()->whereIn('id', array_filter(array_column($rows, 'giver_id')))->get(['id', 'name', 'gender'])->keyBy('id');
        foreach ($rows as $key => $row) {
            if ($row['giver_id'] !== null && $names->has($row['giver_id'])) {
                $rows[$key]['name'] = (string) $names[$row['giver_id']]->name;
                $rows[$key]['gender'] = (string) $names[$row['giver_id']]->gender;
            }
        }
        uasort($rows, fn ($a, $b) => [$a['giver_id'] === null, mb_strtolower($a['name'])] <=> [$b['giver_id'] === null, mb_strtolower($b['name'])]);

        $t = fn (string $k, array $r = []) => __('cuc.treasury.'.$k, $r);
        $fundKeys = array_keys($funds);
        $totals = array_fill_keys($fundKeys, BigDecimal::zero());
        $tableRows = [];
        $n = 0;
        $grand = BigDecimal::zero();
        foreach ($rows as $row) {
            $cells = [];
            // D98 (P65): a total for each giver, the sum of the row's funds.
            $own = BigDecimal::zero();
            foreach ($fundKeys as $k) {
                $v = BigDecimal::of($row['amounts'][$k] ?? '0');
                $totals[$k] = $totals[$k]->plus($v);
                $own = $own->plus($v);
                $cells[] = TreasuryDocument::money((string) $v->toScale(4));
            }
            $grand = $grand->plus($own);
            $tableRows[] = [(string) ++$n, $row['name'], '', (string) $row['gender'], ...$cells, TreasuryDocument::money((string) $own->toScale(4))];
        }
        $expected = RollupFill::sabbaths($from, $to);
        $meta = [
            'church' => ['id' => $church->id, 'name' => $church->name],
            'district' => $church->district ? ['id' => $church->district->id, 'name' => $church->district->name] : null,
            'period' => ['id' => $period->id, 'label' => $period->label],
            'weeks_final' => $weeks->count(), 'weeks_expected' => $expected, 'givers' => count(array_filter(array_column($rows, 'giver_id'))),
        ];
        $document = TreasuryDocument::make((int) $church->conference_id, $t('register_title'), [
            $t('register_church').': '.$church->name, $t('district').': '.($church->district?->name ?? ''),
            $t('period_line', ['period' => $period->label]), $t('register_subtitle').': '.$meta['givers'],
        ], [[
            // The paper's order: No., Member's Name, Age (blank, D93), Sex, then the funds; D98 (P65):
            // a TOTAL column per giver, and the total row per fund with the grand total.
            'head' => ['#', $t('member_name'), $t('age'), $t('sex'), ...array_values($funds), $t('total')],
            'align' => ['right', 'left', 'left', 'left', ...array_fill(0, count($funds) + 1, 'right')],
            'rows' => $tableRows,
            'foot' => ['', $t('total'), '', '', ...array_map(fn ($v) => TreasuryDocument::money((string) $v->toScale(4)), array_values($totals)),
                TreasuryDocument::money((string) $grand->toScale(4))],
            'empty' => $t('none'),
        ]], 'landscape');

        return ['document' => $document, 'meta' => $meta];
    }

    /** @return array{document: array, meta: array} */
    public static function analysis(District $district, int $year): array
    {
        $conferenceId = (int) $district->conference_id;
        // The fiscal year that starts in the calendar year named (for a January start, the year itself).
        $start = FiscalCalendar::yearStart(sprintf('%04d-12-31', $year), $conferenceId);
        $end = FiscalCalendar::yearEnd($start, $conferenceId);
        $months = [];
        for ($m = $start; $m->lessThanOrEqualTo($end); $m = $m->addMonthNoOverflow()) {
            $months[] = $m->format('Y-m');
        }
        $funds = collect((array) Settings::instance()->get('money.fund_columns', $conferenceId))
            ->filter(fn ($f) => is_array($f) && ($f['active'] ?? true))->sortBy('order')->values(); // L315.6: no `active` is active
        $churchIds = StructureTimeline::churchIds((int) $district->id, $end->toDateString());
        $churches = Church::query()->withTrashed()->whereIn('id', $churchIds)->orderBy('sort')->orderBy('name')->get(['id', 'name']);
        $sums = TreasuryWeekTotal::query()->where('is_final', true)->where('line', TreasuryWeekTotal::LINE_FUND)
            ->whereIn('church_id', $churchIds)->whereBetween('sabbath_on', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("church_id, fund_key, date_format(sabbath_on, '%Y-%m') as ym, sum(amount) as total")
            ->groupBy('church_id', 'fund_key', 'ym')->get();
        $by = [];
        foreach ($sums as $s) {
            $by[(int) $s->church_id][(string) $s->fund_key][(string) $s->ym] = (string) $s->total;
        }
        $t = fn (string $k, array $r = []) => __('cuc.treasury.'.$k, $r);
        $labels = array_map(fn ($m) => CarbonImmutable::parse($m.'-01')->format('M'), $months);
        $tables = [];
        foreach ($churches as $church) {
            $rows = [];
            $columnTotals = array_fill_keys($months, BigDecimal::zero());
            foreach ($funds as $fund) {
                $label = is_array($fund['label'] ?? null) ? (string) ($fund['label']['en'] ?? $fund['key']) : (string) ($fund['label'] ?? $fund['key']);
                $values = [];
                $variance = [];
                $total = BigDecimal::zero();
                $previous = null;
                foreach ($months as $m) {
                    $raw = $by[$church->id][$fund['key']][$m] ?? null;
                    $value = $raw === null ? null : BigDecimal::of($raw);
                    $values[] = $value === null ? '' : TreasuryDocument::money((string) $value->toScale(4));
                    // Correction 82: a month with no figure (or nothing given) is blank, never -100.00;
                    // two places, as the printout shows them.
                    $variance[] = ($value === null || $value->isZero() || $previous === null || $previous->isZero()) ? ''
                        : (string) $value->minus($previous)->multipliedBy(100)->dividedBy($previous, 2, RoundingMode::HalfUp);
                    if ($value !== null) {
                        $total = $total->plus($value);
                        $columnTotals[$m] = $columnTotals[$m]->plus($value);
                    }
                    $previous = $value;
                }
                $rows[] = [$label, ...$values, TreasuryDocument::money((string) $total->toScale(4))];
                $rows[] = [$t('variance', ['fund' => $label]), ...$variance, ''];
            }
            $grand = array_reduce($columnTotals, fn ($c, $v) => $c->plus($v), BigDecimal::zero());
            $tables[] = [
                'caption' => $church->name,
                'head' => [$t('fund'), ...$labels, $t('total')],
                'align' => ['left', ...array_fill(0, count($months) + 1, 'right')],
                'rows' => $rows,
                'foot' => [$t('total'), ...array_map(fn ($v) => TreasuryDocument::money((string) $v->toScale(4)), array_values($columnTotals)), TreasuryDocument::money((string) $grand->toScale(4))],
            ];
        }
        $meta = ['district' => ['id' => $district->id, 'name' => $district->name], 'year' => $year, 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'churches' => $churches->count()];

        // L313.5 (rule 10, D29): the conference's short name comes from the setting, never the code.
        $title = trim((string) preg_replace('/\s+/', ' ', strtr($t('analysis_title'), [
            '{org_short_name}' => (string) Settings::instance()->get('org.short_name', $conferenceId),
        ])));

        return ['document' => TreasuryDocument::make($conferenceId, $title, [
            $t('district').': '.$district->name, $t('year').': '.$year,
        ], $tables, 'landscape'), 'meta' => $meta];
    }

    /** @param  array<int, int|null>  $merges  merged_into_id by giver id */
    private static function keptId(int $giverId, array $merges): int
    {
        if (! array_key_exists($giverId, $merges)) {
            $giver = Giver::query()->withTrashed()->find($giverId);

            return $giver === null ? $giverId : $giver->keptId();
        }
        $seen = [];
        $id = $giverId;
        while (($merges[$id] ?? null) !== null && ! isset($seen[$id]) && array_key_exists((int) $merges[$id], $merges)) {
            $seen[$id] = true;
            $id = (int) $merges[$id];
        }

        return $id;
    }
}
