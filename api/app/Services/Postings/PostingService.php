<?php

namespace App\Services\Postings;

use App\Exceptions\AppException;
use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\EditRequest;
use App\Models\Posting;
use App\Models\User;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Support\Access;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Opening, ending and transferring postings (D31). Roles follow postings: opening a posting assigns
 * its role, ending the last posting of that kind removes it. Every change is audited.
 */
final class PostingService
{
    /**
     * Open a posting. Breaking the usual pattern answers 409 posting_warnings unless acknowledged.
     *
     * @param  array<string, mixed>  $attributes  user_id, post_type, position, district_id?, church_id?, zone_id?, department_id?, starts_on?, ends_on?, status?
     */
    public static function open(array $attributes, ?User $actor, bool $acknowledge = false): Posting
    {
        $posting = new Posting(self::normalise($attributes));
        self::validate($posting, $actor);
        $warnings = PostingRules::warningsFor($posting);
        if ($warnings !== [] && ! $acknowledge) {
            throw new AppException(409, 'posting_warnings', details: ['warnings' => $warnings]);
        }

        return DB::transaction(function () use ($posting, $actor, $warnings) {
            $posting->save();
            if ($posting->status === 'active') {
                self::assignRole($posting->user, self::roleFor($posting));
            }
            AuditLogger::record('posting.open', $posting->conference_id, $actor?->id, 'posting', $posting->id, [
                'user_id' => $posting->user_id, 'post_type' => $posting->post_type, 'position' => $posting->position,
                'target' => self::target($posting), 'starts_on' => $posting->starts_on?->toDateString(),
                'acknowledged_warnings' => $warnings,
            ]);

            $posting->warnings = $warnings;

            return $posting;
        });
    }

    /**
     * End a posting on a date (kept as history). Ending on or before today ends it now. When no one
     * else holds the post after that date, the returned posting carries the `post_vacant` warning
     * (D31: a warning, never a block).
     */
    public static function end(Posting $posting, ?string $endsOn, ?User $actor, ?string $reason = null): Posting
    {
        $endsOn ??= ConferenceClock::today();

        return DB::transaction(function () use ($posting, $endsOn, $actor, $reason) {
            $posting->ends_on = $endsOn;
            $posting->ended_by = $actor?->id;
            $posting->end_reason = $reason;
            if ($endsOn <= ConferenceClock::today()) {
                $posting->status = 'ended';
            }
            $posting->save();
            if ($posting->status === 'ended') {
                self::dropRoleIfLast($posting);
            }
            $posting->warnings = PostingRules::vacantAfter($posting, $endsOn) ? [PostingRules::POST_VACANT] : [];
            AuditLogger::record('posting.end', $posting->conference_id, $actor?->id, 'posting', $posting->id, [
                'user_id' => $posting->user_id, 'ends_on' => $endsOn, 'reason' => $reason, 'warnings' => $posting->warnings,
            ]);

            return $posting;
        });
    }

    /**
     * D31 transfer tool: end one posting and open the same post for another person, in one
     * transaction. Drafts and pending reports belong to the subject, so the new holder sees them at
     * once; the old holder's open edit requests move to the new holder.
     *
     * @param  array{ends_on: string, to_user_id: int, starts_on: string, position?: string, church_id?: int}  $input
     */
    public static function transfer(Posting $from, array $input, User $actor, bool $acknowledge = false): Posting
    {
        return DB::transaction(function () use ($from, $input, $actor, $acknowledge) {
            self::end($from, $input['ends_on'], $actor, 'transfer');
            $to = self::open([
                'user_id' => $input['to_user_id'],
                'post_type' => $from->post_type,
                'position' => $input['position'] ?? $from->position,
                'district_id' => $from->district_id,
                'church_id' => $input['church_id'] ?? $from->church_id,
                'zone_id' => $from->zone_id,
                'department_id' => $from->department_id,
                'starts_on' => $input['starts_on'],
                'handover_from_id' => $from->id,
            ], $actor, $acknowledge);
            EditRequest::query()->where('requested_by', $from->user_id)->where('status', 'pending')
                ->update(['requested_by' => $to->user_id]);
            AuditLogger::record('posting.transfer', $from->conference_id, $actor->id, 'posting', $to->id, [
                'from_posting_id' => $from->id, 'from_user_id' => $from->user_id, 'to_user_id' => $to->user_id,
            ]);

            return $to;
        });
    }

    /** Nightly: active postings whose end date has passed are marked ended and their roles synced. */
    public static function expire(): int
    {
        $today = ConferenceClock::today();
        $expired = Posting::query()->where('status', 'active')->whereNotNull('ends_on')->where('ends_on', '<', $today)->get();
        foreach ($expired as $posting) {
            $posting->update(['status' => 'ended']);
            self::dropRoleIfLast($posting);
        }

        return $expired->count();
    }

    /** The role a posting confers (D38: a station director is a zone_leader posted to a station). */
    public static function roleFor(Posting $posting): string
    {
        return match ($posting->post_type) {
            Posting::TYPE_DISTRICT => $posting->position === Posting::ASSOCIATE_PASTOR ? Access::ASSOCIATE_PASTOR : Access::DISTRICT_PASTOR,
            Posting::TYPE_CHURCH => Access::CHURCH_TREASURER,
            Posting::TYPE_ZONE => Access::ZONE_LEADER,
            default => self::unitRole($posting),
        };
    }

