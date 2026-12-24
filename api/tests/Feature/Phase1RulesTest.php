<?php

use App\Models\AppNotification;
use App\Models\Church;
use App\Models\EditRequest;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\Intervention;
use App\Models\Period;
use App\Models\Posting;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\SubmissionChange;
use App\Models\SubmissionReceipt;
use App\Models\SubmissionSignoff;
use App\Models\User;
use App\Services\ReportingRules;
use App\Services\SignOffService;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). Sends reports of the current quarter and checks the send rule of Q4 2026: the 2026 rules ("monthlies first").
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/*
 * Phase 1 rules not covered by Phase1Test (docs/p1/DESIGN.md 10.3): treasury sign-off, posting
 * transfer, send-gate policy dates and preview, edit-request refusal and grant expiry, fill rights
 * of a zone leader, and tenant scoping of every new table.
 */

function p1rh(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p1rWithin(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p1rQuarter(int $year, int $number): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('year', $year)->where('number', $number)->firstOrFail();
}

/** A sent sabbath_school_q for the pastor's district, in the quarter that is open today. */
function p1rSent(User $pastor): Submission
{
    return p1rWithin(function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $period = Period::query()->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('starts_on')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, $period);
        $answers = [
            'head' => ['coordinator_name' => 'Jane Nansubuga', 'coordinator_contact' => '0772000111'],
            'a' => ['a1' => 2, 'a2' => 1, 'a3' => 5, 'a5' => 3, 'a6' => 4, 'a7' => 5],
            'j' => ['j1' => 8, 'j2' => 5, 'j3' => 10, 'j4' => 6],
            'h' => ['h1' => 0, 'h2' => 0, 'h3' => 0, 'h4' => 0],
            'l' => ['l_declaration' => true, 'l_leader_name' => 'Test Pastor'],
        ];
        foreach (['b' => 9, 'c' => 9, 'd' => 7, 'e' => 8, 'f' => 6, 'g' => 7, 'i' => 6] as $section => $count) {
            for ($n = 1; $n <= $count; $n++) {
                $answers[$section]["{$section}{$n}"] = 0;
            }
        }
        SubmissionService::saveDraft($submission, $answers);

        return SubmissionService::submit($submission->refresh(), $pastor);
    });
}

// ---------------------------------------------------------------- treasury sign-off (D3)

test('a treasury report is final only when the treasurer sent it and the district pastor confirmed it', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $otherPastor = $this->makeUser('district_pastor', $this->district('Masaka'));
    $admin = $this->makeUser('it_admin');
    $church = p1rWithin(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'Sign-off Church', 'type' => 'organised']));

    $treasurer = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $this->postJson('/api/v1/admin/postings', [
        'user_id' => $treasurer->id, 'post_type' => 'church', 'position' => 'church_treasurer',
        'district_id' => $district->id, 'church_id' => $church->id, 'acknowledge_warnings' => true,
    ], p1rh($admin))->assertCreated();

    $submission = p1rWithin(function () use ($church, $district, $treasurer) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $form->forceFill(['requires_sign_off' => true])->save();
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id,
            'period_id' => Period::query()->where('cycle', 'quarterly')->value('id'),
            'subject_type' => 'church', 'district_id' => $district->id, 'zone_id' => $district->zone_id, 'church_id' => $church->id,
            'status' => 'submitted', 'answers' => [], 'submitted_by' => $treasurer->id, 'submitted_at' => now(),
        ]);
        SignOffService::recordSend($submission->load('form'), $treasurer->fresh());

        return $submission;
    });
    expect($submission->fresh()->finalised_at)->toBeNull();

    $this->postJson("/api/v1/submissions/{$submission->id}/sign-off", [], p1rh($otherPastor))->assertForbidden();
    $res = $this->postJson("/api/v1/submissions/{$submission->id}/sign-off", [], p1rh($pastor))->assertOk();
    expect($res->json('submission.sign_off.treasurer'))->not->toBeNull()
        ->and($res->json('submission.sign_off.pastor'))->not->toBeNull()
        ->and($res->json('submission.sign_off.finalised_at'))->not->toBeNull();

    // N4 (recommended): a later edit or return clears the confirmation.
    p1rWithin(fn () => SignOffService::clear($submission->fresh(), 'edited', [SignOffService::PASTOR]));
    expect($submission->fresh()->finalised_at)->toBeNull()
        ->and(p1rWithin(fn () => SubmissionSignoff::query()->where('submission_id', $submission->id)->whereNull('cleared_at')->pluck('side')->all()))
        ->toBe([SignOffService::TREASURER]);
});

// ---------------------------------------------------------------- postings: transfer and fill rights

test('a transfer ends the old posting, opens the new one with a handover and moves pending edit requests', function () {
    $district = $this->district('Makerere');
    $outgoing = $this->makeUser('district_pastor', $district);
    $incoming = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $admin = $this->makeUser('it_admin');
    $submission = p1rSent($outgoing);
    $submission->forceFill(['edit_window_ends_at' => now()->subMinute()])->save();
    $this->postJson("/api/v1/submissions/{$submission->id}/edit-requests", ['reason' => 'Wrong figure'], p1rh($outgoing))->assertCreated();

    $from = p1rWithin(fn () => Posting::query()->where('user_id', $outgoing->id)->where('post_type', 'district')->firstOrFail());
    $res = $this->postJson('/api/v1/admin/postings/transfer', [
        'posting_id' => $from->id, 'ends_on' => now()->toDateString(), 'to_user_id' => $incoming->id,
        'starts_on' => now()->addDay()->toDateString(), 'acknowledge_warnings' => true,
    ], p1rh($admin))->assertCreated();

    expect($res->json('posting.handover_from_id'))->toBe($from->id)
        ->and($res->json('posting.user.id'))->toBe($incoming->id)
        ->and($from->fresh()->ends_on->toDateString())->toBe(now()->toDateString())
        ->and(p1rWithin(fn () => EditRequest::query()->where('submission_id', $submission->id)->value('requested_by')))->toBe($incoming->id);
});

