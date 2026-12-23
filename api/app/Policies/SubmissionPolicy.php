<?php

namespace App\Policies;

use App\Http\Controllers\Api\V1\SubmissionController;
use App\Models\Submission;
use App\Models\User;
use App\Services\RecipientResolver;
use App\Services\ReportScope;
use App\Services\SubmissionEditService;

/**
 * Who may do what with one report (docs/p1/DESIGN.md 7). The rules live in ReportScope (data scope),
 * RecipientResolver (Sent to) and SubmissionEditService (edit window); this policy is the one place
 * controllers ask.
 */
class SubmissionPolicy
{
    public function view(User $user, Submission $submission): bool
    {
        return ReportScope::canView($user, $submission);
    }

    public function fill(User $user, Submission $submission): bool
    {
        return ReportScope::canFillSubmission($user, $submission);
    }

    public function edit(User $user, Submission $submission): bool
    {
        return SubmissionEditService::canEdit($user, $submission);
    }

    public function return(User $user, Submission $submission): bool
    {
        return SubmissionController::mayReturn($user, $submission);
    }

    public function markReceived(User $user, Submission $submission): bool
    {
        return $user->hasPermissionTo('reports.mark_received') && RecipientResolver::canActOn($user, $submission);
    }

    public function review(User $user, Submission $submission): bool
    {
        return $submission->status === 'submitted' && RecipientResolver::canActOn($user, $submission);
    }

    public function signOff(User $user, Submission $submission): bool
    {
        return $submission->form->requires_sign_off && $user->hasPermissionTo('reports.sign_off')
            && $submission->district_id !== null && $user->currentDistrictIds()->contains((int) $submission->district_id);
    }
}
