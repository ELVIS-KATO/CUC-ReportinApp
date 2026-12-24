<?php

use App\Console\Commands\NotifyReminders;
use App\Forms\LabelTokens;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Conference;
use App\Models\Department;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Intervention;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Posting;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\SubmissionChange;
use App\Models\SubmissionReceipt;
use App\Models\User;
use App\Services\GivingAccess;
use App\Services\RecipientResolver;
use App\Services\SectionVisibility;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). Sends reports of the current quarter and checks church_monthly across the 2027 switch: the 2026 rules (church_monthly monthly, "monthlies first").
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/*
 * Phase 1 rules (docs/p1/DESIGN.md section 10): grants and revocation, D2 giving visibility,
 * recipients' actions, tenant isolation, postings overlap, draft merge, edits, interventions,
 * announcements, reminders and form version governance.
 */

function p1h(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p1Period(string $cycle = 'quarterly'): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', $cycle)
        ->where('starts_on', '<=', now()->toDateString())
        ->orderByDesc('starts_on')->firstOrFail();
}

function p1SabbathAnswers(): array
{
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

    return $answers;
}

/** A sent sabbath_school_q (recipient: personal_ministry_amr_men) for the pastor's district. */
function p1SentSabbath(User $pastor): Submission
{
    return app(CurrentConference::class)->within($pastor->conference_id, function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, p1Period());
        SubmissionService::saveDraft($submission, p1SabbathAnswers());

        return SubmissionService::submit($submission->refresh(), $pastor);
    });
}

function p1Within(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

// ---------------------------------------------------------------- grants

test('re-seeding the roles revokes a permission removed from the grant table', function () {
    $conferenceId = $this->cuc()->id;
    app(PermissionRegistrar::class)->setPermissionsTeamId($conferenceId);
    $role = Role::query()->where('name', Access::PRESIDENT)->where('conference_id', $conferenceId)->firstOrFail();
    $role->givePermissionTo('data.purge');
    expect($role->fresh()->hasPermissionTo('data.purge'))->toBeTrue();

    DatabaseSeeder::seedRoles($conferenceId);

    expect($role->fresh()->hasPermissionTo('data.purge'))->toBeFalse()
        ->and($role->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(collect(Access::grants()[Access::PRESIDENT])->sort()->values()->all());
});

test('the role catalogue has the phase 1 names and no removed permission survives', function () {
    $names = Role::query()->pluck('name')->unique();
    expect($names)->toContain('system_owner', 'it_admin', 'church_treasurer')
        ->not->toContain('platform_owner', 'conference_admin');
    expect(Permission::query()->whereIn('name', [...Access::REMOVED_PERMISSIONS, ...array_keys(Access::RENAMED_PERMISSIONS)])->exists())->toBeFalse();
});

test('officers lose the admin routes; the IT admin keeps them', function () {
    $officer = $this->makeUser('executive_secretary');
    $admin = $this->makeUser('it_admin');

    $this->getJson('/api/v1/admin/users', p1h($officer))->assertForbidden();
    $this->getJson('/api/v1/admin/audit-logs', p1h($officer))->assertForbidden();
    $this->getJson('/api/v1/admin/users', p1h($admin))->assertOk();
    $this->getJson('/api/v1/staff', p1h($officer))->assertOk();
});

test('the IT admin sees no report content outside an intervention', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $admin = $this->makeUser('it_admin');

    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($admin))->assertForbidden();
    expect($this->getJson('/api/v1/submissions', p1h($admin))->assertOk()->json('meta.total'))->toBe(0);
    $index = $this->getJson('/api/v1/admin/report-index?reference='.$submission->reference_no, p1h($admin))->assertOk()->json('data');
    expect($index)->toHaveCount(1)->and($index[0])->not->toHaveKey('answers');
});

// ---------------------------------------------------------------- giving (D2)

test('giving by name: treasurer, pastorate and officers only', function () {
    $district = $this->district('Makerere');
    $church = p1Within(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'P1 Church', 'type' => 'organised']));
    $treasurer = $this->makeUser('church_treasurer');
    p1Within(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => Posting::CHURCH_TREASURER,
        'church_id' => $church->id, 'district_id' => $district->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));
    $pastor = $this->makeUser('district_pastor', $district);
    $otherPastor = $this->makeUser('district_pastor', $this->district('Masaka'));
    $president = $this->makeUser('president');
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'stewardship_development_pgd');
    $admin = $this->makeUser('it_admin');
    $leader = $this->makeUser('zone_leader');
    $this->postToZone($leader, $district->zone_id);

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($this->cuc()->id);
    $allows = fn (User $u) => p1Within(fn () => Gate::forUser($u)->allows('viewGiving', $church));
    expect($allows($treasurer))->toBeTrue()
        ->and($allows($pastor))->toBeTrue()
        ->and($allows($president))->toBeTrue()
        ->and($allows($otherPastor))->toBeFalse()
        ->and($allows($director))->toBeFalse()
        ->and($allows($admin))->toBeFalse()
        ->and($allows($leader))->toBeFalse();
});

