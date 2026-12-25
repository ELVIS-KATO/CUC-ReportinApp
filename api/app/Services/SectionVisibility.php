<?php

namespace App\Services;

use App\Models\Submission;
use App\Models\User;
use App\Services\Forms\VersionMove;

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
        // L146: the answers a version move kept for fields the version no longer asks for are never read.
        $answers = VersionMove::unread($answers);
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
        // A sign-off section holds no answers, only who confirmed the report and when (D3): it goes
        // with whatever part of the report the viewer sees, so routing never needs to name it.
        $signOff = array_column(array_filter($definition['sections'] ?? [], fn ($s) => ($s['layout'] ?? null) === 'sign_off'), 'key');
        if ($signOff !== [] && array_diff($visible, $signOff) !== []) {
            $visible = array_values(array_unique([...$visible, ...$signOff]));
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

    /**
     * May this viewer see (or download) an attachment (D2, D68)? An attachment on a field follows its
     * section; a report-level one (for example the photo of the stamped paper page, which shows every
     * section) only goes to viewers who see the whole report, giving included.
     *
     * @param  list<string>|null  $visibleKeys  section keys this viewer sees, when already computed
     */
    public static function canSeeAttachment(User $user, Submission $submission, string $fieldKey, ?array $visibleKeys = null): bool
    {
        $definition = $submission->formVersion->definition;
        $section = self::sectionOfField($definition, $fieldKey);
        if ($section === null) {
            return self::canSeeAll($user, $submission);
        }
        $visibleKeys ??= array_column(self::filter($definition, [], $user, $submission)[0]['sections'] ?? [], 'key');

        return in_array($section, $visibleKeys, true);
    }

    /** True when the attachment belongs to a giving section or to the whole report (it shows giving). */
    public static function attachmentShowsGiving(Submission $submission, string $fieldKey): bool
    {
        $definition = $submission->formVersion->definition;
        $giving = GivingAccess::givingSections($definition);
        if ($giving === []) {
            return false;
        }
        $section = self::sectionOfField($definition, $fieldKey);

        return $section === null || in_array($section, $giving, true);
    }

    /** The section an attachment's field_key belongs to: "section.field", a field key, or a section key. */
    private static function sectionOfField(array $definition, string $fieldKey): ?string
    {
        $sections = $definition['sections'] ?? [];
        $keys = array_column($sections, 'key');
        $head = explode('.', $fieldKey)[0];
        if (str_contains($fieldKey, '.') && in_array($head, $keys, true)) {
            return $head;
        }
        if (in_array($fieldKey, $keys, true)) {
            return $fieldKey;
        }
        foreach ($sections as $section) {
            if (self::containsKey(array_diff_key($section, ['key' => true]), $fieldKey)) {
                return $section['key'];
            }
        }

        return null;
    }

    private static function containsKey(array $node, string $key): bool
    {
        if (($node['key'] ?? null) === $key) {
            return true;
        }
        foreach ($node as $child) {
            if (is_array($child) && self::containsKey($child, $key)) {
                return true;
            }
        }

        return false;
    }

    /** Keys of the giving sections this viewer keeps (for the one giving.view audit entry per read). */
    public static function shownGivingSections(array $filteredDefinition): array
    {
        return GivingAccess::givingSections($filteredDefinition);
    }
}
