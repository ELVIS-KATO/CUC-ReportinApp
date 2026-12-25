<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Church;
use App\Models\Conference;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\NotificationService;
use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Daily "deadline approaching / just passed" sweep (D34). The reporting policy's `reminders` rule
 * gives a window around each due date (start_days_before … continue_days_after); inside it the
 * reporters of every subject without a submitted report get one report_reminder on every
 * `every_days`-th day (optionally only on the listed weekdays). Waived subjects are skipped.
 * Officers are intentionally skipped; the overdue sweep covers them. Idempotent per day: data.key
 * carries the Kampala date.
 */
class NotifyReminders extends Command
{
    protected $signature = 'reports:notify-reminders';

    protected $description = 'Remind reporters of upcoming or just-passed report deadlines';

    /** Scan periods ending within this window — no ancient history, no far future. */
    private const WINDOW_BACK_DAYS = 90;

    private const WINDOW_AHEAD_DAYS = 60;

    private int $sent = 0;

    /** @var array<string, true> reminder keys already sent (today's keys carry today's date) */
    private array $sentKeys = [];

    public function handle(): int
    {
        Conference::query()->each(function (Conference $conference) {
            app(CurrentConference::class)->within($conference->id, fn () => $this->sweep($conference));
        });
        $this->info("Sent {$this->sent} reminder notification(s).");

        return self::SUCCESS;
    }

    private function sweep(Conference $conference): void
    {
        // All day arithmetic in the conference timezone (D82): the calendar days deadlines mean.
        $today = ConferenceClock::now()->startOfDay();

        $periods = Period::query()
            ->where('ends_on', '>=', $today->copy()->subDays(self::WINDOW_BACK_DAYS)->toDateString())
            ->where('ends_on', '<=', $today->copy()->addDays(self::WINDOW_AHEAD_DAYS)->toDateString())
            ->get();
        if ($periods->isEmpty()) {
            return;
        }

        // One query for the keys already sent, instead of a JSON-path scan per subject (no index on data).
        $this->sentKeys = AppNotification::query()->where('type', 'report_reminder')
            ->where('created_at', '>=', now()->subDays(2))->get(['data'])
            ->map(fn (AppNotification $n) => $n->data['key'] ?? null)->filter()->flip()->map(fn () => true)->all();

        // Readable forms, then only the periods each is open for (L145: a retired form is chased no more).
        $forms = Form::query()->readable()->with('versions')->get();
        $allDistricts = District::query()->get();
        $allZones = Zone::query()->get();

        foreach ($periods as $period) {
            // The structure listed on the period's start (L17): retired items get no reminder.
            $on = $period->starts_on->toDateString();
            $districts = $allDistricts->whereIn('id', StructureTimeline::listedDistrictIds($on))->values();
            $zones = $allZones->whereIn('id', StructureTimeline::listedZoneIds($on))->values();
            foreach ($forms as $form) {
                $version = $form->isOpenFor($period) ? $form->versionForPeriod($period) : null;
                if (! $version) {
                    continue;
                }
                $due = $form->dueOn($period);
                if (! self::firesToday(ReportingRules::value($form, $period, 'reminders'), $due, $today)) {
                    continue;
                }

                $level = $version->subject_level ?? $form->subject_level;
                $subjects = match ($level) {
                    'zone' => $zones->map(fn (Zone $z) => ['type' => 'zone', 'id' => $z->id, 'name' => $z->name]),
                    'church' => Church::query()->whereIn('id', StructureTimeline::churchIdsOf($districts->pluck('id'), $on))->get()
                        ->map(fn (Church $c) => ['type' => 'church', 'id' => $c->id, 'name' => $c->name]),
                    default => $districts->map(fn (District $d) => ['type' => 'district', 'id' => $d->id, 'name' => $d->name]),
                };

                $done = Submission::query()->where('form_id', $form->id)->where('period_id', $period->id)
                    ->where('status', 'submitted')->pluck('subject_key')
                    ->merge(PeriodWaiver::query()->where('form_id', $form->id)->where('period_id', $period->id)->pluck('subject_key'))
                    ->all();

                foreach ($subjects as $subject) {
                    $subjectKey = "{$subject['type']}:{$subject['id']}";
                    if (in_array($subjectKey, $done, true)) {
                        continue;
                    }
                    $this->remind($conference, $form, $period, $subject, $subjectKey, $due, $today);
                }
            }
        }
    }

    /**
     * Inside [due - start_days_before, due + continue_days_after], on every every_days-th day counted
     * from the window's first day, and on a listed weekday when weekdays is set.
     *
     * @param  array{start_days_before?: int, every_days?: int, continue_days_after?: int, weekdays?: list<string>|null, enabled?: bool}  $rule
     */
    public static function firesToday(array $rule, CarbonInterface $due, CarbonInterface $today): bool
    {
        if (! ReportingRules::remindersEnabled($rule)) {
            return false;
        }
        $due = $due->copy()->startOfDay();
        $start = $due->copy()->subDays((int) ($rule['start_days_before'] ?? 7));
        $end = $due->copy()->addDays((int) ($rule['continue_days_after'] ?? 5));
        if ($today->lt($start) || $today->gt($end)) {
            return false;
        }
        $every = max(1, (int) ($rule['every_days'] ?? 1));
        if ((int) $start->diffInDays($today) % $every !== 0) {
            return false;
        }
        $weekdays = $rule['weekdays'] ?? null;

        return empty($weekdays) || in_array(strtolower($today->format('D')), $weekdays, true);
    }

    private function remind(Conference $conference, Form $form, Period $period, array $subject, string $subjectKey, Carbon $due, Carbon $today): void
    {
        $key = "autoremind:{$form->key}:{$period->id}:{$subject['type']}:{$subject['id']}:{$today->toDateString()}";
        if (isset($this->sentKeys[$key])) {
            return;
        }

        $postings = match ($subject['type']) {
            'church' => $form->filler === 'treasury'
                ? fn ($q) => $q->current()->where('post_type', Posting::TYPE_CHURCH)->where('church_id', $subject['id'])
                // The pastors of the district that lists the church for this period (L17).
                : fn ($q) => $q->activePastorate()->where('district_id', StructureTimeline::districtOf((int) $subject['id'], $period->starts_on->toDateString())
                    ?? Church::query()->whereKey($subject['id'])->value('district_id')),
            'zone' => fn ($q) => $q->current()->where('post_type', Posting::TYPE_ZONE)->where('zone_id', $subject['id']),
            default => fn ($q) => $q->activePastorate()->where('district_id', $subject['id']),
        };
        $recipients = User::query()->where('status', 'approved')->whereHas('postings', $postings)->get();
        if ($recipients->isEmpty()) {
            return;
        }

        NotificationService::notify($recipients, $conference->id, 'report_reminder',
            ['form' => $form->name, 'subject' => $subject['name'], 'period' => $period->label, 'due' => $due->toDateString()],
            ['key' => $key, 'form' => $form->key, 'period_id' => $period->id, 'subject_key' => $subjectKey]);
        $this->sentKeys[$key] = true;
        $this->sent += $recipients->count();
    }
}
