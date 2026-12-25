<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormRequest;
use App\Models\FormVersion;
use App\Models\FormVersionApproval;
use App\Models\Posting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The review flow of a form version (B4; D27, D45, L141, L142, L148): the IT admin submits a draft
 * for review or withdraws it, the owner approves it (bound to its checksum) or asks for changes,
 * and only an approved, unchanged version can be published. Every step is audited and moves a
 * linked request along.
 */
final class FormReviewFlow
{
    /** Request statuses a version can be linked from. */
    private const LINKABLE = [FormRequest::OPEN, FormRequest::BUILDING];

    /**
     * draft → in_review. Runs the review checks (strict plus owner); the first version of a new
     * form needs a linked `new` request (L142).
     */
    public static function submit(Form $form, User $user, ?int $requestId, ?string $note): FormVersion
    {
        $draft = $form->draftVersion() ?? throw AppException::invalid('no_draft', 'form');
        if ($draft->state === FormVersion::STATE_IN_REVIEW) {
            throw AppException::conflict('draft_in_review');
        }
        $errors = FormChecks::errors($draft->definition ?? []);
        if ($errors !== []) {
            throw new AppException(422, 'definition_invalid', details: $errors);
        }

        return DB::transaction(function () use ($form, $draft, $user, $requestId, $note) {
            $first = FormImpact::isFirstVersion($form, $draft);
            // The owner of a form never published follows its draft; a published form keeps its
            // owner until the version is published, so the current owner approves a hand-over.
            if ($first) {
                $owner = Department::query()->where('key', $draft->definition['owner_department'])->first();
                if ($owner && $form->department_id !== $owner->id) {
                    $form->update(['department_id' => $owner->id]);
                }
            }
            $request = self::linkedRequest($form, $draft, $requestId, $first);
            $draft->update([
                'state' => FormVersion::STATE_IN_REVIEW,
                'submitted_at' => now(),
                'submitted_by' => $user->id,
                'request_id' => $request?->id ?? $draft->request_id,
            ]);
            if ($request && in_array($request->status, self::LINKABLE, true)) {
                $request->update(['status' => FormRequest::IN_REVIEW, 'form_id' => $request->form_id ?? $form->id]);
            }
            AuditLogger::record('form.review.submit', $form->conference_id, $user->id, 'form', $form->id, array_filter([
                'version' => $draft->version, 'checksum' => $draft->checksum,
                'before' => ['state' => FormVersion::STATE_DRAFT], 'after' => ['state' => FormVersion::STATE_IN_REVIEW],
                'request_id' => $request?->id, 'note' => $note,
            ], fn ($v) => $v !== null));
            NotificationService::notify(self::ownerMembers($form)->reject(fn (User $u) => $u->id === $user->id),
                $form->conference_id, 'form_review_requested',
                ['form' => $form->name, 'version' => (string) $draft->version],
                ['form_key' => $form->key, 'version_id' => $draft->id]);

            return $draft;
        });
    }

    /** in_review → draft, by the IT admin. */
    public static function withdraw(Form $form, User $user): FormVersion
    {
        $draft = $form->draftVersion() ?? throw AppException::invalid('no_draft', 'form');
        if ($draft->state !== FormVersion::STATE_IN_REVIEW) {
            throw AppException::conflict('not_in_review');
        }

        return DB::transaction(function () use ($form, $draft, $user) {
            $draft->update(['state' => FormVersion::STATE_DRAFT]);
            self::requestBack($draft);
            AuditLogger::record('form.review.withdraw', $form->conference_id, $user->id, 'form', $form->id, array_filter([
                'version' => $draft->version, 'checksum' => $draft->checksum,
                'before' => ['state' => FormVersion::STATE_IN_REVIEW], 'after' => ['state' => FormVersion::STATE_DRAFT],
                'request_id' => $draft->request_id,
            ], fn ($v) => $v !== null));

            return $draft;
        });
    }