test('a zone leader without a pastor posting in the district cannot fill its report', function () {
    $district = $this->district('Makerere');
    $leader = $this->makeUser('zone_leader');
    $this->postToZone($leader, $district->zone_id);
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();

    $this->postJson("/api/v1/forms/district_monthly/periods/{$period->id}/draft", ['district_id' => $district->id], p1rh($leader))
        ->assertForbidden();
});

// ---------------------------------------------------------------- reporting policies (D33)

test('the quarterly send rule is "monthlies first" for Q4 2026 and "after the quarter ends" from Q1 2027', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    [$q4, $q1] = p1rWithin(fn () => [
        ReportingRules::value($form, p1rQuarter(2026, 4), 'send_gate'),
        ReportingRules::value($form, p1rQuarter(2027, 1), 'send_gate'),
    ]);
    expect($q4)->toBe('after_monthlies')->and($q1)->toBe('after_period_end');
});

test('a policy change applies from the next period only, is previewed and audited', function () {
    $admin = $this->makeUser('it_admin');
    $body = ['scope' => 'cycle', 'cycle' => 'monthly', 'key' => 'edit_window_hours', 'value' => 12];
    $nextMonth = p1rWithin(fn () => Period::query()->where('cycle', 'monthly')->where('starts_on', '>', now('Africa/Kampala')->toDateString())
        ->orderBy('starts_on')->firstOrFail());

    $preview = $this->postJson('/api/v1/admin/reporting-policies/preview', $body, p1rh($admin))->assertOk();
    expect($preview->json('effective_from'))->toBe($nextMonth->starts_on->toDateString());

    $this->putJson('/api/v1/admin/reporting-policies', $body, p1rh($admin))->assertOk();
    $this->putJson('/api/v1/admin/reporting-policies', ['scope' => 'cycle', 'cycle' => 'monthly', 'key' => 'edit_window_hours', 'value' => -1], p1rh($admin))
        ->assertStatus(422);
    // Officers and pastors do not set policy.
    $this->putJson('/api/v1/admin/reporting-policies', $body, p1rh($this->makeUser('president')))->assertForbidden();

    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $current = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();
    app()->forgetScopedInstances();
    [$now, $next] = p1rWithin(fn () => [
        ReportingRules::value($form, $current, 'edit_window_hours'),
        ReportingRules::value($form, $nextMonth, 'edit_window_hours'),
    ]);
    expect($now)->toBe(48)->and($next)->toBe(12);
    expect(p1rWithin(fn () => ReportingPolicy::query()->where('key', 'edit_window_hours')->value('effective_from')->toDateString()))
        ->toBe($nextMonth->starts_on->toDateString());
});

// ---------------------------------------------------------------- edit requests (D35)

test('a refused edit request leaves the report closed, and an expired grant stops editing', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $admin = $this->makeUser('it_admin');
    $submission = p1rSent($pastor);
    $submission->forceFill(['edit_window_ends_at' => now()->subMinute()])->save();
    $edit = ['answers' => ['a' => ['a1' => 7]], 'changed_paths' => ['a.a1']];

    $first = $this->postJson("/api/v1/submissions/{$submission->id}/edit-requests", ['reason' => 'Wrong figure'], p1rh($pastor))->assertCreated();
    $list = $this->getJson('/api/v1/admin/edit-requests?status=pending', p1rh($admin))->assertOk()->json('data.0');
    expect($list)->not->toHaveKey('answers');
    $this->postJson('/api/v1/admin/edit-requests/'.$first->json('edit_request.id').'/refuse', ['note' => 'Ask the office'], p1rh($admin))
        ->assertOk()->assertJsonPath('edit_request.status', 'refused');
    $this->postJson("/api/v1/submissions/{$submission->id}/edits", $edit, p1rh($pastor))->assertStatus(422);

    $second = $this->postJson("/api/v1/submissions/{$submission->id}/edit-requests", ['reason' => 'Still wrong'], p1rh($pastor))->assertCreated();
    $this->postJson('/api/v1/admin/edit-requests/'.$second->json('edit_request.id').'/grant', ['hours' => 1], p1rh($admin))->assertOk();
    p1rWithin(fn () => EditRequest::query()->whereKey($second->json('edit_request.id'))->update(['grant_ends_at' => now()->subMinute()]));
    $this->postJson("/api/v1/submissions/{$submission->id}/edits", $edit, p1rh($pastor))->assertStatus(422)
        ->assertJsonPath('error.code', 'edit_window_closed');
    expect(p1rWithin(fn () => SubmissionChange::query()->where('submission_id', $submission->id)->count()))->toBe(0);
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'edit_request_decided')->count())->toBe(2);
});

// ---------------------------------------------------------------- tenancy of the new tables

test('every new phase 1 table is scoped to the conference', function () {
    $models = [FormAudience::class, SubmissionChange::class, EditRequest::class, SubmissionSignoff::class,
        Intervention::class, ReportingPolicy::class, SubmissionReceipt::class, Posting::class];
    foreach ($models as $model) {
        expect(in_array('conference', array_keys((new $model)->getGlobalScopes()), true))->toBeTrue("{$model} has no conference scope");
    }

    // Outside a conference context nothing is visible; inside another conference neither.
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    p1rSent($pastor);
    expect(p1rWithin(fn () => FormAudience::query()->count()))->toBeGreaterThan(0);
    app(CurrentConference::class)->set(null);
    expect(FormAudience::query()->count())->toBe(0);
});
