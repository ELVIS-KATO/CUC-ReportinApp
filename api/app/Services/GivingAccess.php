<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Submission;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\Gate;

/**
 * Members' giving by name (D2, D47): sections a definition marks `personal_data: "giving"` are shown
 * only to the people in D2, and every allowed read writes one `giving.view` audit entry (never names
 * or amounts).
 */
final class GivingAccess
{
    public const MASK = '•••';

    /** @return list<string> keys of the sections that hold members' giving */
    public static function givingSections(array $definition): array
    {
        return array_values(array_map(
            fn ($s) => $s['key'],
            array_filter($definition['sections'] ?? [], fn ($s) => ($s['personal_data'] ?? null) === 'giving'),
        ));
    }

    public static function canViewSubmission(User $user, Submission $submission): bool
    {
        if (! $user->hasPermissionTo('giving.view')) {
            return false;
        }
        if ($submission->church_id) {
            $church = Church::query()->find($submission->church_id);

            return $church !== null && Gate::forUser($user)->allows('viewGiving', $church);
        }
        if ($submission->district_id && $user->currentDistrictIds()->contains((int) $submission->district_id)) {
            return true;
        }

        return $user->hasAnyRole(Access::OFFICERS);
    }

    /** One audit entry per request that showed giving (context: show, export_pdf, export_xlsx, history, preview, intervention). */
    public static function record(User $user, Submission $submission, string $context, int $rows = 0): void
    {
        AuditLogger::record('giving.view', $submission->conference_id, $user->id, 'submission', $submission->id, [
            'church_id' => $submission->church_id, 'district_id' => $submission->district_id,
            'context' => $context, 'rows' => $rows,
        ]);
    }

    /** D69: keep amounts and totals but hide every member's name (fields/columns marked member_name). */
    public static function maskNames(array $definition, array $answers): array
    {
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['personal_data'] ?? null) !== 'giving' || ! isset($answers[$section['key']])) {
                continue;
            }
            $nameKeys = array_merge(
                array_map(fn ($c) => $c['key'], array_filter($section['columns'] ?? [], fn ($c) => ! empty($c['member_name']))),
                array_map(fn ($f) => $f['key'], array_filter($section['fields'] ?? [], fn ($f) => ! empty($f['member_name']))),
            );
            array_walk_recursive($answers[$section['key']], function (&$value, $key) use ($nameKeys) {
                if (in_array($key, $nameKeys, true) && $value !== null && $value !== '') {
                    $value = self::MASK;
                }
            });
        }

        return $answers;
    }
}
