<?php

namespace App\Services;

use App\Models\Form;
use App\Models\FormAudience;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who receives and who may see a form (D27, D64, D74). A unit is a department or an officer's
 * office; a user belongs to a unit through a current unit posting (D40, N11: every member, not only
 * the director). A form without recipient rows is sent to its owner unit.
 */
final class RecipientResolver
{
    /** @return Collection<int, FormAudience> live audience rows of the form */
    public static function rows(Form $form): Collection
    {
        return $form->relationLoaded('audiences') ? $form->audiences : $form->audiences()->get();
    }

    /** Units that receive the form (any section). @return Collection<int, int> */
    public static function recipientUnitIds(Form $form): Collection
    {
        $ids = self::rows($form)->where('relation', FormAudience::RECIPIENT)->where('audience', FormAudience::AUDIENCE_UNIT)
            ->pluck('department_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();

        return $ids->isEmpty() && $form->department_id ? collect([(int) $form->department_id]) : $ids;
    }

    /** Owner, recipients and viewers: every unit that may open the form's reports. @return Collection<int, int> */
    public static function viewerUnitIds(Form $form): Collection
    {
        return self::rows($form)->where('audience', FormAudience::AUDIENCE_UNIT)->pluck('department_id')
            ->merge(self::recipientUnitIds($form))
            ->push($form->department_id)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    /** The caller's units that receive this form. @return Collection<int, int> */
    public static function receivingUnitsOf(User $user, Form $form): Collection
    {
        return self::recipientUnitIds($form)->intersect($user->currentUnitIds())->values();
    }

    public static function isRecipient(User $user, Form $form): bool
    {
        return self::receivingUnitsOf($user, $form)->isNotEmpty();
    }

    public static function isOwnerMember(User $user, Form $form): bool
    {
        return $form->department_id !== null && $user->currentUnitIds()->contains((int) $form->department_id);
    }

    /** Ids of forms a unit member may open: owned, received or ticked as a viewer. */
    public static function visibleFormIdsQuery(User $user): ?Builder
    {
        $units = $user->currentUnitIds();
        if ($units->isEmpty()) {
            return null;
        }

        return Form::query()->select('forms.id')->where(fn (Builder $q) => $q
            ->whereIn('department_id', $units)
            ->orWhereIn('id', FormAudience::query()->select('form_id')
                ->where('audience', FormAudience::AUDIENCE_UNIT)->whereIn('department_id', $units)));
    }

    /**
     * Sections this viewer may see, or null for every section. Owner members see everything; a form
     * without section rows is shown whole to whoever may open it; otherwise a section shows when a
     * row for it (or a whole-form row) matches the viewer's units, or the zone_leaders audience.
     *
     * @param  list<string>  $sectionKeys
     * @return list<string>|null
     */
    public static function visibleSections(User $user, Form $form, array $sectionKeys): ?array
    {
        if (self::isOwnerMember($user, $form)) {
            return null;
        }
        $rows = self::rows($form);
        if ($rows->whereNotNull('section_key')->isEmpty()) {
            return null;
        }
        $units = $user->currentUnitIds();
        $leadsZone = $user->hasPermissionTo('reports.view.zone') && $user->currentZoneIds()->isNotEmpty();
        $matching = $rows->filter(fn (FormAudience $r) => $r->audience === FormAudience::AUDIENCE_ZONE_LEADERS
            ? $leadsZone
            : $units->contains((int) $r->department_id));
        if ($matching->contains(fn (FormAudience $r) => $r->section_key === null)) {
            return null;
        }
        $allowed = $matching->pluck('section_key')->all();

        return array_values(array_filter($sectionKeys, fn ($k) => in_array($k, $allowed, true)));
    }

    /** Approved users with a current posting in a recipient unit (who is told about a sent report). */
    public static function recipientUsers(Form $form): Collection
    {
        $units = self::recipientUnitIds($form);
        if ($units->isEmpty()) {
            return collect();
        }

        return User::query()->where('status', 'approved')
            ->whereHas('postings', fn (Builder $q) => $q->current()->where('post_type', Posting::TYPE_UNIT)->whereIn('department_id', $units))
            ->get();
    }

    /** Forms the caller receives, for GET /me. @return list<string> */
    public static function recipientFormKeys(User $user): array
    {
        $units = $user->currentUnitIds();
        if ($units->isEmpty()) {
            return [];
        }

        return Form::query()->with('audiences')->where('status', 'published')->get()
            ->filter(fn (Form $f) => self::recipientUnitIds($f)->intersect($units)->isNotEmpty())
            ->pluck('key')->values()->all();
    }

    /** Who may act on a sent report as its receiver: recipients of its form (D64, D74). */
    public static function canActOn(User $user, Submission $submission): bool
    {
        return self::isRecipient($user, $submission->form);
    }
}
