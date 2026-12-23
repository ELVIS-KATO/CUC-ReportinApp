<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Submission;
use App\Services\ReportingRules;
use App\Services\ReportScope;
use App\Services\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET my/forms — everything the caller can fill now, sorted by what needs attention first. */
class MyFormsController extends Controller
{
    private const STATUS_ORDER = [
        'returned' => 0, 'overdue' => 1, 'due_soon' => 2, 'draft' => 3,
        'not_started' => 4, 'late' => 5, 'submitted' => 6,
    ];

    public function forms(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = [];

        // Default is the working list: only the current period per form. Past
        // periods come back with ?include_past=1 (the screen's "show past" toggle).
        $includePast = $request->boolean('include_past');

        foreach (ReportScope::fillableForms($user) as $form) {
            try {
                $subject = SubmissionService::subjectFor($user, $form);
            } catch (AppException) {
                continue; // canFill passed but no subject — nothing to report on
            }

            $periods = Period::query()
                ->where('cycle', $form->cycle)
                ->where('starts_on', '<=', now()->toDateString())
                ->orderByDesc('year')->orderByDesc('number')
                ->limit($includePast ? 4 : 1)
                ->get();
            if ($periods->isEmpty()) {
                continue;
            }

            $submissions = Submission::query()
                ->where('form_id', $form->id)
                ->where('subject_type', $subject['subject_type'])
                ->where('district_id', $subject['district_id'])
                ->where('zone_id', $subject['zone_id'])
                ->where('church_id', $subject['church_id'] ?? null)
                ->whereIn('period_id', $periods->pluck('id'))
                ->with('period')
                ->get()
                ->keyBy('period_id');

            foreach ($periods as $period) {
                $submission = $submissions->get($period->id);
                $status = ReportScope::displayStatus($submission);
                $items[] = [
                    'form' => [
                        'key' => $form->key,
                        'title' => $form->name,
                        'cycle' => $form->cycle,
                        'goes_to' => $form->department?->name ?? 'Officers',
                    ],
                    'period' => [
                        'id' => $period->id,
                        'label' => $period->label,
                        'due_on' => $form->dueOn($period)->toDateString(),
                    ],
                    'submission_id' => $submission?->id,
                    'display_status' => $status,
                    'completeness_pct' => (float) ($submission?->completeness_pct ?? 0),
                    'submitted_at' => $submission?->submitted_at?->toIso8601String(),
                    'is_late' => (bool) ($submission?->is_late ?? false),
                    '_sort' => self::STATUS_ORDER[$status] ?? 9,
                ];
            }
        }

        usort($items, fn ($a, $b) => $a['_sort'] <=> $b['_sort'] ?: strcmp($b['period']['due_on'], $a['period']['due_on']));
        foreach ($items as &$item) {
            unset($item['_sort']);
        }

        return response()->json([
            'data' => $items,
            // The reminder window in force today (monthly cycle policy, D34), in the old list shape.
            'meta' => array_intersect_key(
                ReportingRules::legacySettings((int) $user->conference_id, now('Africa/Kampala')->toDateString()),
                array_flip(['reminder_days_before', 'reminder_days_after']),
            ),
        ]);
    }
}
