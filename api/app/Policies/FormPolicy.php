<?php

namespace App\Policies;

use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;

/**
 * Who builds forms and who approves them (D4, D19, D27, L141, L148, L155).
 *
 * - The IT admin builds (`forms.design`) and never approves anything.
 * - An owner member is a user who holds `forms.request` and has a current posting to the form's
 *   owning unit (`forms.department_id`): today the departmental director of the owning department,
 *   or the officer of the owning office. Any owner member may approve (L141); nobody approves a
 *   version they submitted for review.
 */
class FormPolicy
{
    /** Build forms: create, edit drafts, submit for review, publish, retire (the IT admin, D19). */
    public function design(User $user): bool
    {
        return $user->hasPermissionTo('forms.design');
    }

    /** Ask for a change, a retirement or a ticks change of this form: its owner only (L155). */
    public function request(User $user, Form $form): bool
    {
        return $this->isOwnerMember($user, $form);
    }

    /** See the form's versions from "in review" on (L148). */
    public function viewReview(User $user, Form $form): bool
    {
        return $this->isOwnerMember($user, $form);
    }

    /** Approve or ask for changes on a version in review (L141). */
    public function approve(User $user, Form $form, FormVersion $version): bool
    {
        return $version->form_id === $form->id
            && $this->isOwnerMember($user, $form)
            && (int) $version->submitted_by !== (int) $user->id;
    }

    /** Holds `forms.request`, is no IT admin or system owner, and is posted to the owning unit now. */
    public function isOwnerMember(User $user, Form $form): bool
    {
        if ($form->department_id === null || ! $user->hasPermissionTo('forms.request') || $user->holdsAdminRole()) {
            return false;
        }

        return $user->currentUnitIds()->contains((int) $form->department_id);
    }
}
