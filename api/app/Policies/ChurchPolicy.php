<?php

namespace App\Policies;

use App\Models\Church;
use App\Models\User;
use App\Support\Access;

/** D2, D24, D29, D51: who reads members' giving by name, who renames a church. */
class ChurchPolicy
{
    /**
     * Giving by name: the church's treasurer or assistant, the pastor or an associate of its
     * district, and the officers. Never directors, zone leaders, the station director, the IT admin,
     * system owners, officer assistants or delegates. Auditors arrive in p11 (D51) and get false here.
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

        return $user->hasAnyRole(Access::OFFICERS);
    }

    /** Officers and the IT admin rename any church; a pastor the churches of their own district. */
    public function rename(User $user, Church $church): bool
    {
        if (! $user->hasPermissionTo('structure.rename')) {
            return false;
        }
        if ($user->hasPermissionTo('reports.view.all') || $user->hasPermissionTo('structure.manage')) {
            return true;
        }

        return $user->currentDistrictIds()->contains((int) $church->district_id);
    }
}
