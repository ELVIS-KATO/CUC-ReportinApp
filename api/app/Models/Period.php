<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Period extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'periods';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'due_on' => 'date',
        ];
    }

    /**
     * The latest period of each cycle that has started on or before $today (by year, then number:
     * the same row as `where cycle = ? and starts_on <= ? order by year desc, number desc limit 1`),
     * for every cycle at once in one query. Keyed by cycle; a cycle with no started period is absent.
     *
     * @param  iterable<string>  $cycles
     * @return Collection<string, self>
     */
    public static function latestStartedByCycle(iterable $cycles, ?string $today = null): Collection
    {
        $cycles = collect($cycles)->filter()->unique()->values();
        if ($cycles->isEmpty()) {
            return collect();
        }
        $today ??= ConferenceClock::today();
        // number is at most 53 (weeks), so year * 100 + number orders exactly like (year, number).
        $latest = static::query()
            ->whereIn('cycle', $cycles)->where('starts_on', '<=', $today)
            ->groupBy('cycle')
            ->selectRaw('cycle as latest_cycle, max(year * 100 + number) as latest_ord');

        return static::query()
            ->joinSub($latest, 'latest', fn ($join) => $join
                ->on('latest.latest_cycle', '=', 'periods.cycle')
                ->on(DB::raw('periods.year * 100 + periods.number'), '=', 'latest.latest_ord'))
            ->select('periods.*')
            ->get()
            ->keyBy('cycle');
    }
}
