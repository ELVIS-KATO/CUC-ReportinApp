<?php

use App\Models\Church;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionSignoff;
use App\Services\RecipientResolver;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/*
 * The demo dataset backdates each send into its period's filing window. Everything the send wrote
 * moves with it, so the demo shows one date per send: the sent times, the history row, the
 * treasurer's confirmation, the notifications and the metrics. Audit rows are never changed.
 */

function ddIn(callable $fn): mixed
{
    $registrar = app(PermissionRegistrar::class);
    $previous = $registrar->getPermissionsTeamId();
    $id = test()->cuc()->id;
    $registrar->setPermissionsTeamId($id);
    try {
        return app(CurrentConference::class)->within($id, $fn);
    } finally {
        $registrar->setPermissionsTeamId($previous);
    }
}

it('backdates the send history row, the confirmation and the notifications with submitted_at', function () {
    $district = $this->district('Makerere');
    ddIn(function () use ($district) {
        foreach (['DD Church One', 'DD Church Two'] as $name) {
            Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']);
        }
    });
    $pastor = $this->makeUser('district_pastor', $district);
    $form = ddIn(fn () => Form::query()->where('key', 'monthly_financial')->firstOrFail());
    // A member of the form's receiving unit, so the send writes a "report submitted" notification.
    $unitId = ddIn(fn () => RecipientResolver::recipientUnitIds($form)->first());
    expect($unitId)->not->toBeNull();
    $receiver = $this->makeUser('departmental_director');
    ddIn(fn () => Posting::query()->create([
        'user_id' => $receiver->id, 'post_type' => Posting::TYPE_UNIT, 'position' => 'director',
        'department_id' => $unitId, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
    $period = ddIn(fn () => Period::query()->where('cycle', 'monthly')->orderByDesc('year')->orderByDesc('number')
        ->get()->first(fn (Period $p) => $p->starts_on->isPast()));

    $seeder = new DemoDataSeeder;
    $notificationsBefore = (int) DB::table('app_notifications')->max('id');
    $sent = ddIn(function () use ($seeder, $pastor, $form, $period) {
        $draft = SubmissionService::draft($pastor, $form, $period);
        $answers = (fn (Submission $s) => $this->generateAnswers($s))->call($seeder, $draft);
        $saved = SubmissionService::saveDraft($draft, $answers, [], $pastor);
        $warnings = array_column(array_filter(SubmissionService::preview($saved)['violations'] ?? [],
            fn ($v) => $v['severity'] === 'warning'), 'id');

        return SubmissionService::submit($saved, $pastor, $warnings);
    });
    expect($sent->status)->toBe('submitted');
    $windowHours = $sent->edit_window_ends_at ? $sent->submitted_at->diffInSeconds($sent->edit_window_ends_at) : null;
    // The treasurer side of a treasury send (D3): the seeder's authors are pastors, so stand one in.
    ddIn(fn () => SubmissionSignoff::query()->create([
        'conference_id' => $sent->conference_id, 'submission_id' => $sent->id,
        'side' => 'treasurer', 'user_id' => $pastor->id, 'signed_at' => now(),
    ]));
    $auditBefore = DB::table('audit_logs')->where('subject_type', 'submission')->where('subject_id', $sent->id)
        ->orderBy('id')->pluck('created_at')->all();

    $at = Carbon::parse($period->due_on ?? now())->subDays(3)->setTime(9, 30);
    $after = ddIn(fn () => (fn () => $this->backdateSend($sent, $at, false, $notificationsBefore))->call($seeder));

    $at = $at->toDateTimeString();
    expect($after->submitted_at->toDateTimeString())->toBe($at)
        ->and($after->first_submitted_at->toDateTimeString())->toBe($at)
        ->and($after->is_late)->toBeFalse()
        ->and($after->created_at->lte($after->submitted_at))->toBeTrue();
    if ($windowHours !== null) {
        expect($after->submitted_at->diffInSeconds($after->edit_window_ends_at))->toBe($windowHours);
    }

    $revision = DB::table('submission_revisions')->where('submission_id', $sent->id)->where('action', 'submit')->first();
    expect(Carbon::parse($revision->created_at)->toDateTimeString())->toBe($at);

    $signoff = DB::table('submission_signoffs')->where('submission_id', $sent->id)->first();
    expect(Carbon::parse($signoff->signed_at)->toDateTimeString())->toBe($at);

    $notifications = DB::table('app_notifications')->where('id', '>', $notificationsBefore)
        ->where('type', 'report_submitted')->where('data->submission_id', $sent->id)->pluck('created_at');
    expect($notifications)->not->toBeEmpty();
    foreach ($notifications as $created) {
        expect(Carbon::parse($created)->toDateTimeString())->toBe($at);
    }

    foreach (DB::table('metrics')->where('submission_id', $sent->id)->pluck('created_at') as $created) {
        expect(Carbon::parse($created)->toDateTimeString())->toBe($at);
    }

    // Audit rows keep the time the seeder ran.
    expect(DB::table('audit_logs')->where('subject_type', 'submission')->where('subject_id', $sent->id)
        ->orderBy('id')->pluck('created_at')->all())->toBe($auditBefore);

    // The history the app shows has the one date.
    $res = $this->getJson("/api/v1/submissions/{$sent->id}/revisions", $this->tokenHeaders($pastor))->assertOk();
    expect($res->json('data.0.created_at'))->toBe($after->submitted_at->toIso8601String());
});
