<?php

namespace App\Services;

use App\Models\Delegation;
use App\Models\DepartmentUser;
use App\Models\District;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The data-scope table of the build prompt (section 11.2) as queries. Permissions decide what a
 * viewer may see; fill rights come from an active posting, a zone leadership or a live delegation.
 */
final class ReportScope
{
    /** Every submission this user may view (already conference-scoped by the model). */
    public static function submissionsQuery(User $user): Builder
    {
        $query = Submission::query();
        // Platform owner sees no report data unless a conference admin opened a support window.
        if ($user->hasRole(\App\Support\Access::PLATFORM_OWNER)) {
            $until = \App\Models\Setting::withoutGlobalScope('conference')
                ->where('conference_id', app(\App\Support\CurrentConference::class)->id())
                ->where('key', 'platform.support_access_until')->value('value');
            abort_unless($until && now()->lt($until), 403, 'Support access is not open.');
        }
        if ($user->hasPermissionTo('reports.view.all')) {
            return $query;
        }
        // Departmental directors read every department's reports, not only their own:
        // reviewing across departments is the point of the reports inbox. Acting on a
        // report (send-back) stays limited to owned forms in SubmissionController, and
        // SectionVisibility still trims the shared monthly report to their sections.
        if ($user->hasPermissionTo('reports.view.owned_forms')
            && DepartmentUser::query()->where('user_id', $user->id)->exists()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $hasAny = false;

            if ($user->hasPermissionTo('reports.view.zone')) {
                $zoneIds = $user->zoneLeaderships()->whereNull('ends_on')->pluck('zone_id');
                if ($zoneIds->isNotEmpty()) {
                    $hasAny = true;
                    $districtIds = District::query()->whereIn('zone_id', $zoneIds)->select('id');
                    $q->orWhere(function (Builder $z) use ($zoneIds, $districtIds) {
                        $z->whereIn('zone_id', $zoneIds)->orWhereIn('district_id', $districtIds);
                    });
                }
            }

            if ($user->hasPermissionTo('reports.view.district')) {
                $districtIds = $user->postings()->where('status', 'active')->pluck('district_id');
                if ($districtIds->isNotEmpty()) {
                    $hasAny = true;
                    $q->orWhereIn('district_id', $districtIds);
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
     * The active districts this user is expected to see a district-level form for — the
     * roster behind the "missing" rows of the grouped Reports view. Mirrors the viewing
     * branches of submissionsQuery for one form. Null when the user cannot view the form.
     */
    public static function rosterDistrictsQuery(User $user, Form $form): ?Builder
    {
        $base = District::query()->where('status', 'active');
        if ($user->hasPermissionTo('reports.view.all')) {
            return $base;
        }

        $wholeConference = false;
        $zoneIds = collect();
        $districtIds = collect();

        if ($user->hasPermissionTo('reports.view.owned_forms')) {
            // Departmentals see the full-conference roster of every form (view-only;
            // send-back remains limited to owned forms).
            if (DepartmentUser::query()->where('user_id', $user->id)->exists()) {
                $wholeConference = true;
            }
        }
        if ($user->hasPermissionTo('reports.view.zone')) {
            $zoneIds = $zoneIds->merge($user->zoneLeaderships()->whereNull('ends_on')->pluck('zone_id'));
        }
        if ($user->hasPermissionTo('reports.view.district')) {
            $districtIds = $districtIds->merge($user->postings()->where('status', 'active')->pluck('district_id'));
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

        return $base->where(fn (Builder $q) => $q
            ->whereIn('zone_id', $zoneIds->unique()->values())
            ->orWhereIn('id', $districtIds->unique()->values()));
    }

    /**
     * May this user enter data for this form at all? District pastors and associates fill
     * district-level forms for their posted district; zone leaders fill zone-level forms for
     * their zone; delegates fill whatever their live delegation covers.
     */
    public static function canFill(User $user, Form $form): bool
    {
        if ($form->subject_level === 'district' && $user->hasPermissionTo('reports.fill.district')
            && $user->postings()->activePastorate()->exists()) {
            return true;
        }
        if ($form->subject_level === 'zone' && $user->hasPermissionTo('reports.fill.zone')
            && $user->zoneLeaderships()->whereNull('ends_on')->exists()) {
            return true;
        }

        return self::activeDelegations($user)
            ->contains(fn (Delegation $d) => $d->form_id === null || $d->form_id === $form->id);
    }

    /** May this user enter data for this specific submission's subject? */
    public static function canFillSubmission(User $user, Submission $submission): bool
    {
        if (! self::canFill($user, $submission->form)) {
            return false;
        }

        if ($submission->district_id) {
            // Only the user's own pastorate fills (D38): a zone leader fills their own district, not the zone's.
            $posted = $user->postings()->activePastorate()->where('district_id', $submission->district_id)->exists();

            return $posted || self::activeDelegations($user)->contains(
                fn (Delegation $d) => ($d->form_id === null || $d->form_id === $submission->form_id)
                    && ($d->scope_type === 'conference' || ($d->scope_type === 'district' && (int) $d->scope_id === (int) $submission->district_id))
            );
        }

        $leads = $user->zoneLeaderships()->whereNull('ends_on')->where('zone_id', $submission->zone_id)->exists();

        return $leads || self::activeDelegations($user)->contains(
            fn (Delegation $d) => ($d->form_id === null || $d->form_id === $submission->form_id)
                && ($d->scope_type === 'conference' || ($d->scope_type === 'zone' && (int) $d->scope_id === (int) $submission->zone_id))
        );
    }

    /** Published forms this user can fill (the My Forms list). */
    public static function fillableForms(User $user): Collection
    {
        return Form::query()
            ->where('status', 'published')
            ->whereNotNull('current_version_id')
            ->get()
            ->filter(fn (Form $form) => self::canFill($user, $form))
            ->values();
    }

    /** Non-revoked, non-expired delegations of this user. */
    public static function activeDelegations(User $user): Collection
    {
        return $user->delegations()
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()))
            ->get();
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
            : ($submission->form == null ? $submission->period->due_on
                : $submission->form->dueOn($submission->period));
        if ($dueOn && $dueOn->endOfDay()->isPast()) {
            return 'overdue';
        }
        if ($dueOn && now()->startOfDay()->diffInDays($dueOn->startOfDay(), false) <= 3) {
            return 'due_soon';
        }

        return 'draft';
    }

    /**
     * submissionsQuery + the list/export filters (form key, period, year, zone,
     * district, status, late). Shared by GET submissions and the export endpoints.
     *
     * @param array{form?: string, period?: int, year?: int, zone?: int, district?: int, status?: string, late?: bool} $filters
     */
    public static function filteredSubmissionsQuery(User $user, array $filters): Builder
    {
        return self::submissionsQuery($user)
            ->with(['form.department', 'period', 'district.zone', 'zone'])
            ->when(! empty($filters['form']), fn (Builder $q) => $q->whereHas('form', fn (Builder $f) => $f->where('key', $filters['form'])))
            ->when(! empty($filters['period']), fn (Builder $q) => $q->where('period_id', (int) $filters['period']))
            ->when(! empty($filters['year']), fn (Builder $q) => $q->whereHas('period', fn (Builder $p) => $p->where('year', (int) $filters['year'])))
            ->when(! empty($filters['zone']), fn (Builder $q) => $q->where(fn (Builder $z) => $z
                ->where('zone_id', (int) $filters['zone'])
                ->orWhereHas('district', fn (Builder $d) => $d->where('zone_id', (int) $filters['zone']))))
            ->when(! empty($filters['district']), fn (Builder $q) => $q->where('district_id', (int) $filters['district']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(array_key_exists('late', $filters) && $filters['late'] !== null, fn (Builder $q) => $q->where('is_late', filter_var($filters['late'], FILTER_VALIDATE_BOOLEAN)))
            ->when(($filters['sort'] ?? null) === 'recent', fn (Builder $q) => $q->orderByDesc('submitted_at')->orderByDesc('id'))
            ->when(($filters['sort'] ?? null) !== 'recent', fn (Builder $q) => $q->orderByDesc('period_id')->orderBy('district_id'));
    }
}
