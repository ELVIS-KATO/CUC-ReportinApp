<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Church;
use App\Models\District;
use App\Models\Posting;
use App\Models\User;
use App\Services\Structure\StructureTimeline;
use App\Support\CurrentConference;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates a PENDING account plus a PENDING posting claim. Nothing is granted until an approver
 * decides. A District Pastor claim on a district that already has an active (or competing pending)
 * District Pastor is accepted but flagged to the approvers; approving it is refused until the post is free.
 */
final class RegistrationService
{
    /**
     * @param  array{name: string, phone: string, email: string, password: string, zone_id: int, district_id: int, position: string, church_id?: ?int}  $input
     * @return array{user: User, flagged_conflict: bool}
     */
    public function register(array $input): array
    {
        $phone = Phone::normalize($input['phone']) ?? throw AppException::invalid('invalid_phone', 'phone');
        $email = mb_strtolower(trim($input['email']));
        $input['position'] = Posting::normalisePosition($input['position']);

        // Public endpoint: no conference in context yet, so the district is read unscoped.
        $district = District::withoutGlobalScope('conference')->with(['zone' => fn ($q) => $q->withoutGlobalScope('conference')])
            ->find($input['district_id']);
        if (! $district || $district->zone_id !== (int) $input['zone_id'] || ! $district->zone
            || ! StructureTimeline::districtListed($district->id, StructureTimeline::today($district->conference_id), $district->conference_id)) {
            throw AppException::invalid('district_not_in_zone', 'district_id');
        }
        $conferenceId = $district->conference_id;

        // D37: treasurers claim one church of the district; their pastors approve them. D24, D25: an
        // associate pastor may name their church (optional, like the IT admin's account form). Either
        // must be a church listed in the chosen district today (not retired, L19).
        $isTreasurer = in_array($input['position'], Posting::TREASURER_POSITIONS, true);
        $isAssociate = $input['position'] === Posting::ASSOCIATE_PASTOR;
        $church = null;
        $associateChurchId = null;
        if ($isTreasurer || ($isAssociate && ! empty($input['church_id']))) {
            $listed = StructureTimeline::churchIds($district->id, StructureTimeline::today($conferenceId), $conferenceId);
            $found = in_array((int) ($input['church_id'] ?? 0), $listed, true)
                ? Church::withoutGlobalScope('conference')->find((int) $input['church_id'])
                : null;
            if (! $found) {
                throw $isTreasurer ? AppException::invalid('church_required', 'church_id') : AppException::invalid('church_not_in_district', 'church_id');
            }
            $isTreasurer ? $church = $found : $associateChurchId = $found->id;
        }

        $exists = User::query()->where('conference_id', $conferenceId)
            ->where(fn ($q) => $q->where('email', $email)->orWhere('phone', $phone))->exists();
        if ($exists) {
            throw AppException::conflict('account_exists');
        }

        try {
            return app(CurrentConference::class)->within($conferenceId, fn () => DB::transaction(function () use ($input, $phone, $email, $district, $conferenceId, $isTreasurer, $church, $associateChurchId) {
                $user = User::query()->create([
                    'conference_id' => $conferenceId,
                    'name' => trim($input['name']),
                    'phone' => $phone,
                    'email' => $email,
                    'password' => $input['password'],
                    'status' => 'pending',
                    'policy_accepted_at' => now(),
                ]);

                $flagged = $input['position'] === 'district_pastor' && Posting::query()
                    ->where('district_id', $district->id)
                    ->where('position', 'district_pastor')
                    ->whereIn('status', ['active', 'pending'])
                    ->exists();

                if ($isTreasurer) {
                    Posting::query()->create([
                        'user_id' => $user->id,
                        'post_type' => Posting::TYPE_CHURCH,
                        'district_id' => $district->id,
                        'church_id' => $church->id,
                        'position' => $input['position'],
                        'status' => 'pending',
                    ]);
                    $approvers = User::query()->where('status', 'approved')
                        ->whereHas('postings', fn ($q) => $q->activePastorate()->where('district_id', $district->id))
                        ->pluck('id')->all();
                    Notifier::send($approvers, $conferenceId, 'registration_pending',
                        ['name' => $user->name, 'district' => $district->name.' · '.$church->name],
                        ['user_id' => $user->id, 'district_id' => $district->id, 'church_id' => $church->id]);
                    AuditLogger::record('auth.register', $conferenceId, $user->id, 'user', $user->id, [
                        'district_id' => $district->id, 'church_id' => $church->id, 'position' => $input['position'],
                    ]);

                    return ['user' => $user, 'flagged_conflict' => false];
                }

                Posting::query()->create([
                    'user_id' => $user->id,
                    'post_type' => Posting::TYPE_DISTRICT,
                    'district_id' => $district->id,
                    'church_id' => $associateChurchId,
                    'position' => $input['position'],
                    // Only a district pastor can carry the zone/station leadership claim.
                    'claims_zone_leadership' => $input['position'] === 'district_pastor'
                        && ! empty($input['claims_zone_leadership']),
                    'status' => 'pending',
                ]);

                Notifier::send(
                    ApproverDirectory::approverIds($conferenceId),
                    $conferenceId,
                    $flagged ? 'posting_conflict' : 'registration_pending',
                    ['name' => $user->name, 'district' => $district->name],
                    ['user_id' => $user->id, 'district_id' => $district->id],
                );
                AuditLogger::record('auth.register', $conferenceId, $user->id, 'user', $user->id, [
                    'district_id' => $district->id, 'church_id' => $associateChurchId, 'position' => $input['position'], 'flagged_conflict' => $flagged,
                ]);

                return ['user' => $user, 'flagged_conflict' => $flagged];
            }));
        } catch (UniqueConstraintViolationException) {
            throw AppException::conflict('account_exists');
        }
    }
}
