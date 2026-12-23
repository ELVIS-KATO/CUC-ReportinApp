<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\RecipientResolver;
use App\Services\ReportScope;
use App\Services\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET me/summary — the role-aware stat tiles in the profile hero. Each tile carries an
 * i18n label key; values are plain numbers/strings. Which tiles appear depends on the
 * caller's permissions (approval queue, report scope, fill duties).
 */
class MeSummaryController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $tiles = [];

        if ($user->can('users.approve')) {
            $tiles[] = [
                'key' => 'pending_approvals',
                'value' => User::query()->where('conference_id', $user->conference_id)->where('status', 'pending')->count(),
                'label_key' => 'profile.tile_accounts_awaiting',
            ];
        }

        if ($user->can('reports.view.all') || $user->can('reports.view.seen_by')) {
            $tiles[] = [
                'key' => 'reports_received',
                'value' => self::reportsReceivedThisQuarter($user),
                'label_key' => 'profile.tile_reports_received',
            ];
        }

        if (ReportScope::fillableForms($user)->isNotEmpty()) {
            $tiles[] = [
                'key' => 'reports_due',
                'value' => self::reportsDue($user),
                'label_key' => 'profile.tile_reports_due',
            ];
            $tiles[] = [
                'key' => 'submitted_ytd',
                'value' => Submission::query()
                    ->where('status', 'submitted')
                    ->where('submitted_by', $user->id)
                    ->whereYear('submitted_at', now()->year)
                    ->count(),
                'label_key' => 'profile.tile_submitted_year',
            ];
        }

        $last = $user->last_login_at;
        $tiles[] = [
            'key' => 'last_sign_in',
            'value' => $last === null
                ? '—'
                : ($last->isToday() ? 'today' : ($last->isYesterday() ? 'yesterday' : $last->toDateString())),
            'label_key' => 'profile.tile_last_signin',
        ];

        return response()->json(['tiles' => $tiles]);
    }

    /** Submitted reports in the caller's scope for the current quarterly period. */
    private static function reportsReceivedThisQuarter(User $user): int
    {
        $period = Period::query()
            ->where('cycle', 'quarterly')
            ->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('year')->orderByDesc('number')
            ->first();
        if (! $period) {
            return 0;
        }

        $q = Submission::query()->where('status', 'submitted')->where('period_id', $period->id);
        if (! $user->can('reports.view.all')) {
            $visible = RecipientResolver::visibleFormIdsQuery($user);
            $formIds = $visible ? $visible->pluck('id') : collect();

            return $q->whereIn('form_id', $formIds)->count();
        }

        return $q->count();
    }

    /** Fillable forms whose latest started period has no submitted report yet. */
    private static function reportsDue(User $user): int
    {
        $due = 0;
        foreach (ReportScope::fillableForms($user) as $form) {
            $period = Period::query()
                ->where('cycle', $form->cycle)
                ->where('starts_on', '<=', now()->toDateString())
                ->orderByDesc('year')->orderByDesc('number')
                ->first();
            if (! $period) {
                continue;
            }
            try {
                $subject = SubmissionService::subjectFor($user, $form);
            } catch (AppException) {
                continue;
            }
            $submission = Submission::query()
                ->where('form_id', $form->id)
                ->where('period_id', $period->id)
                ->where('subject_type', $subject['subject_type'])
                ->where('district_id', $subject['district_id'])
                ->where('zone_id', $subject['zone_id'])
                ->first();
            if (ReportScope::displayStatus($submission) !== 'submitted') {
                $due++;
            }
        }

        return $due;
    }
}
