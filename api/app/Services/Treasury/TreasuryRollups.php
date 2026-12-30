<?php

namespace App\Services\Treasury;

use App\Forms\FundExpansion;
use App\Models\Church;
use App\Models\Submission;
use App\Models\TreasuryWeekTotal;
use App\Support\Settings\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The week totals of final weekly reports and their sums (L307). A final report writes one row per
 * fund column of its cash book (`line = fund`) and one per combined group (`line = group`, with the
 * remitted and local shares rounded half-up at the version's `share_places` as the paper's "Combined
 * Offerings - 50%" row; L319.4). Sums are done in SQL on DECIMAL(20,4) columns; nothing goes through a float.
 */
final class TreasuryRollups
{
    /**
     * The selectors of a roll-up or a treasury figure: one fund, a kind, a combined group, or every
     * fund except some (`except`, D99: the "offering" is every fund except tithe, L342.5).
     */
    public const SELECTORS = ['fund', 'kind', 'group', 'except'];

    /** The selector part of a `rollup` or a dashboard source. */
    public static function selectorOf(array $source): array
    {
        return array_intersect_key($source, array_flip(self::SELECTORS));
    }

    /** `except`: a list of 1 to 20 fund keys (only with the measure `total`). */
    public static function validExcept(mixed $except): bool
    {
        return is_array($except) && $except !== [] && array_is_list($except) && count($except) <= 20
            && collect($except)->every(fn ($k) => is_string($k) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $k) === 1);
    }

    /** @return ?string why a `{source: treasury}` dashboard figure is not valid (D81, L307.3) */
    public static function sourceError(int $conferenceId, array $source): ?string
    {
        $selectors = array_values(array_intersect(self::SELECTORS, array_keys($source)));
        if (count($selectors) > 1) {
            return 'name one of fund, kind, group or except.';
        }
        if (! in_array($source['measure'] ?? 'total', ['total', 'remitted', 'local'], true)) {
            return 'measure is total, remitted or local.';
        }
        if (array_diff(array_keys($source), ['source', ...self::SELECTORS, 'measure']) !== []) {
            return 'only source, fund, kind, group, except and measure.';
        }
        $funds = (array) Settings::instance()->get('money.fund_columns', $conferenceId);
        if (isset($source['fund']) && ! collect($funds)->contains(fn ($f) => ($f['key'] ?? null) === $source['fund'])) {
            return 'unknown fund.';
        }
        if (array_key_exists('except', $source)) {
            if (! self::validExcept($source['except']) || ($source['measure'] ?? 'total') !== 'total') {
                return 'except is a list of 1 to 20 funds, with the measure total.';
            }
            $known = collect($funds)->pluck('key')->all();
            if (array_diff($source['except'], $known) !== []) {
                return 'unknown fund in except.';
            }
        }
        if (isset($source['kind']) && ! in_array($source['kind'], ['trust', 'local', 'combined'], true)) {
            return 'kind is trust, local or combined.';
        }
        if (isset($source['group']) && ! collect($funds)->contains(fn ($f) => ($f['group'] ?? null) === $source['group'])) {
            return 'unknown group.';
        }

        return null;
    }

    public static function normaliseSource(array $source): array
    {
        return array_filter([
            'source' => 'treasury',
            'fund' => $source['fund'] ?? null,
            'kind' => $source['kind'] ?? null,
            'group' => $source['group'] ?? null,
            'except' => isset($source['except']) ? array_values(array_unique((array) $source['except'])) : null,
            'measure' => $source['measure'] ?? 'total',
        ], fn ($v) => $v !== null);
    }

    /**
     * The lines of one report: `[{line, fund_key, kind, fund_group, amount, remitted, retained}]` as
     * 4-place strings, from the cash book's fund columns (input cells only, summed with brick/math).
     *
     * @return list<array<string, string|null>>
     */
    public static function lines(array $definition, array $answers): array
    {
        $out = [];
        $groups = [];
        $members = [];
        $pct = 50;
        $places = 4;
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['layout'] ?? null) !== 'repeating_table' || ! isset($section['columns_from'])) {
                continue;
            }
            $pct = (int) ($section['columns_from']['expanded']['combined_local_pct'] ?? $pct);
            // L319.4: the version's own places for the shares (the currency's; 4 before L319).
            $places = max(0, min(4, (int) ($section['columns_from']['expanded']['share_places'] ?? $places)));
            $rows = array_filter((array) ($answers[$section['key']] ?? []), fn ($r, $i) => is_int($i) && is_array($r), ARRAY_FILTER_USE_BOTH);
            foreach ($section['columns'] ?? [] as $column) {
                $fund = FundExpansion::fundOf($column);
                $slot = isset($column['local_slot']) ? (int) $column['local_slot'] : null;
                if ($fund === null && $slot === null) {
                    continue;
                }
                $sum = BigDecimal::zero();
                foreach ($rows as $row) {
                    $sum = $sum->plus(GiverRows::decimal($row[$column['key']] ?? null));
                }
                $kind = $fund['kind'] ?? 'local';
                $key = $fund['key'] ?? 'local_'.$slot;
                $group = $fund['group'] ?? null;
                [$remitted, $retained] = match ($kind) {
                    'trust' => [$sum, BigDecimal::zero()],
                    'combined' => self::split($sum, $pct, $places),
                    default => [BigDecimal::zero(), $sum],
                };
                $out[$key] = ['line' => TreasuryWeekTotal::LINE_FUND, 'fund_key' => $key, 'kind' => $kind, 'fund_group' => $group,
                    'amount' => (string) $sum->toScale(4), 'remitted' => (string) $remitted->toScale(4), 'retained' => (string) $retained->toScale(4)];
                if ($kind === 'combined' && $group !== null) {
                    $groups[$group] = ($groups[$group] ?? BigDecimal::zero())->plus($sum);
                    $members[$group][$key] = $sum;
                }
            }
            break;
        }
        foreach ($groups as $group => $sum) {
            // L321.2: the group line is rounded once; its funds' remitted lines are allotted from it.
            [[$remitted, $retained], $funds] = self::splitGroup($members[$group], $pct, $places);
            foreach ($funds as $key => [$fundRemitted, $fundRetained]) {
                $out[$key]['remitted'] = (string) $fundRemitted->toScale(4);
                $out[$key]['retained'] = (string) $fundRetained->toScale(4);
            }
            $out['group:'.$group] = ['line' => TreasuryWeekTotal::LINE_GROUP, 'fund_key' => $group, 'kind' => 'combined', 'fund_group' => $group,
                'amount' => (string) $sum->toScale(4), 'remitted' => (string) $remitted->toScale(4), 'retained' => (string) $retained->toScale(4)];
        }

        return array_values($out);
    }

    /**
     * [remitted, local] of a combined sum: remitted = round(sum × (100 − pct) / 100, places), half away
     * from zero as the formula's round(); local = the rest, so the two add up (L304.3, L319.4).
     */
    public static function split(BigDecimal|string $sum, int $pct, int $places = 4): array
    {
        $sum = BigDecimal::of($sum);
        $remitted = $sum->multipliedBy(100 - $pct)->dividedBy(100, max(0, min(4, $places)), RoundingMode::HalfUp);

        return [$remitted, $sum->minus($remitted)];
    }

    /**
     * L321.2: a combined group's split and its funds' lines. The group's remitted share is rounded
     * once (split()); each fund's share is rounded down to `places` and the units left go one each to
     * the funds with the largest fractional part, ties in the fund list's order (largest remainder),
     * so the funds' remitted lines add up to the group's. A fund's local line is its total less its
     * remitted line. At 4 places (versions before L319) each fund is split on its own, as before.
     *
     * @param  array<string, BigDecimal>  $sums  the group's fund totals by fund key, in the fund list's order
     * @return array{0: array{0: BigDecimal, 1: BigDecimal}, 1: array<string, array{0: BigDecimal, 1: BigDecimal}>}
     */
    public static function splitGroup(array $sums, int $pct, int $places = 4): array
    {
        $places = max(0, min(4, $places));
        $total = array_reduce($sums, fn (BigDecimal $carry, BigDecimal $sum) => $carry->plus($sum), BigDecimal::zero());
        $group = self::split($total, $pct, $places);
        $own = array_map(fn (BigDecimal $sum) => self::split($sum, $pct, $places), $sums);
        if ($places >= 4 || count($sums) < 2) {
            return [$group, $own];
        }
        $unit = BigDecimal::one()->withPointMovedLeft($places);
        $floors = [];
        $fractions = [];
        $left = $group[0];
        foreach ($sums as $key => $sum) {
            $exact = $sum->multipliedBy(100 - $pct)->dividedBy(100, 8, RoundingMode::HalfUp);
            $floors[$key] = $exact->toScale($places, RoundingMode::Floor);
            $fractions[$key] = $exact->minus($floors[$key]);
            $left = $left->minus($floors[$key]);
        }
        $units = $left->dividedBy($unit, 0, RoundingMode::HalfUp)->toInt();
        if ($units < 0 || $units > count($sums)) {
            return [$group, $own]; // not reached for amounts of one sign
        }
        $order = array_flip(array_map('strval', array_keys($sums)));
        $ranked = array_map('strval', array_keys($sums));
        usort($ranked, fn (string $a, string $b) => $fractions[$b]->compareTo($fractions[$a]) ?: $order[$a] <=> $order[$b]);
        foreach (array_slice($ranked, 0, $units) as $key) {
            $floors[$key] = $floors[$key]->plus($unit);
        }
        $funds = [];
        foreach ($sums as $key => $sum) {
            $funds[$key] = [$floors[$key], $sum->minus($floors[$key])];
        }

        return [$group, $funds];
    }

    /** L307.1: a final weekly report (both confirmations) writes its week totals, replacing older ones. */
    public static function writeFinal(Submission $submission): void
    {
        $submission->loadMissing(['formVersion', 'period', 'church']);
        $definition = (array) ($submission->formVersion?->definition ?? []);
        if ($submission->church_id === null || ! self::isWeekly($definition)) {
            return;
        }
        $lines = self::lines($definition, (array) $submission->answers);
        $version = (int) ($submission->revisions()->max('version') ?? 0);
        $currency = self::currency((int) $submission->conference_id);
        $sabbath = GiverRows::sabbathOf($submission->period);
        DB::transaction(function () use ($submission, $lines, $version, $currency, $sabbath) {
            TreasuryWeekTotal::query()->where('submission_id', $submission->id)->delete();
            foreach ($lines as $line) {
                TreasuryWeekTotal::query()->create($line + [
                    'conference_id' => $submission->conference_id, 'church_id' => $submission->church_id,
                    'district_id' => $submission->district_id, 'submission_id' => $submission->id,
                    'revision_version' => $version, 'sabbath_on' => $sabbath, 'currency_code' => $currency,
                    'is_final' => true, 'finalised_at' => $submission->finalised_at ?? now(),
                ]);
            }
        });
    }

    /** An edit or a return that clears a confirmation: the totals stay, not final (L307.1). */
    public static function markNotFinal(Submission $submission): void
    {
        TreasuryWeekTotal::query()->where('submission_id', $submission->id)->update(['is_final' => false]);
    }

    /** A weekly cash book: a repeating table whose fund columns come from the setting. */
    public static function isWeekly(array $definition): bool
    {
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['layout'] ?? null) === 'repeating_table' && isset($section['columns_from'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sum of the final week totals of some churches whose Sabbath falls in [from, to], for a
     * selector `{fund|kind|group|except}` and a measure. `value` is a 4-place string.
     *
     * @param  list<int>  $churchIds
     * @return array{value: string, weeks: int}
     */
    public static function sum(array $churchIds, string $from, string $to, array $selector, string $measure = 'total'): array
    {
        if ($churchIds === []) {
            return ['value' => '0.0000', 'weeks' => 0];
        }
        $base = fn () => TreasuryWeekTotal::query()->where('is_final', true)->whereIn('church_id', $churchIds)
            ->whereBetween('sabbath_on', [$from, $to]);
        $column = match ($measure) {
            'remitted' => 'remitted',
            'local' => 'retained',
            default => 'amount',
        };
        $query = $base();
        self::select($query, $selector, $measure);
        $value = (string) ($query->sum($column) ?? '0');
        $weeks = (int) $base()->distinct()->count('submission_id');

        return ['value' => (string) BigDecimal::of($value === '' ? '0' : $value)->toScale(4, RoundingMode::HalfUp), 'weeks' => $weeks];
    }

    /**
     * Which lines a selector and measure read. A total reads the fund lines; a remitted or local share
     * reads the fund lines of trust and local funds and the group lines of combined funds, so the
     * group's rounding is the paper's.
     */
    public static function select(Builder $query, array $selector, string $measure): void
    {
        // D99 (L342.5): every fund line except the funds named (the trust, combined and local funds and
        // the church's own columns). Only with `total` (the validators refuse it with a share).
        if (isset($selector['except'])) {
            $query->where('line', TreasuryWeekTotal::LINE_FUND)->whereNotIn('fund_key', array_values((array) $selector['except']));

            return;
        }
        if (isset($selector['fund'])) {
            $query->where('line', TreasuryWeekTotal::LINE_FUND)->where('fund_key', $selector['fund']);

            return;
        }
        if (isset($selector['group'])) {
            $query->where('line', TreasuryWeekTotal::LINE_GROUP)->where('fund_key', $selector['group']);

            return;
        }
        $kind = $selector['kind'] ?? null;
        if ($kind === 'combined') {
            $query->where('line', TreasuryWeekTotal::LINE_GROUP);

            return;
        }
        if ($measure === 'total') {
            $query->where('line', TreasuryWeekTotal::LINE_FUND)->when($kind !== null, fn ($q) => $q->where('kind', $kind));

            return;
        }
        if ($kind !== null) {
            $query->where('line', TreasuryWeekTotal::LINE_FUND)->where('kind', $kind);

            return;
        }
        $query->where(fn ($q) => $q->where(fn ($f) => $f->where('line', TreasuryWeekTotal::LINE_FUND)->where('kind', '!=', 'combined'))
            ->orWhere('line', TreasuryWeekTotal::LINE_GROUP));
    }

    /**
     * The funds of the setting in its order, keyed by fund key, labelled in the reader's language
     * (English when the label has none).
     *
     * @return array<string, array{fund: string, kind: string, group: ?string, label: string, order: int}>
     */
    public static function funds(int $conferenceId): array
    {
        $locale = app()->getLocale();
        $out = [];
        foreach (collect((array) Settings::instance()->get('money.fund_columns', $conferenceId))->sortBy('order') as $fund) {
            if (! is_array($fund) || ! isset($fund['key'])) {
                continue;
            }
            $label = $fund['label'] ?? $fund['key'];
            $out[(string) $fund['key']] = [
                'fund' => (string) $fund['key'], 'kind' => (string) ($fund['kind'] ?? 'trust'), 'group' => isset($fund['group']) ? (string) $fund['group'] : null,
                'label' => is_array($label) ? (string) ($label[$locale] ?? $label['en'] ?? $fund['key']) : (string) $label,
                'order' => (int) ($fund['order'] ?? 0),
            ];
        }

        return $out;
    }

    /** A fund key's label: the setting's, "Local fund <n>" for a church's own column, "Combined Offerings" for a group. */
    public static function label(string $key, array $funds, string $line = TreasuryWeekTotal::LINE_FUND): string
    {
        if ($line === TreasuryWeekTotal::LINE_GROUP) {
            return __('cuc.treasury.combined');
        }
        if (isset($funds[$key])) {
            return $funds[$key]['label'];
        }
        if (preg_match('/^local_(\d+)$/', $key, $m) === 1) {
            return __('cuc.treasury.local_fund', ['n' => $m[1]]);
        }

        return $key;
    }

    /**
     * Fund keys in the setting's order, then the local columns by number, then any other key.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function order(array $keys, array $funds): array
    {
        $rank = function (string $key) use ($funds): array {
            if (isset($funds[$key])) {
                return [0, $funds[$key]['order'], $key];
            }

            return preg_match('/^local_(\d+)$/', $key, $m) === 1 ? [1, (int) $m[1], $key] : [2, 0, $key];
        };
        $keys = array_values(array_unique($keys));
        usort($keys, fn ($a, $b) => $rank($a) <=> $rank($b));

        return $keys;
    }

    /** The lines that carry a remitted or a local share once (L307): the non-combined fund lines and the group lines. */
    public static function shareLines(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where(fn ($f) => $f->where('line', TreasuryWeekTotal::LINE_FUND)->where('kind', '!=', 'combined'))
            ->orWhere('line', TreasuryWeekTotal::LINE_GROUP));
    }

    /** The churches of a list that are live on a date (L307.4). @return list<int> */
    public static function liveChurchIds(array $churchIds, string $on): array
    {
        return Church::query()->whereIn('id', $churchIds)->whereNotNull('treasury_live_from')
            ->where('treasury_live_from', '<=', $on)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function currency(int $conferenceId): string
    {
        return (string) (Settings::instance()->get('money.default_currency', $conferenceId) ?? '');
    }
}
