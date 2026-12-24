<?php

namespace App\Services\Postings;

use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\Posting;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The usual pattern of posts (D31, D38, D63) as soft rules: nothing is blocked, a posting that breaks
 * the pattern returns warning codes, and "Postings to fix" lists every post with too few or too many
 * holders.
 */
final class PostingRules
{
    public const POST_VACANT = 'post_vacant';

    public const POST_OVER_FILLED = 'post_over_filled';

    public const ASSOCIATE_WITHOUT_CHURCH = 'associate_without_church';

    public const STATION_DIRECTOR_HAS_DISTRICT = 'station_director_has_district';

    public const ZONE_LEADER_WITHOUT_PASTORATE = 'zone_leader_without_pastorate';

    public const CHURCH_OUTSIDE_DISTRICT = 'church_outside_district';

    public const EXPIRED_BUT_ACTIVE = 'expired_but_active';

    public const POST_RETIRED = 'post_retired';

    /**
     * Warning codes for a posting about to be saved (not yet stored). Other holders are counted over
     * the draft's own dates (D31): an active posting whose [starts_on, ends_on] overlaps the draft's
     * (an open end meaning "until further notice"), so a handover dated end-of-January / first of
     * February is not an overlap, and a future-dated duplicate is.
     *
     * @return list<string>
     */
    public static function warningsFor(Posting $draft): array
    {
        $warnings = [];
        $others = fn () => self::overlapping($draft)->where('post_type', $draft->post_type)
            ->where('position', $draft->position)->where('user_id', '!=', $draft->user_id)
            ->when($draft->exists, fn ($q) => $q->whereKeyNot($draft->id));

        switch ($draft->post_type) {
            case Posting::TYPE_DISTRICT:
                $limit = self::usual('district', $draft->position);
                if ($limit !== null && $others()->where('district_id', $draft->district_id)->count() >= $limit) {
                    $warnings[] = self::POST_OVER_FILLED;
                }
                if ($draft->position === Posting::ASSOCIATE_PASTOR && ! $draft->church_id) {
                    $warnings[] = self::ASSOCIATE_WITHOUT_CHURCH;
                }
                if ($draft->church_id && (int) Church::query()->whereKey($draft->church_id)->value('district_id') !== (int) $draft->district_id) {
                    $warnings[] = self::CHURCH_OUTSIDE_DISTRICT;
                }
                break;
            case Posting::TYPE_CHURCH:
                $limit = self::usual('church', $draft->position);
                if ($limit !== null && $others()->where('church_id', $draft->church_id)->count() >= $limit) {
                    $warnings[] = self::POST_OVER_FILLED;
                }
                if ($draft->district_id && (int) Church::query()->whereKey($draft->church_id)->value('district_id') !== (int) $draft->district_id) {
                    $warnings[] = self::CHURCH_OUTSIDE_DISTRICT;
                }
                break;
            case Posting::TYPE_ZONE:
                $limit = self::usual('zone', $draft->position);
                if ($limit !== null && $others()->where('zone_id', $draft->zone_id)->count() >= $limit) {
                    $warnings[] = self::POST_OVER_FILLED;
                }
                $pastors = Posting::query()->activePastorate()->where('user_id', $draft->user_id)->exists();
                $isStation = Zone::query()->whereKey($draft->zone_id)->value('type') === 'station';
                if ($isStation && $pastors) {
                    $warnings[] = self::STATION_DIRECTOR_HAS_DISTRICT;
                }
                if (! $isStation && ! $pastors) {
                    $warnings[] = self::ZONE_LEADER_WITHOUT_PASTORATE;
                }
                break;
            case Posting::TYPE_UNIT:
                $kind = Department::query()->whereKey($draft->department_id)->value('kind');
                $limit = $kind === Department::KIND_OFFICE ? self::usual('office', $draft->position) : null;
                if ($limit !== null && $others()->where('department_id', $draft->department_id)->count() >= $limit) {
                    $warnings[] = self::POST_OVER_FILLED;
                }
                break;
        }

        return array_values(array_unique($warnings));
    }

