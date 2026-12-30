<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\Auth\SecondStep;
use App\Services\MyFormsList;
use App\Services\RecipientResolver;
use App\Services\ReportScope;
use App\Support\Access;
use App\Support\ConferenceClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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

        // L347 F3: not for a system owner, whose Home is the console (L250): with no conference in
        // context here (not a reading route) the count would always be 0.
        if (($user->can('reports.view.all') || $user->can('reports.view.seen_by'))
            && ! in_array(Access::SYSTEM_OWNER, SecondStep::roleNames($user), true)) {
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
                'value' => self::reportsDue($user),
                'label_key' => 'profile.tile_reports_due',
            ];
            $tiles[] = [
                'key' => 'submitted_ytd',
                'value' => self::submittedThisYear($user),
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

    /**
     * Reports sent this calendar year for the subjects the caller reports for (F2): their pastorate
     * districts, the zones they fill for and the churches they are posted to, whoever sent them
     * (D24: the district pastor or an associate).
     */
    private static function submittedThisYear(User $user): int
    {
        $keys = $user->currentDistrictIds()->map(fn (int $id) => 'district:'.$id)
            ->merge($user->currentFillZoneIds()->map(fn (int $id) => 'zone:'.$id))
            ->merge($user->currentChurchIds()->map(fn (int $id) => 'church:'.$id))
            ->values();
        if ($keys->isEmpty()) {
            return 0;
        }

        return Submission::query()
            ->where('status', 'submitted')
            ->whereIn('subject_key', $keys)
            ->whereBetween('submitted_at', self::thisYear((int) $user->conference_id))
            ->count();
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
     * The reports of the caller's default My Forms list that are not sent (F2, L173, L194): the
     * current period of every form they fill and every earlier unsent one that ended in the last
     * 12 months. A report sent late is
     * sent; a returned one is due again. The list is read batched (MyFormsList), without the send gate.
     */
    private static function reportsDue(User $user): int
    {
        return collect(MyFormsList::items($user, false, withGate: false))
            // L319.2: a draft of an audited period is closed, so it is not due.
            ->filter(fn (array $item) => $item['_submission']?->status !== 'submitted' && ($item['closed'] ?? null) === null)
            ->count();
    }
}
