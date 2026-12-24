<?php

namespace App\Services;

use App\Models\ReferenceCounter;
use Illuminate\Support\Facades\DB;

/**
 * The reference number sequence (L112, D13): per conference and per year, allocated under a row
 * lock on the counter. Two reports sent at the same moment wait for each other on the lock, so
 * they can never get the same number. Called inside the send's transaction: a send that fails
 * after taking a number gives it back with the rollback, so the sequence has no gaps.
 */
final class ReferenceSequence
{
    public static function next(int $conferenceId, int $year): int
    {
        return DB::transaction(function () use ($conferenceId, $year) {
            $query = fn () => ReferenceCounter::withoutGlobalScope('conference')
                ->where('conference_id', $conferenceId)->where('year', $year);

            if (! $query()->exists()) {
                // The first number of a year. A counter created at the same moment by another send
                // is kept (the unique key ignores this insert); both then queue on its lock.
                ReferenceCounter::withoutGlobalScope('conference')->insertOrIgnore([
                    'conference_id' => $conferenceId,
                    'year' => $year,
                    'last_value' => self::highestIssued($conferenceId, $year),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $counter = $query()->lockForUpdate()->firstOrFail();
            $counter->last_value = $counter->last_value + 1;
            $counter->save();

            return $counter->last_value;
        });
    }

    /**
     * The highest sequence already printed in a reference of that conference and period year (the
     * trailing digits), soft-deleted reports included. A year with a counter never needs it.
     */
    private static function highestIssued(int $conferenceId, int $year): int
    {
        $highest = 0;
        DB::table('submissions')
            ->join('periods', 'periods.id', '=', 'submissions.period_id')
            ->where('submissions.conference_id', $conferenceId)
            ->where('periods.year', $year)
            ->whereNotNull('submissions.reference_no')
            ->orderBy('submissions.id')
            ->select(['submissions.id', 'submissions.reference_no'])
            ->chunk(1000, function ($rows) use (&$highest) {
                foreach ($rows as $row) {
                    if (preg_match('/-(\d{1,9})$/', (string) $row->reference_no, $m) === 1) {
                        $highest = max($highest, (int) $m[1]);
                    }
                }
            });

        return $highest;
    }
}
