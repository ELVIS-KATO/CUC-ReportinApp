<?php

namespace App\Policies;

use App\Models\Church;
use App\Models\User;
use App\Services\Treasury\TreasuryAccess;
use App\Support\Access;

/** D2, D24, D29, D51: who reads members' giving by name, who renames a church. */
class ChurchPolicy
{
    /**
     * Giving by name: the church's treasurer or assistant, the pastor or an associate of its
     * district, and the officers. Never directors, zone leaders, the station director, the IT admin,
     * officer assistants or delegates. Phase 11 (D51, L310.3): and the church auditors assigned to
     * the church today. Final finish (D101 Q33, L342.3): and the system owners, read-only.
     */
    public function viewGiving(User $user, Church $church): bool
    {
        if (! $user->hasPermissionTo('giving.view')) {
            return false;
        }
        if ($user->currentChurchIds()->contains((int) $church->id)) {
            return true;
        }
        if ($user->currentDistrictIds()->contains((int) $church->district_id)) {
            return true;
        }
        if ($user->hasAnyRole(Access::GIVING_CONFERENCE_WIDE)) {
            return true;
        }

        return TreasuryAccess::isAuditorOf($user, (int) $church->id);
    }

    /**
     * The rest of the register (G2: the check ChurchController made inline): the IT admin anywhere,
     * a pastor (`structure.rename`) in their own district. Officers only rename (D19, D29).
     */
    public function maintain(User $user, Church $church): bool
    {
        return self::maintainsDistrict($user, (int) $church->district_id);
    }

    /** maintain() for a district, as adding a church to it needs. */
    public static function maintainsDistrict(User $user, int $districtId): bool
    {
        return $user->hasPermissionTo('structure.manage')
            || ($user->hasPermissionTo('structure.rename') && $user->currentDistrictIds()->contains($districtId));
    }

    /** Officers and the IT admin rename any church; a pastor the churches of their own district. */
    public function rename(User $user, Church $church): bool
    {
        return self::renamesInDistrict($user, (int) $church->district_id);
    }

    /** rename() for every church of a district, as the district page's `can.rename_churches` needs (L234.7). */
    public static function renamesInDistrict(User $user, int $districtId): bool
    {
        if (! $user->hasPermissionTo('structure.rename')) {
            return false;
        }
        if ($user->hasPermissionTo('reports.view.all') || $user->hasPermissionTo('structure.manage')) {
            return true;
        }

        return $user->currentDistrictIds()->contains($districtId);
    }
}