    public static function assignRole(User $user, string $role): void
    {
        self::withTeam($user, function () use ($user, $role) {
            $user->unsetRelation('roles');
            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        });
    }

    private static function unitRole(Posting $posting): string
    {
        $unit = Department::query()->find($posting->department_id);
        if ($unit?->isOffice() && in_array($unit->key, Access::OFFICERS, true)) {
            return $unit->key;
        }

        return Access::DEPARTMENTAL_DIRECTOR;
    }

    private static function dropRoleIfLast(Posting $posting): void
    {
        $role = self::roleFor($posting);
        $user = $posting->user()->first();
        if (! $user) {
            return;
        }
        $stillHolds = Posting::query()->where('user_id', $user->id)->whereKeyNot($posting->id)
            ->where('status', 'active')
            ->get()->contains(fn (Posting $p) => self::roleFor($p) === $role);
        if (! $stillHolds) {
            self::withTeam($user, function () use ($user, $role) {
                $user->unsetRelation('roles');
                if ($user->hasRole($role)) {
                    $user->removeRole($role);
                }
            });
        }
    }

    private static function withTeam(User $user, callable $callback): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($user->conference_id ?? 0);
        try {
            $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }

    /** @param array<string, mixed> $a */
    private static function normalise(array $a): array
    {
        $a['position'] = Posting::normalisePosition((string) ($a['position'] ?? ''));
        $a['status'] ??= 'active';
        $a['starts_on'] ??= ConferenceClock::today();
        if (($a['post_type'] ?? null) === Posting::TYPE_CHURCH && ! empty($a['church_id']) && empty($a['district_id'])) {
            $a['district_id'] = Church::query()->whereKey($a['church_id'])->value('district_id');
        }
        if (($a['post_type'] ?? null) === Posting::TYPE_DISTRICT && ($a['position'] ?? null) !== Posting::ASSOCIATE_PASTOR) {
            $a['church_id'] = null;
        }

        return array_intersect_key($a, array_flip([
            'conference_id', 'user_id', 'post_type', 'position', 'district_id', 'church_id', 'zone_id', 'department_id',
            'status', 'starts_on', 'ends_on', 'handover_from_id', 'claims_zone_leadership', 'legacy_source', 'legacy_id',
        ]));
    }

    /**
     * The shape of a posting, plus D19: an IT admin or system owner never holds a reporting post
     * (DESIGN 1.1; it would give report content and giving outside an intervention, D2, D62), and
     * nobody changes their own postings. Departments take a director or members; offices a holder.
     */
    private static function validate(Posting $p, ?User $actor): void
    {
        $allowed = Posting::POSITIONS[$p->post_type] ?? null;
        if ($allowed === null) {
            throw AppException::invalid('invalid_post_type', 'post_type');
        }
        if (! in_array($p->position, $allowed, true)) {
            throw AppException::invalid('invalid_position', 'position');
        }
        $required = match ($p->post_type) {
            Posting::TYPE_DISTRICT => 'district_id',
            Posting::TYPE_CHURCH => 'church_id',
            Posting::TYPE_ZONE => 'zone_id',
            default => 'department_id',
        };
        if (empty($p->{$required})) {
            throw AppException::invalid('posting_target_required', $required);
        }
        $user = User::query()->find($p->user_id);
        if (! $user || $user->conference_id !== (app(CurrentConference::class)->id() ?? $user->conference_id)) {
            throw AppException::notFound();
        }
        if ($p->post_type === Posting::TYPE_UNIT) {
            $unit = Department::withoutGlobalScope('conference')->where('conference_id', $user->conference_id)->find($p->department_id)
                ?? throw AppException::notFound();
            if (! in_array($p->position, $unit->isOffice() ? Posting::OFFICE_POSITIONS : Posting::DEPARTMENT_POSITIONS, true)) {
                throw AppException::invalid('invalid_position', 'position');
            }
        }
        if ($actor !== null && $actor->id === $user->id) {
            throw AppException::invalid('posting_self', 'user_id');
        }
        if ($user->holdsAdminRole() && in_array(self::roleFor($p), Access::NOT_WITH_IT_ADMIN, true)) {
            throw AppException::invalid('it_admin_role_conflict', 'user_id');
        }
        $p->conference_id ??= $user->conference_id;
        self::assertPostListed($p);
    }

    /**
     * No new posting to retired structure (L83): the district, church or zone may not be retired on
     * the posting's first day (or today, when that is later).
     */
    private static function assertPostListed(Posting $p): void
    {
        $starts = $p->starts_on instanceof \DateTimeInterface ? $p->starts_on->format('Y-m-d') : (string) $p->starts_on;
        $on = max(ConferenceClock::today($p->conference_id), $starts);
        foreach ([[District::class, 'district_id'], [Church::class, 'church_id'], [Zone::class, 'zone_id']] as [$model, $field]) {
            if (empty($p->{$field})) {
                continue;
            }
            $item = $model::withoutGlobalScope('conference')->where('conference_id', $p->conference_id)->find($p->{$field});
            if ($item?->isRetiredOn($on)) {
                throw AppException::invalid('item_retired', $field);
            }
        }
    }

    private static function target(Posting $p): ?int
    {
        return $p->district_id ?? $p->church_id ?? $p->zone_id ?? $p->department_id;
    }
}