    /**
     * The owner's decision. `approved` keeps the version in review with a current approval;
     * `changes_requested` sends it back to draft. The caller has checked the policy (L141).
     */
    public static function decide(Form $form, FormVersion $version, User $user, string $decision, bool $currentPeriod, ?string $note, ?string $checksum = null): FormVersionApproval
    {
        if ($version->state !== FormVersion::STATE_IN_REVIEW || $version->published_at !== null) {
            throw AppException::conflict('not_in_review');
        }
        if ($decision === FormVersionApproval::APPROVED && $checksum !== $version->checksum) {
            throw AppException::conflict('approval_stale');
        }

        return DB::transaction(function () use ($form, $version, $user, $decision, $currentPeriod, $note) {
            $approval = FormVersionApproval::query()->create([
                'form_version_id' => $version->id,
                'checksum' => $version->checksum,
                'decision' => $decision,
                'applies_to_current_period' => $decision === FormVersionApproval::APPROVED && $currentPeriod,
                'note' => $note,
                'decided_by' => $user->id,
                'decided_unit_id' => $form->department_id,
                'decided_at' => now(),
            ]);
            $request = $version->request;
            if ($decision === FormVersionApproval::APPROVED) {
                if ($request && ! $request->isClosed()) {
                    $request->update(['status' => FormRequest::APPROVED]);
                }
                // L147: ticks and Home statistics staged on the version apply once its owner approves it.
                FormAudiences::applyStaged($form, $version, $approval, $user);
                HomeStats::applyStaged($form, $version, $approval, $user);
            } else {
                $version->update(['state' => FormVersion::STATE_DRAFT]);
                self::requestBack($version);
            }
            $action = $decision === FormVersionApproval::APPROVED ? 'form.review.approve' : 'form.review.request_changes';
            AuditLogger::record($action, $form->conference_id, $user->id, 'form', $form->id, [
                'version' => $version->version, 'checksum' => $version->checksum,
                'applies_to_current_period' => $approval->applies_to_current_period, 'note' => $note,
                'approval_id' => $approval->id,
            ]);
            NotificationService::notify(self::itAdmins($form->conference_id), $form->conference_id, 'form_review_decided', [
                'form' => $form->name, 'version' => (string) $version->version,
                'decision' => $decision === FormVersionApproval::APPROVED ? 'approved' : 'changes requested',
                'unit' => $form->department?->name ?? '', 'note' => (string) $note,
            ], ['form_key' => $form->key, 'version_id' => $version->id, 'decision' => $decision]);

            return $approval;
        });
    }

    /**
     * The publish gate (L148): in review, with a latest approval `approved` whose checksum is the
     * version's. Otherwise `not_approved` or `approval_stale`.
     */
    public static function assertApproved(FormVersion $draft): FormVersionApproval
    {
        $latest = $draft->latestApproval();
        if ($draft->state !== FormVersion::STATE_IN_REVIEW || $latest === null || $latest->decision !== FormVersionApproval::APPROVED) {
            throw AppException::conflict('not_approved');
        }
        if ($latest->checksum !== $draft->checksum) {
            throw AppException::conflict('approval_stale');
        }

        return $latest;
    }

    /** A request linked to a version that goes back to draft returns to `building`. */
    public static function requestBack(FormVersion $version): void
    {
        $request = $version->request;
        if ($request && in_array($request->status, [FormRequest::IN_REVIEW, FormRequest::APPROVED], true)) {
            $request->update(['status' => FormRequest::BUILDING]);
        }
    }

    /**
     * The request a submitted version is linked to: the one given (an owner request of kind `new`
     * or `change`, still open or building), else the one already linked, else the form's open `new`
     * request. The first version of a form must have a `new` one (L142).
     */
    private static function linkedRequest(Form $form, FormVersion $draft, ?int $requestId, bool $first): ?FormRequest
    {
        if ($requestId !== null) {
            $request = FormRequest::query()->whereKey($requestId)->first();
            $usable = $request !== null && in_array($request->kind, ['new', 'change'], true)
                && in_array($request->status, self::LINKABLE, true)
                && (int) $request->unit_id === (int) $form->department_id
                && ($request->form_id === null || (int) $request->form_id === (int) $form->id);
            if (! $usable) {
                throw AppException::invalid('owner_request_required', 'request_id');
            }
        } else {
            $request = $draft->request_id ? FormRequest::query()->whereKey($draft->request_id)->first() : null;
            // A request the unit withdrew (or the IT admin declined) no longer carries the version.
            if ($request?->isClosed()) {
                $request = null;
            }
            if ($request === null && $first) {
                $request = FormRequest::query()->where('form_id', $form->id)->where('kind', 'new')
                    ->whereIn('status', self::LINKABLE)->orderByDesc('id')->first();
            }
        }
        if ($first && ($request === null || $request->kind !== 'new' || $request->isClosed())) {
            throw AppException::invalid('owner_request_required', 'request_id');
        }

        return $request;
    }

    /** Owner members (L141): approved users holding forms.request with a current posting to the owner unit. */
    public static function ownerMembers(Form $form): Collection
    {
        if ($form->department_id === null) {
            return collect();
        }

        return self::withRoles(self::rolesWith('forms.request'), $form->conference_id)
            ->whereHas('postings', fn (Builder $q) => $q->current()->where('post_type', Posting::TYPE_UNIT)->where('department_id', $form->department_id))
            ->get();
    }

    /** The conference's IT admins (they build, D19). */
    public static function itAdmins(int $conferenceId): Collection
    {
        return self::withRoles([Access::IT_ADMIN], $conferenceId)->get();
    }

    /** @return list<string> the roles that grant the permission (Access::grants is the truth) */
    private static function rolesWith(string $permission): array
    {
        return array_keys(array_filter(Access::grants(), fn (array $p) => in_array($permission, $p, true)));
    }

    /**
     * Approved users of the conference holding one of the roles in its team, read from
     * model_has_roles so the answer does not depend on the team set for this request.
     *
     * @param  list<string>  $roles
     */
    private static function withRoles(array $roles, int $conferenceId): Builder
    {
        return User::query()->where('users.status', 'approved')
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->where('roles.conference_id', $conferenceId)
                ->whereIn('roles.name', $roles)
                ->select('model_has_roles.model_id'));
    }
}