test('giving sections are cut for viewers outside D2 and names are masked in interventions', function () {
    $definition = ['sections' => [
        ['key' => 'gv', 'personal_data' => 'giving', 'columns' => [['key' => 'member', 'member_name' => true], ['key' => 'amount']]],
        ['key' => 'x', 'fields' => [['key' => 'x1']]],
    ]];
    expect(GivingAccess::givingSections($definition))->toBe(['gv']);
    $masked = GivingAccess::maskNames($definition, ['gv' => ['rows' => [['member' => 'Jane', 'amount' => 5000]]], 'x' => ['x1' => 1]]);
    expect($masked['gv']['rows'][0])->toBe(['member' => GivingAccess::MASK, 'amount' => 5000])
        ->and($masked['x'])->toBe(['x1' => 1]);

    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->cuc()->id);
    [$cut] = p1Within(fn () => SectionVisibility::filter($definition, [], $director, $submission));
    expect(array_column($cut['sections'], 'key'))->toBe(['x']);
    [$full] = p1Within(fn () => SectionVisibility::filter($definition, [], $pastor, $submission));
    expect(array_column($full['sections'], 'key'))->toBe(['gv', 'x']);
});

// ---------------------------------------------------------------- recipients (D64, D74, D75)

test('only recipients return and mark received; officers outside the unit only view', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');
    $outsider = $this->makeUser('departmental_director');
    $this->postToUnit($outsider, 'youth_chaplaincy_music');
    $president = $this->makeUser('president');

    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($outsider))->assertForbidden();
    $view = $this->getJson("/api/v1/submissions/{$submission->id}", p1h($president))->assertOk();
    expect($view->json('submission.can.return'))->toBeFalse();
    $this->postJson("/api/v1/submissions/{$submission->id}/return", ['note' => 'Fix it.'], p1h($president))->assertForbidden();
    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], p1h($president))->assertForbidden();
    // Officers opening the report never count as receipt (D75).
    expect(SubmissionReceipt::query()->where('submission_id', $submission->id)->exists())->toBeFalse();

    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], p1h($recipient))->assertOk();
    expect(SubmissionReceipt::query()->where('submission_id', $submission->id)->value('source'))->toBe('manual')
        ->and($submission->fresh()->received_at)->not->toBeNull();
    $this->postJson("/api/v1/submissions/{$submission->id}/return", ['note' => 'Please correct B.'], p1h($recipient))->assertOk()
        ->assertJsonPath('submission.status', 'returned');
});

test('a recipient opening a sent report marks it received automatically, once (D75)', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');

    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($recipient))->assertOk();
    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($recipient))->assertOk();

    $receipts = SubmissionReceipt::query()->where('submission_id', $submission->id)->get();
    expect($receipts)->toHaveCount(1)
        ->and($receipts->first()->source)->toBe('auto')
        ->and($receipts->first()->received_by)->toBeNull()
        ->and($submission->fresh()->received_at)->not->toBeNull()
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'submission.received_auto')->where('subject_id', (string) $submission->id)->count())->toBe(1);
});

test('auto receipt can be switched off', function () {
    config(['cuc.auto_receipt_on_open' => false]);
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');

    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($recipient))->assertOk();
    expect(SubmissionReceipt::query()->where('submission_id', $submission->id)->exists())->toBeFalse();
});

test('ask for review notifies the filler and keeps the status', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');

    $this->postJson("/api/v1/submissions/{$submission->id}/review", ['note' => 'Check C.'], p1h($recipient))->assertOk()
        ->assertJsonPath('submission.status', 'submitted');
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_review_requested')->exists())->toBeTrue();
});

