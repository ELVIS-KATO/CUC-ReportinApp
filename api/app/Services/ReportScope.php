<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Delegation;
use App\Models\District;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Services\Structure\StructureTimeline;
use App\Services\Treasury\TreasuryAccess;
use App\Support\ConferenceClock;
use Carbon\CarbonImmutable;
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
        // L199: viewers never see drafts. A draft is the filler's working copy: it is visible only
        // through fill rights on its subject; every viewing branch shows sent and returned reports.
        return Submission::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $v) => $v->where('submissions.status', '!=', 'draft')->where(fn (Builder $s) => self::viewScope($s, $user)))
            ->orWhere(fn (Builder $f) => $f->where('submissions.status', 'draft')->where(fn (Builder $s) => self::fillScope($s, $user))));
    }

    /**
     * The drafts this user fills (canFillSubmission as SQL): their pastorate districts' district and
     * non-treasury church reports, their zones' zone reports (type `zone`, L177), their churches'
     * treasury reports, and what a live delegation covers.
     */
    private static function fillScope(Builder $q, User $user): void
    {
        $hasAny = false;
        $treasuryForms = Form::query()->select('id')->where('filler', 'treasury');
        $districtIds = $user->currentDistrictIds();
        if ($user->hasPermissionTo('reports.fill.district') && $districtIds->isNotEmpty()) {
            $hasAny = true;
            $q->orWhere(fn (Builder $d) => $d->where('submissions.subject_type', 'district')->whereIn('submissions.district_id', $districtIds));
        }
        if ($user->hasPermissionTo('reports.fill.zone') && ($zoneIds = $user->currentFillZoneIds())->isNotEmpty()) {
            $hasAny = true;
            $q->orWhere(fn (Builder $z) => $z->where('submissions.subject_type', 'zone')->whereIn('submissions.zone_id', $zoneIds));
        }
        if ($user->hasPermissionTo('reports.fill.church')) {
            if (($churchIds = $user->currentChurchIds())->isNotEmpty()) {
                $hasAny = true;
                $q->orWhere(fn (Builder $c) => $c->where('submissions.subject_type', 'church')
                    ->whereIn('submissions.church_id', $churchIds)->whereIn('submissions.form_id', $treasuryForms));
            }
            if ($districtIds->isNotEmpty()) {
                $hasAny = true;
                $q->orWhere(fn (Builder $c) => $c->where('submissions.subject_type', 'church')
                    ->whereIn('submissions.district_id', $districtIds)->whereNotIn('submissions.form_id', $treasuryForms));
            }
        }
        foreach (self::activeDelegations($user) as $delegation) {
            $match = fn (Builder $d) => $delegation->form_id ? $d->where('submissions.form_id', $delegation->form_id) : $d;
            $scoped = match ($delegation->scope_type) {
                'conference' => fn (Builder $d) => $d->whereIn('submissions.subject_type', ['district', 'zone']),
                'district' => fn (Builder $d) => $d->where('submissions.subject_type', 'district')->where('submissions.district_id', $delegation->scope_id),
                'zone' => fn (Builder $d) => $d->where('submissions.subject_type', 'zone')->where('submissions.zone_id', $delegation->scope_id),
                default => null,
            };
            if ($scoped !== null) {
                $hasAny = true;
                $q->orWhere(fn (Builder $d) => $scoped($match($d)));
            }
        }
        if (! $hasAny) {
            $q->whereRaw('1 = 0');
        }
    }

    /** The viewing branches (build prompt section 11.2): what this user may read once it is sent. */
    private static function viewScope(Builder $q, User $user): void
    {
        if ($user->hasPermissionTo('reports.view.all')) {
            return;
        }
        $q->where(function (Builder $q) use ($user) {
            $hasAny = false;

            if ($user->hasPermissionTo('reports.view.seen_by') && ($forms = RecipientResolver::visibleFormIdsQuery($user))) {
                $hasAny = true;
                $q->orWhereIn('submissions.form_id', $forms);
            }

            if ($user->hasPermissionTo('reports.view.zone')) {
                $zoneIds = $user->currentZoneIds();
                if ($zoneIds->isNotEmpty()) {
                    $hasAny = true;
                    $districtIds = District::query()->whereIn('zone_id', $zoneIds)->select('id');
                    $q->orWhere(function (Builder $z) use ($zoneIds, $districtIds) {
                        $z->whereIn('submissions.zone_id', $zoneIds)->orWhereIn('submissions.district_id', $districtIds);
                    });
                }
            }

            if ($user->hasPermissionTo('reports.view.district')) {
                $districtIds = $user->currentDistrictIds();
                if ($districtIds->isNotEmpty()) {
                    $hasAny = true;
                    $q->orWhereIn('submissions.district_id', $districtIds);
                }
            }

            if ($user->hasPermissionTo('reports.view.church')) {
                $churchIds = $user->currentChurchIds();
                if ($churchIds->isNotEmpty()) {
                    $hasAny = true;
                    $q->orWhereIn('submissions.church_id', $churchIds);
                }
            }

            foreach (self::activeDelegations($user) as $delegation) {
                $hasAny = true;
                $q->orWhere(function (Builder $d) use ($delegation) {
                    if ($delegation->form_id) {
                        $d->where('submissions.form_id', $delegation->form_id);
                    }
                    match ($delegation->scope_type) {
                        'conference' => null,
                        'district' => $d->where('submissions.district_id', $delegation->scope_id),
                        'zone' => $d->where(function (Builder $z) use ($delegation) {
                            $z->where('submissions.zone_id', $delegation->scope_id)
                                ->orWhereIn('submissions.district_id', District::query()->where('zone_id', $delegation->scope_id)->select('id'));
                        }),
                        default => $d->whereRaw('1 = 0'),
                    };
                });
            }

            // Phase 11 (D51, L310.3): a church auditor reads the treasury reports of the churches
            // assigned to them today, and nothing else.
            if (($audited = TreasuryAccess::auditedChurchIds($user)) !== []) {
                $hasAny = true;
                $q->orWhere(fn (Builder $a) => $a->whereIn('submissions.church_id', $audited)
                    ->whereIn('submissions.form_id', Form::query()->select('id')->where('filler', 'treasury')));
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
     * rosterDistrictsQuery's districts as ids, read through the memoised structure timeline (no
     * query per form): the roster across forms (L199) and the compile (L197) ask it for many forms.
     *
     * @return list<int>
     */
    public static function rosterDistrictIds(User $user, Form $form, string $on): array
    {
        $conferenceId = (int) $user->conference_id;
        $listed = StructureTimeline::listedDistrictIds($on, $conferenceId);
        [$whole, $zoneIds, $districtIds] = self::rosterReach($user, $form);
        if ($whole) {
            return array_values(array_map('intval', $listed));
        }
        $reach = array_flip(array_map('intval', [...StructureTimeline::districtIdsOf($zoneIds, $on, $conferenceId), ...$districtIds]));

        return array_values(array_filter(array_map('intval', $listed), fn (int $id) => isset($reach[$id])));
    }

    /**
     * The zones (and stations) whose own zone-level reports of the form this user may see, listed
     * on $on: every zone for officers, the form's units and conference delegations; the zones they
     * lead (`reports.view.zone`) or are delegated. A pastor reads no zone report.
     *
     * @return list<int>
     */
    public static function rosterZoneIds(User $user, Form $form, string $on): array
    {
        $listed = array_map('intval', StructureTimeline::listedZoneIds($on, (int) $user->conference_id));
        [$whole, $zoneIds] = self::rosterReach($user, $form);
        if ($whole) {
            return $listed;
        }
        $reach = array_flip(array_map('intval', $zoneIds));

        return array_values(array_filter($listed, fn (int $id) => isset($reach[$id])));
    }

    /**
     * What a user's view reaches for one form, the branches of submissionsQuery: the whole
     * conference, or these zones and these districts.
     *
     * @return array{0: bool, 1: list<int>, 2: list<int>}
     */
    private static function rosterReach(User $user, Form $form): array
    {
        if ($user->hasPermissionTo('reports.view.all')
            || ($user->hasPermissionTo('reports.view.seen_by') && RecipientResolver::viewerUnitIds($form)->intersect($user->currentUnitIds())->isNotEmpty())) {
            return [true, [], []];
        }
        $zoneIds = $user->hasPermissionTo('reports.view.zone') ? $user->currentZoneIds()->all() : [];
        $districtIds = $user->hasPermissionTo('reports.view.district') ? $user->currentDistrictIds()->all() : [];
        foreach (self::activeDelegations($user) as $delegation) {
            if ($delegation->form_id && (int) $delegation->form_id !== (int) $form->id) {
                continue;
            }
            if ($delegation->scope_type === 'conference') {
                return [true, [], []];
            }
            match ($delegation->scope_type) {
                'zone' => $zoneIds[] = (int) $delegation->scope_id,
                'district' => $districtIds[] = (int) $delegation->scope_id,
                default => null,
            };
        }

        return [false, array_values(array_unique(array_map('intval', $zoneIds))), array_values(array_unique(array_map('intval', $districtIds)))];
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
        // L177, D38: zone filling takes effect only through a zone of type `zone`; a station
        // director fills nothing.
        if ($level === 'zone' && $user->hasPermissionTo('reports.fill.zone')
            && $user->currentFillZoneIds()->isNotEmpty()) {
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

        $leads = $user->currentFillZoneIds()->contains((int) $submission->zone_id);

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
                // L265.2: only a delegation the officer has confirmed.
                ->where('confirmation', Delegation::CONFIRMED)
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
        // L187: past due when the conference's today is after the due day.
        if ($dueOn && $dueOn->toDateString() < ConferenceClock::today($submission->conference_id)) {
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
     * L202: the report as this user may see it on the district screens (the district list, the
     * overview, the quarter tab, the Churches tab and a church's row). A draft is the filler's
     * working copy: to anyone who may not fill it (canFillSubmission: the district's pastors and
     * associates, a fill delegate) it is no report at all, so its period shows `not_started`, counts
     * as missing and carries no id, status, answers or row status. Sent and returned reports are
     * unchanged for everyone. $form, when given, is the submission's form (saves its query).
     */
    public static function shownTo(User $user, ?Submission $submission, ?Form $form = null): ?Submission
    {
        if ($submission === null || $submission->status !== 'draft') {
            return $submission;
        }
        if ($form !== null && (int) $form->id === (int) $submission->form_id && ! $submission->relationLoaded('form')) {
            $submission->setRelation('form', $form);
        }

        return self::canFillSubmission($user, $submission) ? $submission : null;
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
            ->with(['form.department', 'form.audiences', 'period', 'district.zone', 'zone', 'church', 'lastEditor:id,name', 'submitter:id,name'])
            ->when(! empty($filters['form']), fn (Builder $q) => $q->whereHas('form', fn (Builder $f) => $f->where('key', $filters['form'])))
            ->when(! empty($filters['period']), fn (Builder $q) => $q->where('period_id', (int) $filters['period']))
            // L193, L196: `year` is the year the period ends, as `meta.months` counts; with `month`,
            // the month (by the day the period ends) decides.
            ->when(! empty($filters['year']) && empty($filters['month']) && empty($filters['quarter']), fn (Builder $q) => $q->whereHas('period',
                fn (Builder $p) => $p->whereBetween('ends_on', [((int) $filters['year']).'-01-01', ((int) $filters['year']).'-12-31'])))
            ->when(! empty($filters['zone']), fn (Builder $q) => $q->where(fn (Builder $z) => $z
                ->where('zone_id', (int) $filters['zone'])
                ->orWhereHas('district', fn (Builder $d) => $d->where('zone_id', (int) $filters['zone']))))
            // L191: one district id or a comma list (`12,15`).
            ->when(self::districtList($filters['district'] ?? null) !== [], fn (Builder $q) => $q->whereIn('district_id', self::districtList($filters['district'])))
            ->when(! empty($filters['church']), fn (Builder $q) => $q->where('church_id', (int) $filters['church']))
            // L183: `status` may be a comma list (`submitted,returned`).
            ->when(self::statusList($filters['status'] ?? null) !== [], fn (Builder $q) => $q->whereIn('status', self::statusList($filters['status'])))
            // Phase 6 (L176): a report sits under the month its period ends (a quarter under its last month).
            ->when(! empty($filters['month']), function (Builder $q) use ($filters) {
                $first = CarbonImmutable::createFromFormat('!Y-m', (string) $filters['month']);
                $q->whereHas('period', fn (Builder $p) => $p->whereBetween('ends_on', [$first->toDateString(), $first->endOfMonth()->toDateString()]));
            })
            // L199: `quarter=YYYY-Qn`, the calendar quarter the period ends in (the rule of `month`).
            ->when(! empty($filters['quarter']), function (Builder $q) use ($filters) {
                [$from, $to] = self::quarterSpan((string) $filters['quarter']);
                $q->whereHas('period', fn (Builder $p) => $p->whereBetween('ends_on', [$from, $to]));
            })
            // L199: `unit=mine`, the forms the caller's own units own, receive or are ticked on;
            // L225.1: `unit=received`, the forms they receive.
            ->when(in_array($filters['unit'] ?? null, ['mine', 'received'], true), fn (Builder $q) => ($forms = RecipientResolver::unitFormIdsQuery($user, (string) $filters['unit'])) === null
                ? $q->whereRaw('1 = 0') : $q->whereIn('submissions.form_id', $forms))
            ->when(! empty($filters['department']), fn (Builder $q) => $q->whereHas('form', fn (Builder $f) => $filters['department'] === 'officers'
                // Officers' forms: owned by an office, or by no unit.
                ? $f->where(fn (Builder $o) => $o->whereNull('department_id')->orWhereHas('department', fn (Builder $d) => $d->where('kind', 'office')))
                : $f->whereHas('department', fn (Builder $d) => $d->where('key', $filters['department'])->where('kind', 'department'))))
            ->when(array_key_exists('late', $filters) && $filters['late'] !== null, fn (Builder $q) => $q->where('is_late', filter_var($filters['late'], FILTER_VALIDATE_BOOLEAN)))
            ->when(($filters['sort'] ?? null) === 'recent', fn (Builder $q) => $q->orderByDesc('submitted_at')->orderByDesc('id'))
            ->when(($filters['sort'] ?? null) !== 'recent', fn (Builder $q) => $q->orderByDesc('period_id')->orderBy('district_id'));
    }

    /**
     * The first and last day of a calendar quarter `YYYY-Qn` (L199; Q1 = January to March).
     *
     * @return array{0: string, 1: string}
     */
    public static function quarterSpan(string $quarter): array
    {
        [$year, $n] = [(int) substr($quarter, 0, 4), (int) substr($quarter, -1)];
        $first = CarbonImmutable::create($year, ($n - 1) * 3 + 1, 1);

        return [$first->toDateString(), $first->addMonths(2)->endOfMonth()->toDateString()];
    }

    /**
     * The district ids of a `district` filter: one id or a comma list (L191), unique, in order.
     *
     * @return list<int>
     */
    public static function districtList(mixed $district): array
    {
        if ($district === null || $district === '') {
            return [];
        }
        $ids = array_map('intval', array_filter(array_map('trim', explode(',', (string) $district)), fn ($id) => ctype_digit($id)));

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
    }

    /**
     * L191: may this user filter the reports by every one of these districts? Those who see every
     * district (reports.view.all, a unit's Seen-by forms, a conference-wide delegation) may name any;
     * everyone else only the districts their own view reaches: their pastorate districts, the
     * districts of their zones, the districts of their churches and their delegations' districts.
     *
     * @param  list<int>  $ids
     */
    public static function seesDistricts(User $user, array $ids): bool
    {
        if ($ids === [] || $user->hasPermissionTo('reports.view.all') || $user->hasPermissionTo('reports.view.seen_by')) {
            return true;
        }
        $districtIds = collect();
        $zoneIds = collect();
        if ($user->hasPermissionTo('reports.view.district')) {
            $districtIds = $districtIds->merge($user->currentDistrictIds());
        }
        if ($user->hasPermissionTo('reports.view.zone')) {
            $zoneIds = $zoneIds->merge($user->currentZoneIds());
        }
        if ($user->hasPermissionTo('reports.view.church') && ($churchIds = $user->currentChurchIds())->isNotEmpty()) {
            $districtIds = $districtIds->merge(Church::query()->whereIn('id', $churchIds)->pluck('district_id'));
        }
        foreach (self::activeDelegations($user) as $delegation) {
            if ($delegation->scope_type === 'conference') {
                return true;
            }
            match ($delegation->scope_type) {
                'zone' => $zoneIds->push($delegation->scope_id),
                'district' => $districtIds->push($delegation->scope_id),
                default => null,
            };
        }
        if ($zoneIds->isNotEmpty()) {
            $districtIds = $districtIds->merge(District::query()->whereIn('zone_id', $zoneIds->unique()->values())->pluck('id'));
        }
        $visible = $districtIds->map(fn ($id) => (int) $id)->unique();

        return collect($ids)->every(fn (int $id) => $visible->contains($id));
    }

    /**
     * L346: may this user filter the reports by this church? As seesDistricts: those who see every
     * report may name any id (an unknown one finds nothing); anyone else a church of their current
     * church postings or a church whose district they see. An unknown id, or another conference's
     * church (the tenant scope), is not seen.
     */
    public static function seesChurch(User $user, int $churchId): bool
    {
        if ($user->hasPermissionTo('reports.view.all') || $user->hasPermissionTo('reports.view.seen_by')
            || self::activeDelegations($user)->contains(fn (Delegation $d) => $d->scope_type === 'conference')) {
            return true;
        }
        if ($user->currentChurchIds()->contains($churchId)) {
            return true;
        }
        $districtId = Church::query()->withTrashed()->whereKey($churchId)->value('district_id');

        return $districtId !== null && self::seesDistricts($user, [(int) $districtId]);
    }

    /**
     * The statuses of a `status` filter: one word or a comma list (L183), trimmed, without blanks.
     *
     * @return list<string>
     */
    public static function statusList(?string $status): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $status)), fn ($s) => $s !== '')));
    }
}
