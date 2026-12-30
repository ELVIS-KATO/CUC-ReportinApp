<?php

namespace App\Services\Treasury;

use App\Models\AuditorAssignment;
use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\User;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use Illuminate\Support\Facades\Gate;

/**
 * Who reaches a church's treasury records (D2, D24, D51, D63, L303.3, L310.3). One place for the
 * questions the givers list, the cash book, the register, findings and the workspace ask:
 * - the D2 roles of the church (ChurchPolicy::viewGiving: its treasurers, its district's pastorate,
 *   the officers) and the auditors assigned to it on the day;
 * - the church's own treasurers (who add givers, answer findings, attach slips);
 * - the district's pastorate (who confirm merges, findings and local funds).
 */
final class TreasuryAccess
{
    /**
     * The churches of an auditor's live assignments on $on (default today): church assignments, and
     * a district assignment's churches as they are on that day (L310.2). Empty without
     * `audit.periods.mark` (the auditor's own permission), so an ended role reads nothing.
     *
     * @return list<int>
     */
    public static function auditedChurchIds(User $user, ?string $on = null): array
    {
        if (! $user->hasPermissionTo('audit.periods.mark')) {
            return [];
        }
        $on ??= ConferenceClock::today($user->conference_id);

        return $user->rememberPosting('audited_churches:'.$on, function () use ($user, $on) {
            // L310.2: only a confirmed assignment grants anything.
            $live = AuditorAssignment::query()->where('user_id', $user->id)->whereNotNull('confirmed_at')
                ->where('starts_on', '<=', $on)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $on))
                ->get(['church_id', 'district_id']);
            $ids = $live->pluck('church_id')->filter()->map(fn ($id) => (int) $id)->all();
            $districts = $live->pluck('district_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            if ($districts !== []) {
                $ids = [...$ids, ...StructureTimeline::churchIdsOf($districts, $on, (int) $user->conference_id)];
            }

            return array_values(array_unique(array_map('intval', $ids)));
        });
    }

    public static function isAuditorOf(User $user, int $churchId, ?string $on = null): bool
    {
        return in_array($churchId, self::auditedChurchIds($user, $on), true);
    }

    /** D2 + D51: may read members' giving of this church. */
    public static function readsGiving(User $user, Church $church): bool
    {
        return Gate::forUser($user)->allows('viewGiving', $church);
    }

    /** The givers list (L303.3): `givers.view` within the D2 and auditor scope. */
    public static function readsGivers(User $user, Church $church): bool
    {
        return $user->hasPermissionTo('givers.view') && self::readsGiving($user, $church);
    }

    /** The church's treasurer or assistant today (D63). */
    public static function isTreasurerOf(User $user, int $churchId): bool
    {
        return $user->hasPermissionTo('reports.fill.church') && $user->currentChurchIds()->contains($churchId);
    }

    /** The district pastor or an associate of the church's district today (D3, D24). */
    public static function isPastorOf(User $user, Church $church): bool
    {
        return $user->hasPermissionTo('reports.sign_off') && $user->currentDistrictIds()->contains((int) $church->district_id);
    }

    /**
     * L308, L315.5.10: who reads the Sabbath collections analysis of a district (null: of any):
     * the workspace, a pastor or associate of the district, an auditor of one of its churches, and
     * a member of the unit that owns a weekly treasury form. Never an IT admin (D37); a system owner
     * reads it in the conference it reads reports of (D101, L342.3).
     */
    public static function readsAnalysis(User $user, ?District $district = null): bool
    {
        if ($user->can('treasury.workspace')) {
            return true;
        }
        $reading = $user->ownerReadingConferenceId();
        if ($reading !== null) {
            return $district === null || (int) $district->conference_id === $reading;
        }
        $districts = $user->currentDistrictIds();
        if ($user->hasPermissionTo('reports.sign_off') && ($district === null ? $districts->isNotEmpty() : $districts->contains((int) $district->id))) {
            return true;
        }
        $audited = self::auditedChurchIds($user);
        if ($audited !== [] && ($district === null
            || array_intersect(StructureTimeline::churchIds((int) $district->id, ConferenceClock::today((int) $district->conference_id)), $audited) !== [])) {
            return true;
        }
        $units = $user->currentUnitIds();

        return $units->isNotEmpty() && ! $user->holdsAdminRole()
            && Form::query()->where('filler', 'treasury')->where('cycle', 'weekly')->whereIn('department_id', $units)->exists();
    }

    /** The ids of the treasury forms (`filler: treasury`): the only reports auditors read. */
    public static function treasuryFormIds(): array
    {
        return Form::query()->where('filler', 'treasury')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