test('waivers belong to the recipients of the form', function () {
    $district = $this->district('Makerere');
    $form = Form::withoutGlobalScope('conference')->where('key', 'church_monthly')->firstOrFail();
    $period = p1Period('monthly');
    $recipient = $this->makeUser('president');
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');
    $body = ['form_id' => $form->id, 'period_id' => $period->id, 'subject_type' => 'district', 'subject_id' => $district->id, 'reason' => 'Pastor away'];

    $this->postJson('/api/v1/waivers', $body, p1h($director))->assertForbidden();
    $this->postJson('/api/v1/waivers', $body, p1h($recipient))->assertCreated()->assertJsonPath('waiver.subject_type', 'district');
    // The old body still works for the same rule.
    $this->postJson('/api/v1/waivers', ['district_id' => $this->district('Masaka')->id, 'form_id' => $form->id, 'period_id' => $period->id, 'reason' => 'Vacant'], p1h($recipient))->assertCreated();
});

// ---------------------------------------------------------------- tenancy

test('a user of another conference never sees this conference’s reports', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);

    $other = Conference::query()->create(['name' => 'Other Conference', 'slug' => 'other-p1']);
    DatabaseSeeder::seedRoles($other->id);
    $outsider = User::factory()->create(['conference_id' => $other->id]);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($other->id);
    $outsider->assignRole(Access::PRESIDENT);
    $registrar->setPermissionsTeamId(null);

    $this->getJson("/api/v1/submissions/{$submission->id}", p1h($outsider))->assertNotFound();
    expect($this->getJson('/api/v1/submissions', p1h($outsider))->json('meta.total'))->toBe(0);
});

// ---------------------------------------------------------------- postings (D31)

test('a second district pastor is a warning to acknowledge, then listed to fix', function () {
    $district = $this->district('Makerere');
    $this->makeUser('district_pastor', $district);
    $newcomer = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $admin = $this->makeUser('it_admin');
    $body = ['user_id' => $newcomer->id, 'post_type' => 'district', 'position' => 'district_pastor', 'district_id' => $district->id];

    $this->postJson('/api/v1/admin/postings', $body, p1h($admin))->assertStatus(409)
        ->assertJsonPath('error.code', 'posting_warnings')
        ->assertJsonPath('error.details.warnings.0', 'post_over_filled');
    $this->postJson('/api/v1/admin/postings', $body + ['acknowledge_warnings' => true], p1h($admin))->assertCreated()
        ->assertJsonPath('warnings.0', 'post_over_filled');

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->cuc()->id);
    expect($newcomer->fresh()->hasRole(Access::DISTRICT_PASTOR))->toBeTrue();
    $codes = collect($this->getJson('/api/v1/admin/postings/to-fix', p1h($admin))->assertOk()->json('data'))->pluck('code');
    expect($codes)->toContain('post_over_filled');
});

test('ending the last posting of a kind removes its role', function () {
    $admin = $this->makeUser('it_admin');
    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $created = $this->postJson('/api/v1/admin/postings', [
        'user_id' => $user->id, 'post_type' => 'zone', 'position' => 'zone_leader', 'zone_id' => $this->district('Makerere')->zone_id,
        'acknowledge_warnings' => true,
    ], p1h($admin))->assertCreated();

    $this->postJson('/api/v1/admin/postings/'.$created->json('posting.id').'/end', ['reason' => 'term ended'], p1h($admin))->assertOk()
        ->assertJsonPath('posting.status', 'ended');
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->cuc()->id);
    expect($user->fresh()->hasRole(Access::ZONE_LEADER))->toBeFalse();
});

// ---------------------------------------------------------------- draft merge (D66)

test('two people editing different fields merge; the same field is a conflict, the rest is kept', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('associate_pastor', $district, 'associate_pastor');
    $submission = p1Within(function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();

        return SubmissionService::draft($pastor, $form, p1Period());
    });
    $base = $submission->answers_version;

    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ['a' => ['a1' => 3]], 'changed_paths' => ['a.a1'], 'base_version' => $base], p1h($pastor))->assertOk();
    // Different field from the same base: merges silently, both notified.
    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ['a' => ['a2' => 4]], 'changed_paths' => ['a.a2'], 'base_version' => $base], p1h($associate))->assertOk();
    $answers = $submission->fresh()->answers;
    expect($answers['a']['a1'])->toBe(3)->and($answers['a']['a2'])->toBe(4);
    expect(AppNotification::query()->where('type', 'draft.merged')->whereIn('user_id', [$pastor->id, $associate->id])->count())->toBe(2);

    // Same field from the old base: 409 draft_conflict; the other path is still saved.
    $conflict = $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a1' => 9, 'a3' => 7]], 'changed_paths' => ['a.a1', 'a.a3'], 'base_version' => $base,
    ], p1h($associate))->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict');
    expect($conflict->json('error.details.paths.0.path'))->toBe('a.a1')
        ->and($conflict->json('error.details.paths.0.theirs'))->toBe(3)
        ->and($conflict->json('error.details.paths.0.mine'))->toBe(9);
    $answers = $submission->fresh()->answers;
    expect($answers['a']['a1'])->toBe(3)->and($answers['a']['a3'])->toBe(7);

    // The associate keeps theirs by re-sending with the newer version.
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a1' => 9]], 'changed_paths' => ['a.a1'], 'base_version' => $conflict->json('error.details.answers_version'), 'resolved_paths' => ['a.a1'],
    ], p1h($associate))->assertOk();
    expect($submission->fresh()->answers['a']['a1'])->toBe(9);
});

