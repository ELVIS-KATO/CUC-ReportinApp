<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\ReportingRules;
use App\Services\ReportScope;
use App\Services\SubmissionService;
use App\Support\ConferenceClock;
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

        // Default is the working list: only the current period per form. Past
        // periods come back with ?include_past=1 (the screen's "show past" toggle).
        $includePast = $request->boolean('include_past');

        // Read-only: postings and delegations are read once for the whole list.
        $items = $user->withPostingMemo(fn () => $this->items($user, $includePast));

        usort($items, fn ($a, $b) => $a['_sort'] <=> $b['_sort'] ?: strcmp($b['period']['due_on'], $a['period']['due_on']));
        foreach ($items as &$item) {
            unset($item['_sort']);
        }

        return response()->json([
            'data' => $items,
            // The reminder window in force today (monthly cycle policy, D34), in the old list shape.
            'meta' => array_intersect_key(
                ReportingRules::legacySettings((int) $user->conference_id, ConferenceClock::today()),
                array_flip(['reminder_days_before', 'reminder_days_after']),
            ),
        ]);
    }

    /**
     * One row per fillable form and period. The periods of every cycle, the caller's reports for
     * every form and the due-date rules are each read once (no query per form).
     *
     * @return list<array<string, mixed>>
     */
    private function items(User $user, bool $includePast): array
    {
        // One entry per form and subject level the caller fills: a form whose subject changed
        // (D65, L118: Women's moved from zones to districts) lists each period under the level of
        // the version governing it, so a zone leader still finds an open zone quarter (D45) and a
        // pastor is never offered one.
        // Readable forms (L145): a retired form still lists a report already started in a period it
        // is closed for, so it can be finished and sent (D45); no new one is offered there.
        $forms = Form::withVersionShapes(Form::query()->readable()
            ->whereNotNull('current_version_id')->with('department')->get());
        $entries = [];
        foreach ($forms as $form) {
            foreach ($form->subjectLevels() as $level) {
                if (! ReportScope::canFill($user, $form, $level)) {
                    continue;
                }
                try {
                    $entries[] = [$form, SubmissionService::subjectFor($user, $form, $level), $level];
                } catch (AppException) {
                    continue; // canFill passed but no subject — nothing to report on
                }
            }
        }
        $cycles = collect($entries)->map(fn ($e) => $e[0]->cycle)->unique()->values();
        $periodsByCycle = $includePast
            ? $cycles->mapWithKeys(fn (string $cycle) => [$cycle => Period::query()
                ->where('cycle', $cycle)
                ->where('starts_on', '<=', ConferenceClock::today())
                ->orderByDesc('year')->orderByDesc('number')
                ->limit(4)
                ->get()])
            : Period::latestStartedByCycle($cycles)->map(fn (Period $p) => collect([$p]));

        $wanted = [];
        foreach ($entries as [$form, $subject, $level]) {
            $periods = $periodsByCycle->get($form->cycle, collect())
                ->filter(fn (Period $p) => $form->subjectLevelFor($p) === $level)->values();
            if ($periods->isNotEmpty()) {
                $wanted[] = [$form, $subject, $periods];
            }
        }

        // By subject key: a report keeps the zone (and district) it was started under, so a district
        // that moved zone still finds its report of a period that started before the move (L17).
        $submissions = $wanted === [] ? collect() : Submission::query()
            ->where(function ($q) use ($wanted) {
                foreach ($wanted as [$form, $subject, $periods]) {
                    $q->orWhere(fn ($s) => $s
                        ->where('form_id', $form->id)
                        ->where('subject_key', SubmissionService::subjectKeyOf($subject))
                        ->whereIn('period_id', $periods->pluck('id')));
                }
            })
            ->with('period')
            ->get()
            ->groupBy('form_id');

        $items = [];
        foreach ($wanted as [$form, $subject, $periods]) {
            $byPeriod = $submissions->get($form->id, collect())->keyBy('period_id');
            foreach ($periods as $period) {
                $submission = $byPeriod->get($period->id);
                // Nothing new can start for a subject not listed on the period's start (L83), nor
                // for a period the form is retired for (L145).
                if (! $submission && (! $form->isOpenFor($period)
                    || ! SubmissionService::subjectListed($subject, $period->starts_on->toDateString(), (int) $user->conference_id))) {
                    continue;
                }
                $submission?->setRelation('form', $form);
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

        return $items;
    }
}
