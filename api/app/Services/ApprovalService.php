<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Posting;
use App\Models\User;
use App\Services\Postings\PostingRules;
use App\Services\Postings\PostingService;
use App\Support\Access;
use App\Support\ConferenceClock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deciding on registrations (section 11.4, D19, D31, D37). Pastor registrations are decided by the
 * IT admin (users.approve); treasurer registrations by the pastorate of the church's district
 * (treasurers.approve). A post that is already held is shown as a warning, never refused (D31:
 * overlap is allowed during handovers; the to-fix list shows it until resolved).
 */
final class ApprovalService
{
    /** Pastor registrations of the approver's conference waiting for a decision, oldest first. */
    public function pending(User $approver): Collection
    {
        $users = User::query()
            ->where('conference_id', $approver->conference_id)
            ->where('status', 'pending')
            ->whereHas('postings', fn ($q) => $q->where('status', 'pending')->where('post_type', Posting::TYPE_DISTRICT))
            ->with(['postings' => fn ($q) => $q->where('status', 'pending')->with('district.zone')])
            ->oldest()
            ->limit(100)
            ->get();

        $activePastorDistricts = Posting::query()->activePastorate()
            ->where('position', Posting::DISTRICT_PASTOR)->pluck('district_id')->flip();
        $ledZones = Posting::query()->current()->where('post_type', Posting::TYPE_ZONE)->pluck('zone_id')->flip();

        return $users->map(function (User $u) use ($activePastorDistricts, $ledZones) {
            $claim = $u->postings->first();
            $claimsZone = (bool) ($claim?->claims_zone_leadership);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'requested_at' => $u->created_at?->toIso8601String(),
                'district' => $claim?->district?->name,
                'zone' => $claim?->district?->zone?->name,
                'zone_type' => $claim?->district?->zone?->type,
                'position' => $claim?->position,
                // Warnings only (D31): approving adds a second holder until the old one is ended.
                'conflict' => $claim?->position === Posting::DISTRICT_PASTOR && $activePastorDistricts->has($claim->district_id),
                'claims_zone_leadership' => $claimsZone,
                'zone_leadership_conflict' => $claimsZone && $claim?->district?->zone_id !== null
                    && $ledZones->has($claim->district->zone_id),
            ];
        });
    }

    public function approve(User $approver, int $targetId): User
    {
        return DB::transaction(function () use ($approver, $targetId) {
            $target = $this->lockPending($approver, $targetId);

            $claim = Posting::query()->where('user_id', $target->id)->where('status', 'pending')
                ->where('post_type', Posting::TYPE_DISTRICT)->lockForUpdate()->first()
                ?? throw AppException::conflict('no_claim');

            $claim->update(['status' => 'active', 'starts_on' => ConferenceClock::today()]);
            PostingService::assignRole($target, $claim->position === Posting::DISTRICT_PASTOR ? Access::DISTRICT_PASTOR : Access::ASSOCIATE_PASTOR);
            $warnings = PostingRules::warningsFor($claim);
            if ($claim->claims_zone_leadership && $claim->district?->zone_id) {
                $zonePosting = PostingService::open([
                    'conference_id' => $target->conference_id, 'user_id' => $target->id,
                    'post_type' => Posting::TYPE_ZONE, 'position' => Posting::ZONE_LEADER,
                    'zone_id' => $claim->district->zone_id,
                ], $approver, true);
                $warnings = [...$warnings, ...$zonePosting->warnings];
            }
            $target->update(['status' => 'approved', 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => null]);

            Notifier::send([$target->id], $target->conference_id, 'account_approved');
            AuditLogger::record('user.approve', $approver->conference_id, $approver->id, 'user', $target->id, [
                'district_id' => $claim->district_id, 'position' => $claim->position, 'warnings' => array_values(array_unique($warnings)),
            ]);

            return $target;
        });
    }

    public function reject(User $approver, int $targetId, ?string $reason): User
    {
        return DB::transaction(function () use ($approver, $targetId, $reason) {
            $target = $this->lockPending($approver, $targetId);
            // D37: a church treasurer's registration is decided by the district pastorate only
            // (rejectTreasurer); the IT admin may suspend or correct the account, not refuse it.
            $treasurerClaim = Posting::query()->where('user_id', $target->id)->where('status', 'pending')
                ->where('post_type', Posting::TYPE_CHURCH)->exists();
            if ($treasurerClaim) {
                throw AppException::notFound();
            }

            return $this->rejectLocked($approver, $target, $reason);
        });
    }

    // ---- Treasurer registrations (D37) ----

    /** Treasurer claims on churches of the approver's districts. */
    public function pendingTreasurers(User $approver): Collection
    {
        $districts = $approver->currentDistrictIds();

        return Posting::query()->where('status', 'pending')->where('post_type', Posting::TYPE_CHURCH)
            ->whereIn('district_id', $districts)
            ->whereHas('user', fn ($q) => $q->where('status', 'pending'))
            ->with(['user', 'church', 'district'])->oldest()->limit(100)->get()
            ->map(fn (Posting $p) => [
                'id' => $p->user->id,
                'name' => $p->user->name,
                'email' => $p->user->email,
                'phone' => $p->user->phone,
                'requested_at' => $p->user->created_at?->toIso8601String(),
                'district' => $p->district?->name,
                'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
                'position' => $p->position,
                'warnings' => PostingRules::warningsFor($p),
            ])->values();
    }

    public function approveTreasurer(User $approver, int $targetId): User
    {
        return DB::transaction(function () use ($approver, $targetId) {
            $target = $this->lockPending($approver, $targetId);
            $claim = $this->treasurerClaim($approver, $target);
            $warnings = PostingRules::warningsFor($claim);
            $claim->update(['status' => 'active', 'starts_on' => ConferenceClock::today()]);
            PostingService::assignRole($target, Access::CHURCH_TREASURER);
            $target->update(['status' => 'approved', 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => null]);

            Notifier::send([$target->id], $target->conference_id, 'account_approved');
            AuditLogger::record('user.approve', $approver->conference_id, $approver->id, 'user', $target->id, [
                'church_id' => $claim->church_id, 'position' => $claim->position, 'warnings' => $warnings,
            ]);

            return $target;
        });
    }

    public function rejectTreasurer(User $approver, int $targetId, ?string $reason): User
    {
        return DB::transaction(function () use ($approver, $targetId, $reason) {
            $target = $this->lockPending($approver, $targetId);
            $this->treasurerClaim($approver, $target);

            return $this->rejectLocked($approver, $target, $reason);
        });
    }

    private function treasurerClaim(User $approver, User $target): Posting
    {
        $claim = Posting::query()->where('user_id', $target->id)->where('status', 'pending')
            ->where('post_type', Posting::TYPE_CHURCH)->lockForUpdate()->first()
            ?? throw AppException::notFound();
        if (! $approver->currentDistrictIds()->contains((int) $claim->district_id)) {
            throw AppException::forbidden();
        }

        return $claim;
    }

    private function rejectLocked(User $approver, User $target, ?string $reason): User
    {
        Posting::query()->where('user_id', $target->id)->where('status', 'pending')->update(['status' => 'rejected']);
        $target->update(['status' => 'rejected', 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => $reason]);

        Notifier::send([$target->id], $target->conference_id, 'account_rejected', [
            'reason' => $reason ?: __('cuc.defaults.rejection_reason'),
        ]);
        AuditLogger::record('user.reject', $approver->conference_id, $approver->id, 'user', $target->id, ['reason' => $reason]);

        return $target;
    }

    private function lockPending(User $approver, int $targetId): User
    {
        if ($targetId === $approver->id) {
            throw AppException::forbidden('own_registration');
        }
        $target = User::query()->where('conference_id', $approver->conference_id)->lockForUpdate()->find($targetId)
            ?? throw AppException::notFound();
        if ($target->status !== 'pending') {
            throw new AppException(409, 'already_decided', ['status' => $target->status]);
        }

        return $target;
    }
}