test('a second send is refused with already_sent', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);

    $this->postJson("/api/v1/submissions/{$submission->id}/submit", [], p1h($pastor))->assertStatus(409)
        ->assertJsonPath('error.code', 'already_sent')
        ->assertJsonPath('error.details.sent_by.id', $pastor->id);
});

// ---------------------------------------------------------------- edits after send (D26, D35, D50)

test('editing inside the window keeps status, lateness and receipt and records every change', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    expect($submission->edit_window_ends_at)->not->toBeNull();
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');
    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], p1h($recipient))->assertOk();
    $before = $submission->fresh();

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1'], 'note' => 'typo'], p1h($pastor))
        ->assertOk()->assertJsonPath('submission.status', 'submitted')->assertJsonPath('submission.edited.count', 1);

    $after = $submission->fresh();
    expect($after->reference_no)->toBe($before->reference_no)
        ->and($after->is_late)->toBe($before->is_late)
        ->and($after->received_at?->toIso8601String())->toBe($before->received_at?->toIso8601String())
        ->and($after->answers['a']['a1'])->toBe(6);
    // DESIGN 6.2: one row per changed path — the named field and the total it feeds (a4 = a1 + a2 + a3).
    $changes = SubmissionChange::query()->where('submission_id', $submission->id)->orderBy('id')->get();
    expect($changes->pluck('field_path')->all())->toBe(['a.a1', 'a.a4'])
        ->and($changes[0]->old_value)->toBe(2)->and($changes[0]->new_value)->toBe(6)
        ->and((float) $changes[1]->new_value - (float) $changes[1]->old_value)->toBe(4.0);
    expect(AppNotification::query()->where('user_id', $recipient->id)->where('type', 'report_edited')->exists())->toBeTrue();
    $history = $this->getJson("/api/v1/submissions/{$submission->id}/changes", p1h($recipient))->assertOk()->json('data');
    expect($history[0]['field_path'])->toBe('a.a1');
});

test('after the window an edit needs a granted request', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $submission->forceFill(['edit_window_ends_at' => now()->subMinute()])->save();
    $admin = $this->makeUser('it_admin');
    $edit = ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1']];

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", $edit, p1h($pastor))->assertStatus(422)->assertJsonPath('error.code', 'edit_window_closed');
    $request = $this->postJson("/api/v1/submissions/{$submission->id}/edit-requests", ['reason' => 'Wrong figure in A1'], p1h($pastor))->assertCreated();
    $this->postJson("/api/v1/submissions/{$submission->id}/edit-requests", ['reason' => 'again'], p1h($pastor))->assertStatus(409)->assertJsonPath('error.code', 'edit_request_pending');

    $this->getJson('/api/v1/admin/edit-requests?status=pending', p1h($admin))->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/admin/edit-requests/'.$request->json('edit_request.id').'/grant', ['hours' => 2], p1h($admin))->assertOk()
        ->assertJsonPath('edit_request.status', 'granted');
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'edit_request_decided')->exists())->toBeTrue();

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", $edit, p1h($pastor))->assertOk();
    expect(SubmissionChange::query()->where('submission_id', $submission->id)->value('reason'))->toBe('edit_grant');
});

// ---------------------------------------------------------------- interventions (D62, D69)

