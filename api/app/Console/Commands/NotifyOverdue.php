<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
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
use App\Services\RecipientResolver;
use App\Services\Structure\StructureTimeline;
use App\Support\Access;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Daily "missed the date" sweep (build prompt section 3). For every period whose due date passed
 * in the last 60 days, every expected subject without a submitted report triggers one in-app
 * notification per interested user. Idempotent: data.key marks each (form, period, subject) once.
 */
class NotifyOverdue extends Command
{
    protected $signature = 'reports:notify-overdue';

    protected $description = 'Notify officers, departments, zone leaders and pastors about reports past their due date';

    private const WINDOW_DAYS = 60;

    public function handle(): int
    {
        Conference::query()->each(function (Conference $conference) {
            app(CurrentConference::class)->within($conference->id, fn () => $this->sweep($conference));
        });

        return self::SUCCESS;
    }

    private function sweep(Conference $conference): void
    {
        $periods = Period::query()
            ->where('due_on', '<', ConferenceClock::today($conference->id))
            ->where('due_on', '>=', ConferenceClock::now($conference->id)->subDays(self::WINDOW_DAYS)->toDateString())
            ->get();
        if ($periods->isEmpty()) {
            return;
        }

        // Readable forms, then only the periods each is open for (L145: a retired form is chased no more).
        $forms = Form::query()->readable()->with('versions')->get();
        $allDistricts = District::query()->with('zone')->get();
        $allZones = Zone::query()->get();
        $officers = $this->officers();

        foreach ($periods as $period) {
            // The structure listed on the period's start (L17).
            $on = $period->starts_on->toDateString();
            $districts = $allDistricts->whereIn('id', StructureTimeline::listedDistrictIds($on))->values();
            foreach ($forms as $form) {
                $version = $form->isOpenFor($period) ? $form->versionForPeriod($period) : null;
                if (! $version || ! $form->dueOn($period)->endOfDay()->isPast()) {
                    continue;
                }
                // Church-level forms are chased by the reminders only (one per church would flood officers).
                $level = $version->subject_level ?? $form->subject_level;
                if ($level === 'church') {
                    continue;
                }
                $subjects = $level === 'district'
                    ? $districts->map(fn (District $d) => ['type' => 'district', 'id' => $d->id, 'district' => $d])
                    : $allZones->whereIn('id', StructureTimeline::listedZoneIds($on))->values()->map(fn ($z) => ['type' => 'zone', 'id' => $z->id, 'zone' => $z]);

                // Submitted or waived subjects are done (D64).
                $missing = Submission::query()
                    ->where('form_id', $form->id)
                    ->where('period_id', $period->id)
                    ->where('status', 'submitted')
                    ->pluck('subject_key')
                    ->merge(PeriodWaiver::query()->where('form_id', $form->id)->where('period_id', $period->id)->pluck('subject_key'))
                    ->all();

                foreach ($subjects as $subject) {
                    $subjectKey = "{$subject['type']}:{$subject['id']}";
                    if (in_array($subjectKey, $missing, true)) {
                        continue;
                    }
                    $this->notifyMissing($conference, $form, $period, $subject, $subjectKey, $officers);
                }
            }
        }
    }

    private function notifyMissing(Conference $conference, Form $form, Period $period, array $subject, string $subjectKey, Collection $officers): void
    {
        $key = "overdue:{$form->key}:{$period->id}:{$subjectKey}";
        $alreadySent = AppNotification::query()
            ->where('type', 'report_overdue')
            ->where('data->key', $key)
            ->exists();
        if ($alreadySent) {
            return;
        }

        $subjectName = ($subject['district'] ?? $subject['zone'] ?? null)?->name ?? $subjectKey;
        $replace = ['form' => $form->name, 'period' => $period->label, 'subject' => $subjectName, 'due' => $period->due_on->toDateString()];
        $data = ['key' => $key, 'form' => $form->key, 'period_id' => $period->id, 'subject_key' => $subjectKey];

        $pastors = collect();
        if ($subject['type'] === 'district') {
            $pastors = User::query()
                ->where('status', 'approved')
                ->whereHas('postings', fn ($q) => $q->activePastorate()->where('district_id', $subject['id']))
                ->get(['id', 'name', 'phone', 'email']);
        }

        // Officers and the owning department get the pastors' contacts so they can follow up.
        $withContacts = $data + ['pastors' => $pastors->map(fn (User $u) => [
            'name' => $u->name, 'phone' => $u->phone, 'email' => $u->email,
        ])->values()->all()];

        // The form's recipients (D64) follow up, with the pastors' contacts.
        $departmentMembers = RecipientResolver::recipientUsers($form);

        // The zone the district was in on the period's start (L17).
        $zoneId = isset($subject['district'])
            ? (StructureTimeline::zoneOf($subject['district']->id, $period->starts_on->toDateString()) ?? $subject['district']->zone_id)
            : $subject['id'];
        $zoneLeader = User::query()->where('status', 'approved')
            ->whereHas('postings', fn ($q) => $q->current()->where('post_type', Posting::TYPE_ZONE)->where('zone_id', $zoneId))->get();

        NotificationService::notify($officers->merge($departmentMembers)->unique('id'), $conference->id, 'report_overdue', $replace, $withContacts);
        NotificationService::notify($zoneLeader->merge($pastors), $conference->id, 'report_overdue', $replace, $data);
    }

    /** The three officers: president, executive secretary, executive treasurer. */
    private function officers(): Collection
    {
        return User::query()
            ->where('users.status', 'approved')
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', User::class)
                ->whereIn('roles.name', Access::OFFICERS)
                ->select('model_has_roles.model_id'))
            ->get();
    }
}
