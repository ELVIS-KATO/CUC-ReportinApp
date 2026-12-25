<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Currency;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\Target;
use App\Models\User;
use App\Support\ConferenceClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET admin/overview — the figures behind the Administration landing cards.
 * Callable by any approved user; every block is computed and returned only when the
 * caller holds the matching permission, so a caller never sees what they cannot open.
 */
class AdminOverviewController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $out = ['attention' => []];

        // ---- Needs-your-attention items (each individually gated) ----
        if ($user->can('users.approve')) {
            $out['attention']['pending_approvals'] = User::query()->where('conference_id', $user->conference_id)->where('status', 'pending')->count();
        }
        if ($user->can('backups.manage')) {
            $last = Backup::query()->whereNotNull('downloaded_at')->orderByDesc('downloaded_at')->value('downloaded_at');
            $out['attention']['backup_never_downloaded'] = $last === null;
            $out['attention']['backup_days_since_download'] = $last === null
                ? null
                : (int) floor(abs(now()->floatDiffInDays(Carbon::parse($last))));
        }
        if ($user->can('reports.view.all')) {
            $out['attention']['returned_open'] = Submission::query()->where('status', 'returned')->count();
        }
        if ($user->can('users.manage')) {
            // The DB allows only one active pastor per district, so the conflict to surface
            // is a pending claim on a district that already has one (ApprovalService 'conflict').
            $dupes = Posting::query()
                ->where('position', 'district_pastor')
                ->where('status', 'pending')
                ->whereIn('district_id', Posting::query()
                    ->where('position', 'district_pastor')->where('status', 'active')
                    ->select('district_id'))
                ->pluck('district_id')
                ->unique();
            $out['attention']['duplicate_pastor_districts'] = District::query()
                ->whereIn('id', $dupes)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all();
        }

        // ---- Section cards ----
        if ($user->can('users.manage')) {
            $out['users'] = [
                'active' => User::query()->where('conference_id', $user->conference_id)->where('status', 'approved')->count(),
                'pending' => User::query()->where('conference_id', $user->conference_id)->where('status', 'pending')->count(),
            ];
        }
        if ($user->can('departments.manage') || $user->can('postings.manage') || $user->can('delegations.manage')) {
            $out['teams'] = [
                'departments' => Department::query()->count(),
                'active_delegations' => Delegation::query()
                    ->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', ConferenceClock::today($user->conference_id)))
                    ->count(),
            ];
        }
        if ($user->can('currencies.manage') || $user->can('settings.manage') || $user->can('targets.manage')) {
            $out['reference'] = [
                'default_currency' => Currency::query()->where('is_default', true)->value('code'),
                'targets_year' => (int) ConferenceClock::now($user->conference_id)->year,
                'targets_set' => Target::query()->where('year', ConferenceClock::now($user->conference_id)->year)->exists(),
            ];
        }
        if ($user->can('announcements.send') || $user->can('reminders.send')) {
            $out['comms'] = ['next_reminder_on' => self::nextReminderOn()];
        }
        if ($user->can('forms.design')) {
            $out['forms'] = [
                'published' => Form::query()->readable()->count(),
                'draft_versions' => FormVersion::query()->whereNull('published_at')->count(),
            ];
        }
        if ($user->can('audit.view') || $user->can('settings.manage') || $user->can('data.purge') || $user->can('backups.manage')) {
            $last = Backup::query()->orderByDesc('created_at')->value('created_at');
            $out['system'] = [
                'last_backup_days' => $last === null ? null : (int) floor(abs(now()->floatDiffInDays(Carbon::parse($last)))),
                'storage_used_pct' => self::storageUsedPct(),
            ];
        }

        if ($out['attention'] === []) {
            unset($out['attention']);
        }

        return response()->json($out);
    }

    /** Earliest upcoming due date across published forms' latest started periods. */
    private static function nextReminderOn(): ?string
    {
        $best = null;
        foreach (Form::query()->readable()->get() as $form) {
            $period = Period::query()
                ->where('cycle', $form->cycle)
                ->where('starts_on', '<=', ConferenceClock::today($form->conference_id))
                ->orderByDesc('year')->orderByDesc('number')
                ->first();
            // A retired form sends no reminder for a period it is closed for (L145).
            if (! $period || ! $form->isOpenFor($period)) {
                continue;
            }
            $due = $form->dueOn($period);
            if ($due->isPast()) {
                continue;
            }
            if ($best === null || $due->lt($best)) {
                $best = $due;
            }
        }

        return $best?->toDateString();
    }

    /** Disk usage of the partition holding storage_path(); null when the host can't say. */
    private static function storageUsedPct(): ?int
    {
        try {
            $free = @disk_free_space(storage_path());
            $total = @disk_total_space(storage_path());
            if (! $free || ! $total) {
                return null;
            }

            return (int) round(($total - $free) / $total * 100);
        } catch (\Throwable) {
            return null;
        }
    }
}