test('an intervention needs a recipient’s approval, is read-only, audited and time-limited', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = p1SentSabbath($pastor);
    $admin = $this->makeUser('it_admin');
    $recipient = $this->makeUser('departmental_director');
    $this->postToUnit($recipient, 'personal_ministry_amr_men');
    $president = $this->makeUser('president');

    $id = $this->postJson('/api/v1/interventions', ['submission_id' => $submission->id, 'reason' => 'Totals look broken'], p1h($admin))
        ->assertCreated()->json('intervention.id');
    $this->postJson('/api/v1/interventions', ['submission_id' => $submission->id, 'reason' => 'again please'], p1h($admin))->assertStatus(409)
        ->assertJsonPath('error.code', 'intervention_pending');
    expect(AppNotification::query()->where('user_id', $recipient->id)->where('type', 'intervention_requested')->exists())->toBeTrue();

    $this->getJson("/api/v1/interventions/{$id}/report", p1h($admin))->assertStatus(422);
    // An officer who does not receive the form cannot decide.
    $this->postJson("/api/v1/interventions/{$id}/approve", ['hours' => 4], p1h($president))->assertForbidden();
    $this->postJson("/api/v1/interventions/{$id}/approve", ['hours' => 4], p1h($recipient))->assertOk()->assertJsonPath('intervention.status', 'approved');

    $report = $this->getJson("/api/v1/interventions/{$id}/report", p1h($admin))->assertOk();
    expect($report->json('submission.read_only'))->toBeTrue()
        ->and($report->json('submission.answers.a.a1'))->toBe(2);
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'intervention.view')->count())->toBe(1);
    // Looking never marks the report received.
    expect(SubmissionReceipt::query()->where('submission_id', $submission->id)->exists())->toBeFalse();

    Intervention::query()->whereKey($id)->update(['expires_at' => now()->subMinute()]);
    $this->getJson("/api/v1/interventions/{$id}/report", p1h($admin))->assertStatus(422)->assertJsonPath('error.code', 'intervention_not_live');
});

// ---------------------------------------------------------------- announcements (D40)

test('announcements reach exactly their audience and hidden ones disappear', function () {
    $author = $this->makeUser('president');
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'youth_chaplaincy_music');

    $id = $this->postJson('/api/v1/admin/announcements', ['title' => 'Pastors meeting', 'body' => 'Friday', 'audience_kind' => 'pastors'], p1h($author))
        ->assertCreated()->json('announcement.id');
    $titles = fn (User $u) => collect($this->getJson('/api/v1/announcements', p1h($u))->assertOk()->json('data'))->pluck('title');
    expect($titles($pastor))->toContain('Pastors meeting')
        ->and($titles($director))->not->toContain('Pastors meeting');
    expect(AppNotification::query()->where('type', 'announcement')->where('user_id', $pastor->id)->exists())->toBeTrue()
        ->and(AppNotification::query()->where('type', 'announcement')->where('user_id', $director->id)->exists())->toBeFalse();

    $this->postJson("/api/v1/admin/announcements/{$id}/hide", [], p1h($director))->assertForbidden();
    $this->postJson("/api/v1/admin/announcements/{$id}/hide", [], p1h($author))->assertOk();
    expect($titles($pastor))->not->toContain('Pastors meeting');
    $this->deleteJson("/api/v1/admin/announcements/{$id}", [], p1h($author))->assertOk();
    expect(Announcement::withTrashed()->find($id)->trashed())->toBeTrue();
});

// ---------------------------------------------------------------- reminders (D34)

test('reminders fire on every day of the policy window, honouring every_days and weekdays', function () {
    $due = Carbon::parse('2027-02-05', 'Africa/Kampala');
    $rule = ['start_days_before' => 7, 'every_days' => 1, 'continue_days_after' => 5, 'weekdays' => null];
    $fires = fn (string $day, array $r = []) => NotifyReminders::firesToday($r + $rule, $due, Carbon::parse($day, 'Africa/Kampala'));

    expect($fires('2027-01-28'))->toBeFalse()
        ->and($fires('2027-01-29'))->toBeTrue()
        ->and($fires('2027-02-01'))->toBeTrue()
        ->and($fires('2027-02-10'))->toBeTrue()
        ->and($fires('2027-02-11'))->toBeFalse()
        ->and($fires('2027-01-30', ['every_days' => 2]))->toBeFalse()
        ->and($fires('2027-01-31', ['every_days' => 2]))->toBeTrue()
        ->and($fires('2027-02-05', ['weekdays' => ['fri']]))->toBeTrue()
        ->and($fires('2027-02-04', ['weekdays' => ['fri']]))->toBeFalse();
});

