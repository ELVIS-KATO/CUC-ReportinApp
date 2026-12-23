<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\District;
use App\Models\Posting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * D40: who an announcement reaches, resolved from current postings (docs/p1/DESIGN.md 9).
 * departmentals = current unit postings in a department; pastors = current district pastorates
 * (N15, recommended: a zone leader or station director without a district is not a pastor);
 * officers = current office postings or an officer role; everyone = every approved user.
 * `legacy` rows keep their old JSON and resolve the old way.
 */
final class AnnouncementAudience
{
    public const KINDS = ['everyone', 'departmentals', 'pastors', 'officers'];

    /** Role keys renamed in phase 1; legacy audiences may still name the old ones. */
    private const RENAMED_ROLES = ['conference_admin' => 'it_admin', 'platform_owner' => 'system_owner'];

    /** @param list<string> $roles @return list<string> the roles with renamed keys mapped to today's */
    public static function currentRoleNames(array $roles): array
    {
        return array_values(array_unique(array_map(fn ($r) => self::RENAMED_ROLES[$r] ?? $r, $roles)));
    }

    /** @return Collection<int, User> */
    public static function users(Announcement $a): Collection
    {
        $base = User::query()->where('conference_id', $a->conference_id)->where('status', 'approved');

        return match ($a->audience_kind) {
            'departmentals' => $base->whereHas('postings', fn (Builder $q) => self::departmental($q))->get(),
            'pastors' => $base->whereHas('postings', fn (Builder $q) => $q->activePastorate())->get(),
            'officers' => $base->where(fn (Builder $q) => $q
                ->whereHas('postings', fn (Builder $p) => self::office($p))
                ->orWhereHas('roles', fn (Builder $r) => $r->whereIn('name', Access::OFFICERS)))->get(),
            'legacy' => self::legacyUsers($base, $a->audience ?? []),
            default => $base->get(),
        };
    }

    /** The kinds the caller belongs to (for the inbox query). @return list<string> */
    public static function kindsOf(User $user): array
    {
        $kinds = ['everyone'];
        if ($user->postings()->where(fn (Builder $q) => self::departmental($q))->exists()) {
            $kinds[] = 'departmentals';
        }
        if ($user->postings()->activePastorate()->exists()) {
            $kinds[] = 'pastors';
        }
        if ($user->hasAnyRole(Access::OFFICERS) || $user->postings()->where(fn (Builder $q) => self::office($q))->exists()) {
            $kinds[] = 'officers';
        }

        return $kinds;
    }

    public static function isAddressedTo(User $user, Announcement $a, ?array $kinds = null): bool
    {
        if ($a->author_id === $user->id) {
            return true;
        }
        if ($a->audience_kind !== 'legacy') {
            return in_array($a->audience_kind, $kinds ?? self::kindsOf($user), true);
        }
        $audience = array_filter($a->audience ?? []);
        if ($audience === []) {
            return true;
        }
        if (! empty($audience['roles'])) {
            return $user->hasAnyRole(self::currentRoleNames($audience['roles']));
        }
        if (! empty($audience['district_ids'])) {
            return $user->currentDistrictIds()->intersect($audience['district_ids'])->isNotEmpty();
        }
        if (! empty($audience['zone_ids'])) {
            $zones = collect($audience['zone_ids'])->map(fn ($id) => (int) $id);
            $pastorZones = District::query()->whereIn('id', $user->currentDistrictIds())->pluck('zone_id')->map(fn ($id) => (int) $id);

            return $user->currentZoneIds()->merge($pastorZones)->intersect($zones)->isNotEmpty();
        }

        return true;
    }

    private static function departmental(Builder $q): Builder
    {
        return $q->current()->where('post_type', Posting::TYPE_UNIT)
            ->whereIn('department_id', Department::query()->select('id')->where('kind', Department::KIND_DEPARTMENT));
    }

    private static function office(Builder $q): Builder
    {
        return $q->current()->where('post_type', Posting::TYPE_UNIT)
            ->whereIn('department_id', Department::query()->select('id')->where('kind', Department::KIND_OFFICE));
    }

    /** @return Collection<int, User> */
    private static function legacyUsers(Builder $base, array $audience): Collection
    {
        if (! empty($audience['roles'])) {
            return (clone $base)->whereHas('roles', fn ($q) => $q->whereIn('name', self::currentRoleNames($audience['roles'])))->get();
        }
        if (! empty($audience['district_ids'])) {
            return (clone $base)->whereHas('postings', fn ($q) => $q->activePastorate()->whereIn('district_id', $audience['district_ids']))->get();
        }
        if (! empty($audience['zone_ids'])) {
            $districtIds = District::query()->whereIn('zone_id', $audience['zone_ids'])->pluck('id');
            $posted = (clone $base)->whereHas('postings', fn ($q) => $q->activePastorate()->whereIn('district_id', $districtIds))->get();
            $leaders = (clone $base)->whereHas('postings', fn ($q) => $q->current()->where('post_type', Posting::TYPE_ZONE)->whereIn('zone_id', $audience['zone_ids']))->get();

            return $posted->merge($leaders)->unique('id')->values();
        }

        return $base->get();
    }
}
