<?php

namespace App\Services;

use App\Models\Delegation;
use App\Models\District;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The data-scope table of the build prompt (section 11.2) as queries. Permissions decide what a
 * viewer may see; fill rights come from an active posting, a zone leadership or a live delegation.
 */
final class ReportScope
{
    /**
     * Every submission this user may view (already conference-scoped by the model). Officers and
     * officer assistants see everything; unit members (directors) the forms their unit owns,
     * receives or is ticked to see (D27); zone leaders their zones; pastors their districts;
     * treasurers their churches; delegates what their delegation covers. The IT admin and system
     * owners have no report-viewing permission: they see report content only through an approved
     * intervention (D62), never through this query.
     */
    public static function submissionsQuery(User $user): Builder
    {
        $query = Submission::query();
        if ($user->hasPermissionTo('reports.view.all')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $hasAny = false;

            if ($user->hasPermissionTo('reports.view.seen_by') && ($forms = RecipientResolver::visibleFormIdsQuery($user))) {
                $hasAny = true;
                $q->orWhereIn('form_id', $forms);
            }

            if ($user->hasPermissionTo('reports.view.zone')) {
                $zoneIds = $user->currentZoneIds();
                if ($zoneIds->isNotEmpty()) {
                    $hasAny = true;
                    $districtIds = District::query()->whereIn('zone_id', $zoneIds)->select('id');
                    $q->orWhere(function (Builder $z) use ($zoneIds, $districtIds) {
                        $z->whereIn('zone_id', $zoneIds)->orWhereIn('district_id', $districtIds);
                    });
                }
            }

            if ($user->hasPermissionTo('reports.view.district')) {
                $districtIds = $user->currentDistrictIds();
                if ($districtIds->isNotEmpty()) {
                    $hasAny = true;
                    $q->orWhereIn('district_id', $districtIds);
                }
            }

            if ($user->hasPermissionTo('reports.view.church')) {
                $churchIds = $user->currentChurchIds();
                if ($churchIds->isNotEmpty()) {
                    $hasAny = true;
                    $q->orWhereIn('church_id', $churchIds);
                }
            }

            foreach (self::activeDelegations($user) as $delegation) {
                $hasAny = true;
                $q->orWhere(function (Builder $d) use ($delegation) {
                    if ($delegation->form_id) {
                        $d->where('form_id', $delegation->form_id);
                    }
                    match ($delegation->scope_type) {
                        'conference' => null,
                        'district' => $d->where('district_id', $delegation->scope_id),
                        'zone' => $d->where(function (Builder $z) use ($delegation) {
                            $z->where('zone_id', $delegation->scope_id)
                                ->orWhereIn('district_id', District::query()->where('zone_id', $delegation->scope_id)->select('id'));
                        }),
                        default => $d->whereRaw('1 = 0'),
                    };
                });
            }

            if (! $hasAny) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function canView(User $user, Submission $submission): bool
    {
        return self::submissionsQuery($user)->whereKey($submission->getKey())->exists();
    }

    /**
     * The districts this user is expected to see a district-level form for — the roster behind the
     * "missing" rows of the grouped Reports view. Mirrors the viewing branches of submissionsQuery
     * for one form. Null when the user cannot view the form. $on is the period's start: the
     * districts listed on that date and their zone then (L17); without it, today.
     */
    public static function rosterDistrictsQuery(User $user, Form $form, ?string $on = null): ?Builder
    {
        $on ??= StructureTimeline::today((int) $user->conference_id);
        $base = District::query()->whereIn('id', StructureTimeline::listedDistrictIds($on, (int) $user->conference_id));
        if ($user->hasPermissionTo('reports.view.all')) {
            return $base;
        }

        $wholeConference = false;
        $zoneIds = collect();
        $districtIds = collect();

        if ($user->hasPermissionTo('reports.view.seen_by')
            && RecipientResolver::viewerUnitIds($form)->intersect($user->currentUnitIds())->isNotEmpty()) {
            $wholeConference = true;
        }
        if ($user->hasPermissionTo('reports.view.zone')) {
            $zoneIds = $zoneIds->merge($user->currentZoneIds());
        }
        if ($user->hasPermissionTo('reports.view.district')) {
            $districtIds = $districtIds->merge($user->currentDistrictIds());
        }
        foreach (self::activeDelegations($user) as $delegation) {
            if ($delegation->form_id && (int) $delegation->form_id !== (int) $form->id) {
                continue;
            }
            match ($delegation->scope_type) {
                'conference' => $wholeConference = true,
                'zone' => $zoneIds->push($delegation->scope_id),
                'district' => $districtIds->push($delegation->scope_id),
                default => null,
            };
        }

        if ($wholeConference) {
            return $base;
        }
        if ($zoneIds->isEmpty() && $districtIds->isEmpty()) {
            return null;
        }

        $inZones = StructureTimeline::districtIdsOf($zoneIds->unique()->values(), $on, (int) $user->conference_id);

        return $base->where(fn (Builder $q) => $q
            ->whereIn('id', $inZones)
            ->orWhereIn('id', $districtIds->unique()->values()));
    }

    /**
     * May this user enter data for this form at all? District pastors and associates fill
     * district-level forms for their posted district; zone leaders fill zone-level forms for
     * their zone; church-level forms are filled by the church's treasurers (treasury forms) or by
     * the district's pastorate (N13); delegates fill whatever their live delegation covers.
     */
    public static function canFill(User $user, Form $form, ?string $level = null): bool
    {
        $level ??= $form->subject_level;
        if ($level === 'district' && $user->hasPermissionTo('reports.fill.district')
            && $user->hasActivePastorate()) {
            return true;
        }
        if ($level === 'zone' && $user->hasPermissionTo('reports.fill.zone')
            && $user->currentZoneIds()->isNotEmpty()) {
            return true;
        }
        if ($level === 'church' && $user->hasPermissionTo('reports.fill.church')) {
            $posted = $form->filler === 'treasury'
                ? $user->currentChurchIds()->isNotEmpty()
                : $user->hasActivePastorate();
            if ($posted) {
                return true;
            }
        }

        return self::activeDelegations($user)
            ->contains(fn (Delegation $d) => $d->form_id === null || $d->form_id === $form->id);
    }

    /** May this user enter data for this specific submission's subject? */
    public static function canFillSubmission(User $user, Submission $submission): bool
    {
        if (! self::canFill($user, $submission->form, $submission->subject_type)) {
            return false;
        }

        if ($submission->subject_type === 'church') {
            if ($submission->form->filler === 'treasury') {
                return $user->currentChurchIds()->contains((int) $submission->church_id);
            }

            return $user->currentDistrictIds()->contains((int) $submission->district_id);
        }

        if ($submission->district_id) {
            // Only the user's own pastorate fills (D38): a zone leader fills their own district, not the zone's.
            $posted = $user->currentDistrictIds()->contains((int) $submission->district_id);

            return $posted || self::activeDelegations($user)->contains(
                fn (Delegation $d) => ($d->form_id === null || $d->form_id === $submission->form_id)
                    && ($d->scope_type === 'conference' || ($d->scope_type === 'district' && (int) $d->scope_id === (int) $submission->district_id))
            );
        }

        $leads = $user->currentZoneIds()->contains((int) $submission->zone_id);

        return $leads || self::activeDelegations($user)->contains(
            fn (Delegation $d) => ($d->form_id === null || $d->form_id === $submission->form_id)
                && ($d->scope_type === 'conference' || ($d->scope_type === 'zone' && (int) $d->scope_id === (int) $submission->zone_id))
        );
    }

    /**
     * Readable forms this user can fill (the My Forms list). A retired form stays while a report
     * already started can be finished (L145); callers check isOpenFor() before offering a new one.
     */
    public static function fillableForms(User $user): Collection
    {
        return Form::query()
            ->readable()
            ->whereNotNull('current_version_id')
            ->get()
            ->filter(fn (Form $form) => self::canFill($user, $form))
            ->values();
    }

    /**
     * Non-revoked, non-expired delegations of this user. A delegation never opens report content to
     * an IT admin or system owner (D62): theirs are ignored, whenever they were granted.
     */
    public static function activeDelegations(User $user): Collection
    {
        return $user->rememberPosting('delegations', function () use ($user) {
            $delegations = $user->delegations()
                ->whereNull('revoked_at')
                ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', ConferenceClock::today($user->conference_id)))
                ->get();

            return $delegations->isNotEmpty() && $user->holdsAdminRole() ? collect() : $delegations;
        });
    }

    /**
     * The status a viewer sees. `late` and `overdue` distinguish reports that missed the due date;
     * `not_started` marks a period with no draft at all (call with null).
     */
    public static function displayStatus(?Submission $submission): string
    {
        if ($submission === null) {
            return 'not_started';
        }
        if ($submission->status === 'returned') {
            return 'returned';
        }
        if ($submission->status === 'submitted') {
            return $submission->is_late ? 'late' : 'submitted';
        }
        $dueOn = $submission->period == null ? null
            : ($submission->form == null ? ConferenceClock::parse($submission->period->due_on->toDateString(), $submission->conference_id)
                : $submission->form->dueOn($submission->period));
        if ($dueOn && $dueOn->endOfDay()->isPast()) {
            return 'overdue';
        }
        // Whole calendar days from today to the due day, both in the conference timezone (D82).
        $today = ConferenceClock::parse(ConferenceClock::today($submission->conference_id), $submission->conference_id);
        if ($dueOn && $today->diffInDays($dueOn->copy()->startOfDay(), false) <= 3) {
            return 'due_soon';
        }

        return 'draft';
    }

    /**
     * submissionsQuery + the list/export filters (form key, period, year, zone,
     * district, status, late). Shared by GET submissions and the export endpoints.
     *
     * @param  array{form?: string, period?: int, year?: int, zone?: int, district?: int, status?: string, late?: bool}  $filters
     */
    public static function filteredSubmissionsQuery(User $user, array $filters): Builder
    {
        return self::submissionsQuery($user)
            ->with(['form.department', 'form.audiences', 'period', 'district.zone', 'zone', 'church', 'lastEditor:id,name'])
            ->when(! empty($filters['form']), fn (Builder $q) => $q->whereHas('form', fn (Builder $f) => $f->where('key', $filters['form'])))
            ->when(! empty($filters['period']), fn (Builder $q) => $q->where('period_id', (int) $filters['period']))
            ->when(! empty($filters['year']), fn (Builder $q) => $q->whereHas('period', fn (Builder $p) => $p->where('year', (int) $filters['year'])))
            ->when(! empty($filters['zone']), fn (Builder $q) => $q->where(fn (Builder $z) => $z
                ->where('zone_id', (int) $filters['zone'])
                ->orWhereHas('district', fn (Builder $d) => $d->where('zone_id', (int) $filters['zone']))))
            ->when(! empty($filters['district']), fn (Builder $q) => $q->where('district_id', (int) $filters['district']))
            ->when(! empty($filters['church']), fn (Builder $q) => $q->where('church_id', (int) $filters['church']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(array_key_exists('late', $filters) && $filters['late'] !== null, fn (Builder $q) => $q->where('is_late', filter_var($filters['late'], FILTER_VALIDATE_BOOLEAN)))
            ->when(($filters['sort'] ?? null) === 'recent', fn (Builder $q) => $q->orderByDesc('submitted_at')->orderByDesc('id'))
            ->when(($filters['sort'] ?? null) !== 'recent', fn (Builder $q) => $q->orderByDesc('period_id')->orderBy('district_id'));
    }
}