test('a waived subject gets no reminder', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('ends_on', '>=', now()->subDays(80)->toDateString())->orderBy('ends_on')->firstOrFail();
    $due = $form->dueOn($period);
    p1Within(fn () => PeriodWaiver::query()->create([
        'form_id' => $form->id, 'period_id' => $period->id, 'subject_type' => 'district', 'district_id' => $district->id,
        'reason' => 'away', 'granted_by' => $pastor->id, 'granted_at' => now(),
    ]));

    $this->travelTo($due->copy()->subDays(1)->setTime(9, 0));
    $this->artisan('reports:notify-reminders')->assertSuccessful();
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_reminder')
        ->where('data->form', 'sabbath_school_q')->where('data->period_id', $period->id)->exists())->toBeFalse();
});

// ---------------------------------------------------------------- form versions (D70, D72)

test('the President’s report is monthly until 2026 ends and quarterly from 2027', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'church_monthly')->firstOrFail();
    $period = fn (string $cycle, int $year, int $n) => Period::withoutGlobalScope('conference')
        ->where('conference_id', $form->conference_id)->where('cycle', $cycle)->where('year', $year)->where('number', $n)->first();

    $dec = $period('monthly', 2026, 12);
    $jan = $period('monthly', 2027, 1);
    $q1 = $period('quarterly', 2027, 1);
    app(CurrentConference::class)->set($form->conference_id);
    expect($form->versionForPeriod($dec)?->cycle)->toBe('monthly')
        ->and($form->cycle)->toBe('monthly');
    if ($jan) {
        expect($form->appliesToPeriod($jan))->toBeFalse();
    }
    if ($q1) {
        $v2 = $form->versionForPeriod($q1);
        expect($v2?->cycle)->toBe('quarterly')
            ->and($v2->applies_from->toDateString())->toBe('2027-01-01');
        $labels = collect($v2->definition['sections'][0]['columns'])->pluck('label.en');
        expect($labels)->toContain('Tithe performance of the quarter')
            ->and(LabelTokens::apply(['l' => 'by {qe} {y}'], $q1)['l'])->toBe('by Mar 2027');
    }
    expect(FormVersion::query()->where('form_id', $form->id)->count())->toBe(2);
});

// ---------------------------------------------------------------- treasurer registrations (D37)

test('a treasurer registers for a church and the district pastor approves', function () {
    $district = $this->district('Makerere');
    $church = p1Within(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'P1 Treasury Church', 'type' => 'organised']));
    $pastor = $this->makeUser('district_pastor', $district);
    $otherPastor = $this->makeUser('district_pastor', $this->district('Masaka'));

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Grace Treasurer', 'phone' => '+256701234999', 'email' => 'grace.treasurer@example.test', 'password' => 'Treasurer-26',
        'zone_id' => $district->zone_id, 'district_id' => $district->id, 'position' => 'church_treasurer', 'church_id' => $church->id,
        'accept_policy' => true,
    ])->assertCreated();
    $user = User::withoutGlobalScopes()->where('email', 'grace.treasurer@example.test')->firstOrFail();
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'registration_pending')->exists())->toBeTrue();

    expect($this->getJson('/api/v1/treasurer-registrations', p1h($pastor))->assertOk()->json('data.0.id'))->toBe($user->id);
    $this->postJson("/api/v1/treasurer-registrations/{$user->id}/approve", [], p1h($otherPastor))->assertForbidden();
    $this->postJson("/api/v1/treasurer-registrations/{$user->id}/approve", [], p1h($pastor))->assertOk();

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->cuc()->id);
    expect($user->fresh()->status)->toBe('approved')
        ->and($user->fresh()->hasRole(Access::CHURCH_TREASURER))->toBeTrue()
        ->and($user->fresh()->currentChurchIds()->all())->toBe([$church->id]);
});

// ---------------------------------------------------------------- data migrations

test('the phase 1 migrations left one office per officer and routed every seeded form', function () {
    $conferenceId = $this->cuc()->id;
    $offices = Department::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('kind', 'office')->pluck('key')->sort()->values()->all();
    expect($offices)->toBe(['executive_secretary', 'executive_treasurer', 'president']);

    $districtMonthly = Form::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('key', 'district_monthly')->firstOrFail();
    $recipients = p1Within(fn () => RecipientResolver::recipientUnitIds($districtMonthly->load('audiences')));
    expect($recipients->count())->toBeGreaterThan(1);
    expect(ReportingPolicy::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
        ->where('key', 'send_gate')->where('cycle', 'quarterly')->pluck('value')->all())->toContain('after_monthlies', 'after_period_end');
});
