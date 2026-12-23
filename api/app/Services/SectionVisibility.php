<?php

namespace App\Services;

use App\Models\Submission;
use App\Models\User;

/**
 * What a viewer sees of a report (D2, D27, D68, D74). Two independent cuts:
 *  1. Routing: officers, officer assistants, the report's fillers and members of the owner unit see
 *     every section; other viewers see the sections routed to their unit (form_audiences rows; the
 *     definition's old `visible_to` is no longer read).
 *  2. Giving: sections marked `personal_data: "giving"` are dropped for anyone outside D2, whatever
 *     the routing says.
 */
final class SectionVisibility
{
    public static function canSeeAll(User $user, Submission $submission): bool
    {
        return ($user->hasPermissionTo('reports.view.all') || ReportScope::canFillSubmission($user, $submission)
            || RecipientResolver::isOwnerMember($user, $submission->form))
            && (GivingAccess::givingSections($submission->formVersion->definition) === []
                || GivingAccess::canViewSubmission($user, $submission));
    }

    /**
     * Definition + answers trimmed to the sections this viewer may see. Answers for hidden
     * sections are dropped so nothing leaks through the payload.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $answers
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function filter(array $definition, array $answers, User $user, Submission $submission): array
    {
        $keys = array_column($definition['sections'] ?? [], 'key');
        $visible = $keys;

        $fullRouting = $user->hasPermissionTo('reports.view.all') || ReportScope::canFillSubmission($user, $submission);
        if (! $fullRouting) {
            $visible = RecipientResolver::visibleSections($user, $submission->form, $keys) ?? $keys;
        }
        $giving = GivingAccess::givingSections($definition);
        if ($giving !== [] && ! GivingAccess::canViewSubmission($user, $submission)) {
            $visible = array_values(array_diff($visible, $giving));
        }
        if (count($visible) === count($keys)) {
            return [$definition, $answers];
        }

        $kept = [];
        foreach ($definition['sections'] ?? [] as $section) {
            if (in_array($section['key'], $visible, true)) {
                $kept[] = $section;
            } else {
                unset($answers[$section['key']]);
            }
        }
        $definition['sections'] = $kept;

        return [$definition, $answers];
    }

    /** Keys of the giving sections this viewer keeps (for the one giving.view audit entry per read). */
    public static function shownGivingSections(array $filteredDefinition): array
    {
        return GivingAccess::givingSections($filteredDefinition);
    }
}
