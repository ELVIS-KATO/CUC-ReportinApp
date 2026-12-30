<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Final finish (D100, L342.2): Hope Channel and Hope TV are one fund, "Hope Channel TV Uganda". The
 * key `hope_channel` stays and `hope_tv` is retired wherever it is stored:
 * - each conference's `money.fund_columns`: `hope_tv` leaves the list, `hope_channel` stays (or
 *   `hope_tv` becomes it), active when either was, labelled "Hope Channel TV Uganda" where its
 *   English label is still a seeded one (a label the IT admin changed is kept);
 * - the week totals: a `hope_tv` line becomes a `hope_channel` line, added into the report's
 *   `hope_channel` line when it has one (that line is soft-deleted, never removed);
 * - `dashboard.figures`: a treasury source naming `hope_tv` names `hope_channel`.
 * Stored report answers are not rewritten: a report keeps its version's columns (D45). Frozen
 * constants, no app code. Run once; `down()` changes nothing back (the two lines cannot be split).
 */
return new class extends Migration
{
    private const KEPT = 'hope_channel';

    private const RETIRED = 'hope_tv';

    private const LABEL = 'Hope Channel TV Uganda';

    /** The English labels the seeders gave the two funds. */
    private const SEEDED_LABELS = ['Hope Channel', 'Hope TV'];

    public function up(): void
    {
        DB::transaction(function () {
            $this->foldFundColumns();
            $this->foldWeekTotals();
            $this->foldFigures();
        });
    }

    public function down(): void
    {
        // Nothing to undo safely: the folded lines cannot be split again.
    }

    private function foldFundColumns(): void
    {
        foreach (DB::table('settings')->where('key', 'money.fund_columns')->whereNull('deleted_at')->get(['id', 'value']) as $row) {
            $funds = json_decode((string) $row->value, true);
            if (! is_array($funds) || ! array_is_list($funds)) {
                continue;
            }
            $keys = array_map(fn ($f) => is_array($f) ? ($f['key'] ?? null) : null, $funds);
            $kept = array_search(self::KEPT, $keys, true);
            $retired = array_search(self::RETIRED, $keys, true);
            if ($retired === false && ($kept === false || ! in_array($funds[$kept]['label']['en'] ?? null, self::SEEDED_LABELS, true))) {
                continue;
            }
            $active = fn ($f) => ! is_array($f) || ! array_key_exists('active', $f) || $f['active'] !== false;
            if ($kept === false) {
                // Only hope_tv: it becomes hope_channel.
                $kept = $retired;
                $funds[$kept]['key'] = self::KEPT;
                $retired = false;
            } elseif ($retired !== false) {
                $funds[$kept]['active'] = $active($funds[$kept]) || $active($funds[$retired]);
            }
            if (in_array($funds[$kept]['label']['en'] ?? null, self::SEEDED_LABELS, true)) {
                $funds[$kept]['label']['en'] = self::LABEL;
            }
            if ($retired !== false) {
                unset($funds[$retired]);
            }
            DB::table('settings')->where('id', $row->id)->update([
                'value' => json_encode(array_values($funds), JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
            ]);
        }
    }

    private function foldWeekTotals(): void
    {
        $lines = DB::table('treasury_week_totals')->where('line', 'fund')->where('fund_key', self::RETIRED)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'submission_id', 'amount', 'remitted', 'retained']);
        foreach ($lines as $line) {
            $kept = DB::table('treasury_week_totals')->where('submission_id', $line->submission_id)->where('line', 'fund')
                ->where('fund_key', self::KEPT)->whereNull('deleted_at')->first(['id']);
            if ($kept === null) {
                DB::table('treasury_week_totals')->where('id', $line->id)->update(['fund_key' => self::KEPT, 'updated_at' => now()]);

                continue;
            }
            // DECIMAL(20,4) added in SQL (each bound value cast to the column's type), never through a float.
            DB::update('update treasury_week_totals set amount = amount + cast(? as decimal(20,4)), remitted = remitted + cast(? as decimal(20,4)),'
                .' retained = retained + cast(? as decimal(20,4)), updated_at = ? where id = ?',
                [(string) $line->amount, (string) $line->remitted, (string) $line->retained, now(), $kept->id]);
            DB::table('treasury_week_totals')->where('id', $line->id)->update(['deleted_at' => now(), 'updated_at' => now()]);
        }
    }

    private function foldFigures(): void
    {
        foreach (DB::table('settings')->where('key', 'dashboard.figures')->whereNull('deleted_at')->get(['id', 'value']) as $row) {
            $figures = json_decode((string) $row->value, true);
            if (! is_array($figures)) {
                continue;
            }
            $changed = false;
            foreach ($figures as $name => $source) {
                if (is_array($source) && ($source['source'] ?? null) === 'treasury' && ($source['fund'] ?? null) === self::RETIRED) {
                    $figures[$name]['fund'] = self::KEPT;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('settings')->where('id', $row->id)->update(['value' => json_encode($figures, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            }
        }
    }
};
