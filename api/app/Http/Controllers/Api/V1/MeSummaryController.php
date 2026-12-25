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
use App\Support\ConferenceClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

        // Read-only: postings and delegations are read once for every tile.
        return $user->withPostingMemo(fn () => $this->tiles($user));
    }

    private function tiles(User $user): JsonResponse
    {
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

        $fillable = ReportScope::fillableForms($user);
        if ($fillable->isNotEmpty()) {
            $tiles[] = [
                'key' => 'reports_due',
                'value' => self::reportsDue($user, $fillable),
                'label_key' => 'profile.tile_reports_due',
            ];
            $tiles[] = [
                'key' => 'submitted_ytd',
                'value' => Submission::query()
                    ->where('status', 'submitted')
                    ->where('submitted_by', $user->id)
                    ->whereBetween('submitted_at', self::thisYear((int) $user->conference_id))
                    ->count(),
                'label_key' => 'profile.tile_submitted_year',
            ];
        }

        // The sign-in time as a calendar day of the conference (D82): today, yesterday or the date.
        $last = $user->last_login_at?->copy()->setTimezone(ConferenceClock::timezone($user->conference_id));
        $tiles[] = [
            'key' => 'last_sign_in',
            'value' => $last === null
                ? '—'
                : self::dayName($last, ConferenceClock::today($user->conference_id)),
            'label_key' => 'profile.tile_last_signin',
        ];

        return response()->json(['tiles' => $tiles]);
    }

    /** 'today', 'yesterday' or the date (Y-m-d) of a time already in the conference timezone. */
    private static function dayName(Carbon $at, string $today): string
    {
        $day = $at->toDateString();

        return match ($day) {
            $today => 'today',
            Carbon::parse($today)->subDay()->toDateString() => 'yesterday',
            default => $day,
        };
    }

    /**
     * The conference's current calendar year as stored (UTC) times: submitted_at is a timestamp,
     * the year is the conference's (D82).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function thisYear(int $conferenceId): array
    {
        $now = ConferenceClock::now($conferenceId);

        return [$now->copy()->startOfYear()->utc(), $now->copy()->endOfYear()->utc()];
    }

    /** Submitted reports in the caller's scope for the current quarterly period. */
    private static function reportsReceivedThisQuarter(User $user): int
    {
        $period = Period::query()
            ->where('cycle', 'quarterly')
            ->where('starts_on', '<=', ConferenceClock::today($user->conference_id))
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

    /**
     * Fillable forms whose latest started period has no submitted report yet. The periods of every
     * cycle and the reports of every form are each read in one query.
     */
    private static function reportsDue(User $user, Collection $fillable): int
    {
        $latest = Period::latestStartedByCycle($fillable->pluck('cycle'));
        $wanted = [];
        foreach ($fillable as $form) {
            $period = $latest->get($form->cycle);
            if (! $period) {
                continue;
            }
            try {
                $subject = SubmissionService::subjectFor($user, $form);
            } catch (AppException) {
                continue;
            }
            $wanted[] = [$form, $period, $subject];
        }
        if ($wanted === []) {
            return 0;
        }

        $first = Submission::query()
            ->where(function ($q) use ($wanted) {
                // By subject key, as My Forms: a district that moved zone keeps its report (L17).
                foreach ($wanted as [$form, $period, $subject]) {
                    $q->orWhere(fn ($s) => $s
                        ->where('form_id', $form->id)
                        ->where('period_id', $period->id)
                        ->where('subject_key', SubmissionService::subjectKeyOf($subject)));
                }
            })
            ->get()
            ->groupBy('form_id')
            ->map(fn ($rows) => $rows->first());

        $due = 0;
        foreach ($wanted as [$form, $period, $subject]) {
            $submission = $first->get($form->id);
            // Not due when nothing can start: the subject is not listed on the period's start (L83).
            if (! $submission && (! $form->isOpenFor($period)
                || ! SubmissionService::subjectListed($subject, $period->starts_on->toDateString(), (int) $user->conference_id))) {
                continue;
            }
            if ($submission) {
                $submission->setRelation('form', $form)->setRelation('period', $period);
            }
            if (ReportScope::displayStatus($submission) !== 'submitted') {
                $due++;
            }
        }

        return $due;
    }
}
