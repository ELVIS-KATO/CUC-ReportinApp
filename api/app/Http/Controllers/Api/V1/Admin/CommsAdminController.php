<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\AnnouncementAudience;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\Structure\StructureTimeline;
use App\Support\Access;
use App\Support\ConferenceClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Announcements (publish → in-app notification + push to the resolved audience) and manual
 * reminders for unsubmitted reports (deduped once per day).
 */
class CommsAdminController extends Controller
{
    public function announcements(Request $request): JsonResponse
    {
        $rows = Announcement::query()->with('author:id,name')->withCount('reads')
            ->orderByDesc('created_at')->paginate(25);

        return response()->json($rows);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            // D40: the audience is a kind; the old JSON spec stays accepted and is stored as `legacy`.
            'audience_kind' => ['required_without:audience', 'nullable', 'string', 'in:'.implode(',', AnnouncementAudience::KINDS)],
            'audience' => ['required_without:audience_kind', 'nullable', 'array'],
            'audience.roles' => ['nullable', 'array'],
            'audience.roles.*' => ['string', 'max:40'],
            'audience.zone_ids' => ['nullable', 'array'],
            'audience.zone_ids.*' => ['integer'],
            'audience.district_ids' => ['nullable', 'array'],
            'audience.district_ids.*' => ['integer'],
            'publish' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $path = $request->hasFile('attachment')
            ? $request->file('attachment')->store('announcements', 'local')
            : null;

        $announcement = Announcement::create([
            'conference_id' => $request->user()->conference_id,
            'author_id' => $request->user()->id,
            'title' => $input['title'],
            'body' => $input['body'],
            'audience' => $input['audience'] ?? [],
            'audience_kind' => $input['audience_kind'] ?? (array_filter($input['audience'] ?? []) === [] ? 'everyone' : 'legacy'),
            'attachment_path' => $path,
            'published_at' => ($input['publish'] ?? true) ? now() : null,
        ]);

        if ($announcement->published_at) {
            $this->deliver($announcement);
        }
        AuditLogger::record('announcement.create', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id, [
            'published' => (bool) $announcement->published_at,
        ]);

        return response()->json(['announcement' => $announcement->only('id', 'title', 'published_at')], 201);
    }

    public function publishAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        abort_if($announcement->published_at !== null, 422, 'Already published.');
        $announcement->update(['published_at' => now()]);
        $this->deliver($announcement);
        AuditLogger::record('announcement.publish', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id);

        return response()->json(['announcement' => $announcement->only('id', 'title', 'published_at')]);
    }

    /** Edit title or body (author, or the IT admin: N15). */
    public function updateAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        $this->mayManage($request, $announcement);
        $input = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'required', 'string', 'max:5000'],
        ]);
        $announcement->update($input + ['edited_at' => now(), 'edited_by' => $request->user()->id]);
        AuditLogger::record('announcement.update', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id, ['fields' => array_keys($input)]);

        return response()->json(['announcement' => $announcement->only('id', 'title', 'body', 'published_at', 'edited_at')]);
    }

    public function hideAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        $this->mayManage($request, $announcement);
        $announcement->update(['hidden_at' => now(), 'hidden_by' => $request->user()->id]);
        AuditLogger::record('announcement.hide', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id);

        return response()->json(['ok' => true]);
    }

    public function unhideAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        $this->mayManage($request, $announcement);
        $announcement->update(['hidden_at' => null, 'hidden_by' => null]);
        AuditLogger::record('announcement.unhide', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id);

        return response()->json(['ok' => true]);
    }

    /** Soft delete (author, or the IT admin: N15). */
    public function destroyAnnouncement(Request $request, Announcement $announcement): JsonResponse
    {
        $this->mayManage($request, $announcement);
        $announcement->delete();
        AuditLogger::record('announcement.delete', $announcement->conference_id, $request->user()->id, 'announcement', $announcement->id);

        return response()->json(['ok' => true]);
    }

    /** N15 (recommended, unconfirmed): the author, or the IT admin, may edit, hide or delete. */
    private function mayManage(Request $request, Announcement $announcement): void
    {
        $user = $request->user();
        abort_unless($announcement->author_id === $user->id || $user->hasRole(Access::IT_ADMIN), 403);
    }

    /** Resolve the audience into user rows and notify them (in-app + push). */
    private function deliver(Announcement $announcement): void
    {
        $users = AnnouncementAudience::users($announcement);
        NotificationService::notify($users, $announcement->conference_id, 'announcement',
            ['title' => $announcement->title, 'body' => $announcement->body],
            ['announcement_id' => $announcement->id]);
    }

    /**
     * Manual reminder for one form+period: notifies pastors of every district without a
     * submitted report — same recipient logic as the overdue sweep, deduped per day.
     */
    public function sendReminder(Request $request): JsonResponse
    {
        $input = $request->validate([
            'form_key' => ['required', 'string', 'exists:forms,key'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
        ]);
        $conference = $request->user()->conference;
        $form = Form::query()->where('key', $input['form_key'])->firstOrFail();
        $period = Period::findOrFail($input['period_id']);
        // L145: a retired form is chased no more for a period it is closed for.
        if (! $form->isOpenFor($period)) {
            throw AppException::invalid('form_retired', 'period_id');
        }

        // The structure listed on the period's start (L17).
        $on = $period->starts_on->toDateString();
        // The version governing the period decides who owes the report (D65, L118).
        $subjects = $form->subjectLevelFor($period) === 'zone'
            ? Zone::query()->whereIn('id', StructureTimeline::listedZoneIds($on))->get()->map(fn ($z) => ['type' => 'zone', 'id' => $z->id, 'name' => $z->name])
            : District::query()->whereIn('id', StructureTimeline::listedDistrictIds($on))->get()->map(fn ($d) => ['type' => 'district', 'id' => $d->id, 'name' => $d->name]);

        $sent = 0;
        foreach ($subjects as $subject) {
            $covered = Submission::query()->where('form_id', $form->id)->where('period_id', $period->id)
                ->where($subject['type'].'_id', $subject['id'])
                ->where('status', 'submitted')
                ->exists();
            if ($covered) {
                continue;
            }
            $key = "reminder:{$form->key}:{$period->id}:{$subject['type']}:{$subject['id']}:".ConferenceClock::today($form->conference_id);
            if (AppNotification::query()->where('type', 'report_reminder')->where('data->key', $key)->exists()) {
                continue;
            }
            $recipients = $subject['type'] === 'district'
                ? User::query()->where('status', 'approved')->whereHas('postings', fn ($q) => $q->activePastorate()->where('district_id', $subject['id']))->get()
                : User::query()->where('status', 'approved')->whereHas('postings', fn ($q) => $q->current()->where('post_type', Posting::TYPE_ZONE)->where('zone_id', $subject['id']))->get();
            NotificationService::notify($recipients, $conference->id, 'report_reminder',
                ['form' => $form->name, 'subject' => $subject['name'], 'period' => $period->label, 'due' => $form->dueOn($period)->toDateString()],
                ['key' => $key, 'form' => $form->key, 'period_id' => $period->id]);
            $sent += $recipients->count();
        }
        AuditLogger::record('reminder.send', $conference->id, $request->user()->id, 'form', $form->id, [
            'period_id' => $period->id, 'recipients' => $sent,
        ]);

        return response()->json(['recipients' => $sent]);
    }
}