    /**
     * True when, after a posting ends on $endsOn, no other active posting holds the same post (same
     * type, target and position) on the following day: the post is left vacant.
     */
    public static function vacantAfter(Posting $ended, string $endsOn): bool
    {
        $column = match ($ended->post_type) {
            Posting::TYPE_DISTRICT => 'district_id',
            Posting::TYPE_CHURCH => 'church_id',
            Posting::TYPE_ZONE => 'zone_id',
            default => 'department_id',
        };
        $day = Carbon::parse($endsOn)->addDay()->toDateString();

        return ! Posting::query()->where('status', 'active')->whereKeyNot($ended->id)
            ->where('post_type', $ended->post_type)->where('position', $ended->position)
            ->where($column, $ended->{$column})
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $day))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))
            ->exists();
    }

    /** Active postings whose dates overlap the draft's [starts_on, ends_on] (null = open). */
    private static function overlapping(Posting $draft): Builder
    {
        $start = $draft->starts_on?->toDateString() ?? ConferenceClock::today();
        $end = $draft->ends_on?->toDateString();

        return Posting::query()->where('status', 'active')
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $start))
            ->when($end !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('starts_on')->orWhere('starts_on', '<=', $end)));
    }

    /**
     * Every post with no holder or more than the usual number, associates without a church and rows
     * still marked active after their end date. One grouped query per post type.
     *
     * @return list<array{post_type: string, target: array{id: int, name: string}, position: string, holders: int, expected: int, code: string}>
     */
    public static function toFix(): array
    {
        $out = [];
        $today = ConferenceClock::today();
        $count = fn (string $type, string $column, string $position) => Posting::query()->current()
            ->where('post_type', $type)->where('position', $position)
            ->groupBy($column)->select($column, DB::raw('count(*) as n'))->pluck('n', $column);

        // Retired zones, districts and churches have no post to fill (L19).
        $listedDistricts = StructureTimeline::listedDistrictIds($today);
        $posts = [
            ['zone', 'zone_id', 'zone_leader', Zone::query()->whereIn('id', StructureTimeline::listedZoneIds($today))->orderBy('sort')->get(['id', 'name'])],
            ['district', 'district_id', 'district_pastor', District::query()->whereIn('id', $listedDistricts)->orderBy('name')->get(['id', 'name'])],
            ['church', 'church_id', 'church_treasurer', Church::query()->whereIn('id', StructureTimeline::churchIdsOf($listedDistricts, $today))->orderBy('name')->get(['id', 'name'])],
            ['unit', 'department_id', 'holder', Department::query()->where('kind', Department::KIND_OFFICE)->orderBy('sort')->get(['id', 'name'])],
        ];
        foreach ($posts as [$type, $column, $position, $targets]) {
            $holders = $count($type, $column, $position);
            $expected = self::usual($type === 'unit' ? 'office' : $type, $position) ?? 1;
            foreach ($targets as $target) {
                $n = (int) ($holders[$target->id] ?? 0);
                if ($n === 0 || $n > $expected) {
                    $out[] = [
                        'post_type' => $type, 'target' => ['id' => $target->id, 'name' => $target->name],
                        'position' => $position, 'holders' => $n, 'expected' => $expected,
                        'code' => $n === 0 ? self::POST_VACANT : self::POST_OVER_FILLED,
                    ];
                }
            }
        }

        $associates = Posting::query()->current()->where('post_type', Posting::TYPE_DISTRICT)
            ->where('position', Posting::ASSOCIATE_PASTOR)->whereNull('church_id')->with(['district:id,name', 'user:id,name'])->get();
        foreach ($associates as $p) {
            $out[] = [
                'post_type' => 'district', 'target' => ['id' => (int) $p->district_id, 'name' => (string) $p->district?->name],
                'position' => Posting::ASSOCIATE_PASTOR, 'holders' => 1, 'expected' => 1,
                'code' => self::ASSOCIATE_WITHOUT_CHURCH, 'posting_id' => $p->id, 'user' => $p->user?->name,
            ];
        }
        // A church moved to another district leaves postings that still name the old one (D31, L18).
        $outside = Posting::query()->current()->whereNotNull('church_id')->whereNotNull('district_id')
            ->whereIn('post_type', [Posting::TYPE_DISTRICT, Posting::TYPE_CHURCH])
            ->with(['church:id,name,district_id', 'user:id,name'])->get()
            ->filter(fn (Posting $p) => $p->church && (int) $p->church->district_id !== (int) $p->district_id);
        foreach ($outside as $p) {
            $out[] = [
                'post_type' => $p->post_type, 'target' => ['id' => (int) $p->church_id, 'name' => (string) $p->church?->name],
                'position' => $p->position, 'holders' => 1, 'expected' => 1,
                'code' => self::CHURCH_OUTSIDE_DISTRICT, 'posting_id' => $p->id, 'user' => $p->user?->name,
            ];
        }
        // A current posting whose district, church or zone is retired today (L83): end or transfer it.
        $retired = fn (string $model) => $model::query()->whereNotNull('retired_on')->where('retired_on', '<=', $today)->pluck('name', 'id');
        $retiredBy = ['district_id' => $retired(District::class), 'church_id' => $retired(Church::class), 'zone_id' => $retired(Zone::class)];
        $onRetired = Posting::query()->current()->whereIn('post_type', [Posting::TYPE_DISTRICT, Posting::TYPE_CHURCH, Posting::TYPE_ZONE])
            ->where(function (Builder $q) use ($retiredBy) {
                foreach ($retiredBy as $column => $names) {
                    $q->orWhereIn($column, $names->keys()->all() ?: [0]);
                }
            })->with('user:id,name')->get();
        foreach ($onRetired as $p) {
            $column = collect(['church_id', 'district_id', 'zone_id'])->first(fn ($c) => $p->{$c} !== null && $retiredBy[$c]->has($p->{$c}));
            $out[] = [
                'post_type' => $p->post_type, 'target' => ['id' => (int) $p->{$column}, 'name' => (string) $retiredBy[$column][$p->{$column}]],
                'position' => $p->position, 'holders' => 1, 'expected' => 0,
                'code' => self::POST_RETIRED, 'posting_id' => $p->id, 'user' => $p->user?->name,
            ];
        }
        $expired = Posting::query()->where('status', 'active')->whereNotNull('ends_on')->where('ends_on', '<', $today)->with('user:id,name')->get();
        foreach ($expired as $p) {
            $out[] = [
                'post_type' => $p->post_type, 'target' => ['id' => (int) ($p->district_id ?? $p->church_id ?? $p->zone_id ?? $p->department_id), 'name' => (string) $p->user?->name],
                'position' => $p->position, 'holders' => 1, 'expected' => 0,
                'code' => self::EXPIRED_BUT_ACTIVE, 'posting_id' => $p->id,
            ];
        }

        return $out;
    }

    private static function usual(string $post, string $position): ?int
    {
        $limit = config("cuc.usual_pattern.{$post}.{$position}");

        return $limit === null ? null : (int) $limit;
    }
}
