<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Correction;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\District;
use App\Models\DraftFieldEdit;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\NotificationService;
use App\Services\ReportScope;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). Sends reports of the current quarter and fills the monthly church grid: the 2026 rules (church_monthly monthly, "monthlies first").
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/** Fresh headers for $user after resetting the memoised sanctum guard (test-app quirk). */
function be(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function expectSubmissionDetail(TestResponse $response): void
{
    expect($response->json('submission.definition.sections'))->toBeArray()
        ->and($response->json('submission.answers'))->toBeArray();
}

/** Quarter period whose window has started (same pick the pipeline tests use). */
function wflowPeriod(string $cycle = 'quarterly'): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', $cycle)
        ->orderByDesc('year')->orderByDesc('number')
        ->get()
        ->first(fn (Period $p) => $p->starts_on->isPast())
            ?? Period::withoutGlobalScope('conference')->where('cycle', $cycle)->firstOrFail();
}

/** Complete sabbath-school answers (duplicate of the pipeline helper under a distinct name). */
function ssComplete(): array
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

/** A submitted sabbath_school_q for the district, written through the service (no HTTP). */
function submittedSabbath(District $district, User $pastor, ?Period $period = null): Submission
{
    return app(CurrentConference::class)->within($district->conference_id, function () use ($pastor, $period) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, $period ?? wflowPeriod());
        SubmissionService::saveDraft($submission, ssComplete());

        return SubmissionService::submit($submission->refresh(), $pastor);
    });
}

/** A current zone posting (D38, D40): how a zone leader leads a zone after p1. */
function makeZoneLeader(User $user, District $district): void
{
    test()->postToZone($user, $district->zone_id);
}

/** A current unit posting (D40): how a director belongs to a department after p1. */
function makeDepartmental(User $user, string $departmentKey): void
{
    test()->postToUnit($user, $departmentKey);
}

function makeDelegation(User $user, string $scopeType, ?int $scopeId, ?int $formId = null): void
{
    app(CurrentConference::class)->within($user->conference_id, fn () => Delegation::query()->create([
        'user_id' => $user->id, 'form_id' => $formId, 'scope_type' => $scopeType,
        'scope_id' => $scopeId, 'granted_by' => $user->id,
    ]));
}

test('return → edit → resubmit keeps revisions, resolves the correction, keeps the reference', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    // Only a recipient returns (D64): sabbath_school_q goes to Personal Ministry.
    $officer = $this->makeUser('departmental_director');
    makeDepartmental($officer, 'personal_ministry_amr_men');
    $submission = submittedSabbath($district, $pastor);
    $reference = $submission->reference_no;
    $metricCount = Metric::withoutGlobalScope('conference')->where('submission_id', $submission->id)->count();

    $returned = $this->postJson("/api/v1/submissions/{$submission->id}/return", ['note' => 'Fix section b.'], be($officer));
    $returned->assertOk()->assertJsonPath('submission.status', 'returned');
    expectSubmissionDetail($returned);

    $correction = Correction::withoutGlobalScope('conference')->where('submission_id', $submission->id)->firstOrFail();
    expect($correction->requested_by)->toBe($officer->id)->and($correction->resolved_at)->toBeNull();
    // Pastor got the in-app notification; the returner did not notify themselves.
    expect(AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_returned')->exists())->toBeTrue();
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'submission.return')->where('subject_id', (string) $submission->id)->exists())->toBeTrue();

    $resubmit = $this->postJson("/api/v1/submissions/{$submission->id}/submit", [], be($pastor));
    $resubmit->assertOk()->assertJsonPath('submission.status', 'submitted')
        ->assertJsonPath('submission.reference_no', $reference);

    $correction->refresh();
    expect($correction->resolved_at)->not->toBeNull()->and($correction->resolved_by)->toBe($pastor->id);
    expect(AppNotification::query()->where('user_id', $officer->id)->where('type', 'report_resubmitted')->exists())->toBeTrue();

    $revisions = $this->getJson("/api/v1/submissions/{$submission->id}/revisions", be($pastor));
    expect($revisions->json('data.*.action'))->toBe(['submit', 'return', 'resubmit']);
    // Metrics rebuilt: same fields, same values, no duplicates.
    expect(Metric::withoutGlobalScope('conference')->where('submission_id', $submission->id)->count())->toBe($metricCount);
});

test('returning lifts the carry-forward lock so carried cells can be corrected', function () {
    $district = $this->district('Makerere');
    [$alpha, $beta] = app(CurrentConference::class)->within($district->conference_id, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'company']),
    ]);
    $pastor = $this->makeUser('district_pastor', $district);
    $officer = $this->makeUser('executive_secretary');
    $form = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    [$q1, $q2] = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->orderBy('year')->orderBy('number')->limit(2)->get()->values()->all();
    $rowA = 'church_'.$alpha->id;
    $rowB = 'church_'.$beta->id;
    $row = fn (int $beginning) => [
        '3a' => 40, '3b' => 38, '3c' => $beginning,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];
    $headers = be($pastor);

    // Q1 submitted → Q2 carries 3c = 110 from Q1 column 6 per church.
    $id1 = $this->postJson("/api/v1/forms/{$form->key}/periods/{$q1->id}/draft", [], $headers)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id1}", ['answers' => ['stats' => [$rowA => $row(100), $rowB => $row(50)], 'decl' => ['declaration' => true]]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$id1}/submit", [], $headers)->assertOk();

    $draft2 = $this->postJson("/api/v1/forms/{$form->key}/periods/{$q2->id}/draft", [], $headers)->assertOk();
    $id2 = $draft2->json('submission.id');
    // The carried cell cannot be overwritten while locked.
    $this->putJson("/api/v1/submissions/{$id2}", ['answers' => ['stats' => [$rowA => $row(999), $rowB => $row(50)]]], $headers)->assertOk();
    expect(Submission::withoutGlobalScope('conference')->findOrFail($id2)->answers['stats'][$rowA]['3c'])->toBe(110);

    // Submit Q2 (all fields present after save), then an officer returns it.
    $this->putJson("/api/v1/submissions/{$id2}", ['answers' => [
        'stats' => [$rowA => $row(110), $rowB => $row(60)],
        'decl' => ['declaration' => true],
    ]], $headers);
    $this->postJson("/api/v1/submissions/{$id2}/submit", [], $headers)->assertOk();

    $this->postJson("/api/v1/submissions/{$id2}/return", ['note' => 'Correct beginning membership.'], be($officer))->assertOk();
    expect(Submission::withoutGlobalScope('conference')->findOrFail($id2)->answers['_meta']['carry'] ?? null)->toBeNull();

    $this->putJson("/api/v1/submissions/{$id2}", ['answers' => ['stats' => [$rowA => $row(999), $rowB => $row(60)]]], be($pastor))->assertOk();
    expect(Submission::withoutGlobalScope('conference')->findOrFail($id2)->answers['stats'][$rowA]['3c'])->toBe(999);
});

test('preview returns recalculated answers and violations without changing state', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $submission = app(CurrentConference::class)->within($district->conference_id, function () use ($pastor) {
        $form = Form::query()->where('key', 'sabbath_school_q')->firstOrFail();
        $s = SubmissionService::draft($pastor, $form, wflowPeriod());

        return SubmissionService::saveDraft($s, ssComplete());
    });

    $preview = $this->postJson("/api/v1/submissions/{$submission->id}/preview", [], be($pastor));
    $preview->assertOk()->assertJsonStructure(['answers', 'completeness' => ['pct', 'missing'], 'violations']);
    expect((float) $preview->json('completeness.pct'))->toBe(100.0)
        ->and(Submission::withoutGlobalScope('conference')->findOrFail($submission->id)->status)->toBe('draft');
});

test('received sets received_at for a recipient; reopen no longer exists (edit requests replace it)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $secretary = $this->makeUser('executive_secretary');
    $recipient = $this->makeUser('departmental_director');
    makeDepartmental($recipient, 'personal_ministry_amr_men'); // receives sabbath_school_q
    $admin = $this->makeUser('it_admin');
    $submission = submittedSabbath($district, $pastor);

    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], be($pastor))->assertForbidden();
    // D64: officers who do not receive the form view it but do not mark it received.
    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], be($secretary))->assertForbidden();
    $received = $this->postJson("/api/v1/submissions/{$submission->id}/received", [], be($recipient))
        ->assertOk()
        ->assertJsonPath('submission.status', 'submitted');
    expectSubmissionDetail($received);
    expect(Submission::withoutGlobalScope('conference')->findOrFail($submission->id)->received_at)->not->toBeNull();

    $this->postJson("/api/v1/submissions/{$submission->id}/reopen", ['note' => 'Wrong period.'], be($admin))->assertNotFound();
});

test('report scope: the list and show honour the data-scope table', function () {
    $makerere = $this->district('Makerere');           // CKZ
    $masaka = $this->district('Masaka');               // SBS
    $pastor = $this->makeUser('district_pastor', $makerere);
    $own = submittedSabbath($makerere, $pastor);
    $otherPastor = $this->makeUser('district_pastor', $masaka);
    $other = submittedSabbath($masaka, $otherPastor);

    $zoneLeader = $this->makeUser('zone_leader', $makerere, 'zone_leader');
    makeZoneLeader($zoneLeader, $makerere);
    $deptOwned = $this->makeUser('departmental_director');
    makeDepartmental($deptOwned, 'personal_ministry_amr_men'); // owns sabbath_school_q
    $deptOther = $this->makeUser('departmental_director');
    makeDepartmental($deptOther, 'health_ministries');
    $officer = $this->makeUser('president');
    $assistant = $this->makeUser('officer_assistant');
    $delegateIn = $this->makeUser('delegated_user');
    makeDelegation($delegateIn, 'district', $masaka->id);
    $delegateOut = $this->makeUser('delegated_user');
    makeDelegation($delegateOut, 'district', $makerere->id);

    Auth::forgetGuards();

    // show
    $this->getJson("/api/v1/submissions/{$own->id}", be($pastor))->assertOk();
    $this->getJson("/api/v1/submissions/{$other->id}", be($pastor))->assertForbidden();
    $this->getJson("/api/v1/submissions/{$own->id}", be($zoneLeader))->assertOk();   // same zone
    $this->getJson("/api/v1/submissions/{$other->id}", be($zoneLeader))->assertForbidden();
    $this->getJson("/api/v1/submissions/{$other->id}", be($deptOwned))->assertOk();   // owned form
    $this->getJson("/api/v1/submissions/{$other->id}", be($deptOther))->assertForbidden(); // D27: only owned, received or Seen by
    $this->getJson("/api/v1/submissions/{$other->id}", be($officer))->assertOk();
    $this->getJson("/api/v1/submissions/{$other->id}", be($assistant))->assertOk();
    $this->getJson("/api/v1/submissions/{$other->id}", be($delegateIn))->assertOk();   // in delegation
    $this->getJson("/api/v1/submissions/{$other->id}", be($delegateOut))->assertForbidden();

    // list: pastor sees only own district; officer sees both and gets pastor contacts
    $list = $this->getJson('/api/v1/submissions', be($pastor));
    $list->assertOk();
    expect(collect($list->json('data'))->pluck('id')->all())->toBe([$own->id]);

    $all = $this->getJson('/api/v1/submissions?form=sabbath_school_q', be($officer));
    $all->assertOk();
    $ids = collect($all->json('data'))->pluck('id');
    expect($ids)->toContain($own->id)->toContain($other->id);
    $item = collect($all->json('data'))->firstWhere('id', $own->id);
    expect($item['pastors'][0])->toHaveKeys(['name', 'phone', 'email']);
    expect($item['display_status'])->toBeIn(['submitted', 'late']);

    // a departmental lists only the forms their unit owns, receives or is shown (D27)
    $deptList = $this->getJson('/api/v1/submissions', be($deptOther));
    expect(collect($deptList->json('data'))->pluck('id')->all())->not->toContain($own->id)->not->toContain($other->id);
    $ownedList = $this->getJson('/api/v1/submissions', be($deptOwned));
    expect(collect($ownedList->json('data'))->pluck('id')->all())->toContain($own->id, $other->id);

    // a departmental director returns only forms their unit receives (D64)
    $this->postJson("/api/v1/submissions/{$other->id}/return", ['note' => 'nope'], be($deptOther))->assertForbidden();
    $this->postJson("/api/v1/submissions/{$other->id}/return", ['note' => 'Please fix.'], be($deptOwned))->assertOk();
});

test('fill rights: only posted pastors (or delegates) write; save/submit is not view', function () {
    $makerere = $this->district('Makerere');
    $masaka = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $submission = app(CurrentConference::class)->within($makerere->conference_id, function () use ($pastor) {
        return SubmissionService::draft($pastor, Form::query()->where('key', 'sabbath_school_q')->firstOrFail(), wflowPeriod());
    });

    $otherPastor = $this->makeUser('district_pastor', $masaka);
    $zoneLeader = $this->makeUser('zone_leader', $makerere, 'zone_leader');
    makeZoneLeader($zoneLeader, $makerere);
    $officer = $this->makeUser('president');         // can view all, cannot fill
    $associate = $this->makeUser('associate_pastor', $makerere, 'associate_pastor');
    $delegate = $this->makeUser('delegated_user');
    makeDelegation($delegate, 'district', $makerere->id);

    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($otherPastor))->assertForbidden();
    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($zoneLeader))->assertForbidden();
    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($officer))->assertForbidden();
    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($associate))->assertOk();
    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($delegate))->assertOk();
});

test('fill rule: only an active pastorate posting (or a delegation) gives fill rights in the district', function () {
    $makerere = $this->district('Makerere');
    $within = fn (Closure $callback) => app(CurrentConference::class)->within($makerere->conference_id, $callback);
    $form = $within(fn () => Form::query()->where('key', 'sabbath_school_q')->firstOrFail());
    $pastor = $this->makeUser('district_pastor', $makerere);
    $submission = $within(fn () => SubmissionService::draft($pastor, $form, wflowPeriod()));

    // Holds the district_pastor role (and so reports.fill.district), but the only active posting
    // in the district is not a pastorate position.
    $nonPastorate = $this->makeUser('district_pastor', $makerere, 'zone_leader');
    $associate = $this->makeUser('associate_pastor', $makerere, 'associate_pastor');
    $delegate = $this->makeUser('delegated_user');
    makeDelegation($delegate, 'district', $makerere->id);

    // As a request would run it: tenant scope and permission team both on the conference.
    app(PermissionRegistrar::class)->setPermissionsTeamId($makerere->conference_id);
    $within(function () use ($nonPastorate, $pastor, $associate, $delegate, $form, $submission) {
        expect($nonPastorate->hasPermissionTo('reports.fill.district'))->toBeTrue()
            ->and(ReportScope::canFill($nonPastorate, $form))->toBeFalse()
            ->and(ReportScope::canFillSubmission($nonPastorate, $submission))->toBeFalse();
        foreach ([$pastor, $associate, $delegate] as $filler) {
            expect(ReportScope::canFill($filler, $form))->toBeTrue()
                ->and(ReportScope::canFillSubmission($filler, $submission))->toBeTrue();
        }
    });
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($nonPastorate))->assertForbidden();
    foreach ([$pastor, $associate, $delegate] as $filler) {
        $this->putJson("/api/v1/submissions/{$submission->id}", ['answers' => ssComplete()], be($filler))->assertOk();
    }
});

test('my/forms lists fillable periods sorted by attention', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $response = $this->getJson('/api/v1/my/forms', be($pastor));
    $response->assertOk();
    $data = collect($response->json('data'));
    expect($data->pluck('form.key')->unique()->all())->toContain('sabbath_school_q')
        ->and($data->first())->toHaveKeys(['form', 'period', 'submission_id', 'display_status', 'completeness_pct'])
        ->and($data->pluck('display_status')->unique()->all())->toBe(['not_started']);
});

test('my/forms defaults to current period only, include_past widens it', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));

    $data = collect($this->getJson('/api/v1/my/forms', be($pastor))->json('data'));
    $keys = $data->pluck('form.key');
    expect($keys->count())->toBe($keys->unique()->count())
        ->and($keys->count())->toBeGreaterThan(0);

    $past = collect($this->getJson('/api/v1/my/forms?include_past=1', be($pastor))->json('data'));
    expect($past->count())->toBeGreaterThanOrEqual($data->count());
});

test('display_status covers the lifecycle', function () {
    $district = $this->district('Makerere');
    expect(ReportScope::displayStatus(null))->toBe('not_started');

    $future = new Submission(['status' => 'draft']);
    $future->setRelation('period', new Period(['due_on' => now()->addDays(10)]));
    expect(ReportScope::displayStatus($future))->toBe('draft');

    $soon = new Submission(['status' => 'draft']);
    $soon->setRelation('period', new Period(['due_on' => now()->addDays(2)]));
    expect(ReportScope::displayStatus($soon))->toBe('due_soon');

    $late = new Submission(['status' => 'draft']);
    $late->setRelation('period', new Period(['due_on' => now()->subDay()]));
    expect(ReportScope::displayStatus($late))->toBe('overdue');

    $submitted = new Submission(['status' => 'submitted', 'is_late' => true]);
    expect(ReportScope::displayStatus($submitted))->toBe('late');
    $submitted->is_late = false;
    expect(ReportScope::displayStatus($submitted))->toBe('submitted');
    $submitted->status = 'returned';
    expect(ReportScope::displayStatus($submitted))->toBe('returned');
});

test('the overdue command notifies the right users exactly once', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $zoneLeader = $this->makeUser('zone_leader', $district, 'zone_leader');
    makeZoneLeader($zoneLeader, $district);
    $officer = $this->makeUser('president');
    $deptMember = $this->makeUser('departmental_director');
    makeDepartmental($deptMember, 'personal_ministry_amr_men');
    $outsider = $this->makeUser('district_pastor', $this->district('Masaka'));

    // A quarterly period whose due date has just passed (inside the 60-day window).
    $period = app(CurrentConference::class)->within($district->conference_id, fn () => Period::query()->create([
        'cycle' => 'quarterly', 'year' => 2024, 'number' => 3,
        'starts_on' => '2024-07-01', 'ends_on' => '2024-09-30', 'due_on' => now()->subDays(5)->toDateString(),
        'label' => 'Q3 2024',
    ]));

    $this->artisan('reports:notify-overdue')->assertSuccessful();
    $key = "overdue:sabbath_school_q:{$period->id}:district:{$district->id}";

    $toPastor = AppNotification::query()->where('user_id', $pastor->id)->where('type', 'report_overdue')
        ->where('data->key', $key);
    expect($toPastor->count())->toBe(1);
    // Pastor copy carries no colleague contact list; officer copy does.
    expect($toPastor->first()->data['pastors'] ?? null)->toBeNull();
    $toOfficer = AppNotification::query()->where('user_id', $officer->id)->where('type', 'report_overdue')
        ->where('data->key', $key);
    expect($toOfficer->count())->toBe(1);
    expect($toOfficer->first()->data['pastors'][0])->toHaveKeys(['name', 'phone', 'email']);
    expect(AppNotification::query()->where('user_id', $zoneLeader->id)->where('data->key', $key)->count())->toBe(1);
    expect(AppNotification::query()->where('user_id', $deptMember->id)->where('data->key', $key)->count())->toBe(1);
    expect(AppNotification::query()->where('user_id', $outsider->id)->where('data->key', $key)->count())->toBe(0);

    // Second run is a no-op.
    $before = AppNotification::count();
    $this->artisan('reports:notify-overdue')->assertSuccessful();
    expect(AppNotification::count())->toBe($before);
});

test('dashboard: pastor sees district view with KPIs and peers; officer sees conference view', function () {
    $district = $this->district('Makerere');
    [$alpha, $beta] = app(CurrentConference::class)->within($district->conference_id, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'company']),
    ]);
    $pastor = $this->makeUser('district_pastor', $district);
    $form = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    $period = wflowPeriod();
    $row = fn (int $beginning) => [
        '3a' => 40, '3b' => 38, '3c' => $beginning,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];
    $headers = be($pastor);
    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'stats' => ['church_'.$alpha->id => $row(100), 'church_'.$beta->id => $row(50)],
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers)->assertOk();
    // membership = 110 + 60 = 170; baptisms YTD (4a) = 8 + 8 = 16

    $mine = $this->getJson('/api/v1/dashboard', $headers);
    $mine->assertOk()->assertJsonPath('role_view', 'district');
    $kpis = collect($mine->json('kpis'))->keyBy('key');
    expect((float) $kpis['membership']['value'])->toBe(170.0)
        ->and((float) $kpis['baptisms_ytd']['value'])->toBe(16.0)
        ->and($mine->json('peers'))->toBeNull()
        ->and($mine->json('period_summaries'))->not->toBeEmpty();

    $officer = $this->makeUser('executive_secretary');
    $wide = $this->getJson('/api/v1/dashboard', be($officer));
    $wide->assertOk()->assertJsonPath('role_view', 'conference');
    expect(collect($wide->json('districts'))->pluck('id')->all())->toContain($district->id);
    $makerereRow = collect($wide->json('districts'))->firstWhere('id', $district->id);
    expect($makerereRow['submitted'])->toBeGreaterThan(0);
});

test('church register: pastors maintain their district, officers rename any, the IT admin retires', function () {
    $district = $this->district('Makerere');
    $other = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $district);
    $secretary = $this->makeUser('executive_secretary');
    $headers = be($pastor);

    $created = $this->postJson('/api/v1/churches', [
        'district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised',
    ], $headers);
    $created->assertStatus(201)->assertJsonPath('church.name', 'Alpha Church');
    $id = $created->json('church.id');

    // Duplicate name in the same district is rejected.
    $this->postJson('/api/v1/churches', [
        'district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'company',
    ], $headers)->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');

    // A pastor cannot touch another district's register.
    $this->postJson('/api/v1/churches', [
        'district_id' => $other->id, 'name' => 'Outsider Church', 'type' => 'branch',
    ], $headers)->assertForbidden();

    // Listing defaults to the pastor's district.
    $list = $this->getJson('/api/v1/churches', $headers);
    expect(collect($list->json('data'))->pluck('district_id')->unique()->all())->toBe([$district->id]);

    // The executive secretary corrects names and types in any district (structure.rename) ...
    $this->putJson("/api/v1/churches/{$id}", ['type' => 'company'], be($secretary))
        ->assertOk()->assertJsonPath('church.type', 'company');
    // ... but retiring a church is the IT admin's structure change (structure.manage).
    $this->putJson("/api/v1/churches/{$id}", ['active' => false], be($secretary))->assertForbidden();
    $this->putJson("/api/v1/churches/{$id}", ['active' => false], be($this->makeUser('it_admin')))
        ->assertOk()->assertJsonPath('church.active', false);
});

test('notifications endpoints serve only the caller’s inbox', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $other = $this->makeUser('district_pastor', $this->district('Masaka'));
    app(CurrentConference::class)->within($district->conference_id, function () use ($pastor, $other) {
        NotificationService::notify([$pastor, $other], $pastor->conference_id, 'account_approved');
    });

    $headers = be($pastor);
    $count = $this->getJson('/api/v1/notifications/unread-count', $headers)->assertOk()->json('unread');
    expect($count)->toBe(1);

    $list = $this->getJson('/api/v1/notifications', $headers)->assertOk();
    $noteId = $list->json('data.0.id');
    $this->postJson("/api/v1/notifications/{$noteId}/read", [], $headers)->assertOk();
    // Another user's notification id cannot be read-marked by this caller.
    $foreign = AppNotification::query()->where('user_id', $other->id)->firstOrFail();
    $this->postJson("/api/v1/notifications/{$foreign->id}/read", [], $headers)->assertNotFound();
    $this->postJson('/api/v1/notifications/read-all', [], $headers)->assertOk();
    $this->getJson('/api/v1/notifications/unread-count', $headers)->assertJsonPath('unread', 0);
});

test('changed_paths lets two authors edit different fields; same field is last write wins', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('associate_pastor', $district, 'associate_pastor');
    $submission = app(CurrentConference::class)->within($district->conference_id, function () use ($pastor) {
        return SubmissionService::draft($pastor, Form::query()->where('key', 'sabbath_school_q')->firstOrFail(), wflowPeriod());
    });
    $base = $submission->answers_version;

    // Pastor edits a.a1 from the base version; associate edits a.a2 from the same base — both land.
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a1' => 2]],
        'changed_paths' => ['a.a1'],
        'base_version' => $base,
    ], be($pastor))->assertOk()->assertJsonPath('submission.answers.a.a1', 2);

    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a2' => 1]],
        'changed_paths' => ['a.a2'],
        'base_version' => $base,
    ], be($associate))->assertOk()->assertJsonPath('submission.answers.a.a2', 1)
        ->assertJsonPath('submission.answers.a.a1', 2); // pastor's edit survives

    // Same field: the second writer wins.
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a1' => 9]],
        'changed_paths' => ['a.a1'],
    ], be($pastor))->assertOk()->assertJsonPath('submission.answers.a.a1', 9);
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['a' => ['a1' => 5]],
        'changed_paths' => ['a.a1'],
    ], be($associate))->assertOk()->assertJsonPath('submission.answers.a.a1', 5);

    // Each path wrote a draft_field_edits row with the editor.
    $edits = DraftFieldEdit::withoutGlobalScope('conference')
        ->where('submission_id', $submission->id)->orderBy('id')->get();
    expect($edits->pluck('field_path')->all())->toBe(['a.a1', 'a.a2', 'a.a1', 'a.a1'])
        ->and($edits->pluck('user_id')->unique()->sort()->values()->all())
        ->toBe(collect([$pastor->id, $associate->id])->sort()->values()->all());
});

test('a changed_path absent from the payload removes the node (repeating row delete)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $form = Form::withoutGlobalScope('conference')->where('key', 'digital_media_q')->firstOrFail();
    $submission = app(CurrentConference::class)->within($district->conference_id, function () use ($pastor, $form) {
        return SubmissionService::draft($pastor, $form, wflowPeriod());
    });
    // Section 'media' is digital_media_q's repeating_table; rows are a positional list.
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['media' => [
            ['organisation' => 'Main Church', 'yt_followers' => 2],
            ['organisation' => 'Branch Church', 'yt_followers' => 1],
        ]],
        'changed_paths' => ['media.0', 'media.1'],
    ], be($pastor))->assertOk();

    // Row index 1 absent from the payload removes that row; row 0 survives.
    $this->putJson("/api/v1/submissions/{$submission->id}", [
        'answers' => ['media' => [
            ['organisation' => 'Main Church', 'yt_followers' => 2],
        ]],
        'changed_paths' => ['media.0', 'media.1'],
    ], be($pastor))->assertOk();

    $answers = Submission::withoutGlobalScope('conference')->findOrFail($submission->id)->answers;
    expect($answers['media'][1] ?? null)->toBeNull()
        ->and($answers['media'][0]['organisation'] ?? null)->toBe('Main Church');
});

test('submit notifies the recipient units only, not other viewers or fellow reporters', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $fellow = $this->makeUser('associate_pastor', $district, 'associate_pastor');
    $deptMember = $this->makeUser('departmental_director');
    makeDepartmental($deptMember, 'personal_ministry_amr_men'); // owns sabbath_school_q
    $otherDept = $this->makeUser('departmental_director');
    makeDepartmental($otherDept, 'health_ministries');
    $officer = $this->makeUser('executive_secretary');
    $assistant = $this->makeUser('officer_assistant');

    submittedSabbath($district, $pastor);

    $has = fn (User $u) => AppNotification::query()
        ->where('user_id', $u->id)->where('type', 'report_submitted')->exists();
    // Only the form's recipient units are notified (D64); officers read it in their lists.
    expect($has($deptMember))->toBeTrue()
        ->and($has($officer))->toBeFalse()
        ->and($has($assistant))->toBeFalse()
        ->and($has($otherDept))->toBeFalse()
        ->and($has($fellow))->toBeFalse()
        ->and($has($pastor))->toBeFalse();
});

test('a form with no owning department notifies only report viewers', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $deptMember = $this->makeUser('departmental_director');
    makeDepartmental($deptMember, 'personal_ministry_amr_men');
    $officer = $this->makeUser('executive_secretary');
    [$church] = app(CurrentConference::class)->within($district->conference_id, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
    ]);
    $row = [
        '3a' => 40, '3b' => 38, '3c' => 100,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];

    // secretary_stats_q has no owner_department: the secretary's report goes to viewers only.
    app(CurrentConference::class)->within($district->conference_id, function () use ($pastor, $row, $church) {
        $form = Form::query()->where('key', 'secretary_stats_q')->firstOrFail();
        $submission = SubmissionService::draft($pastor, $form, wflowPeriod());
        SubmissionService::saveDraft($submission, [
            'stats' => ['church_'.$church->id => $row],
            'decl' => ['declaration' => true],
        ]);
        SubmissionService::submit($submission->refresh(), $pastor);
    });

    $has = fn (User $u) => AppNotification::query()
        ->where('user_id', $u->id)->where('type', 'report_submitted')->exists();
    expect($has($officer))->toBeTrue()
        ->and($has($deptMember))->toBeFalse();
});

test('grouped submissions nest department → zone → district for officers (group=department), zone → district for departmentals', function () {
    $makerere = $this->district('Makerere');
    $masaka = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $own = submittedSabbath($makerere, $pastor);
    $otherPastor = $this->makeUser('district_pastor', $masaka);
    $other = submittedSabbath($masaka, $otherPastor);
    $dept = $this->makeUser('departmental_director');
    makeDepartmental($dept, 'personal_ministry_amr_men');
    $officer = $this->makeUser('president');
    $deptId = Department::withoutGlobalScope('conference')
        ->where('key', 'personal_ministry_amr_men')->value('id');

    Auth::forgetGuards();

    $officerGroups = collect($this->getJson('/api/v1/submissions?grouped=1&group=department', be($officer))
        ->assertOk()->json('groups'));
    $deptNode = $officerGroups->firstWhere('key', 'dept:'.$deptId);
    expect($deptNode)->not->toBeNull();
    $zoneNode = collect($deptNode['children'])->firstWhere('key', 'zone:'.$masaka->zone_id);
    expect($zoneNode)->not->toBeNull();
    $distNode = collect($zoneNode['children'])->firstWhere('key', 'district:'.$masaka->id);
    expect(collect($distNode['submissions'])->pluck('id')->all())->toContain($other->id);
    // Payload carries the ids the tree was built from.
    expect($distNode['submissions'][0])->toHaveKeys(['district_id', 'zone_id', 'department']);

    $deptGroups = collect($this->getJson('/api/v1/submissions?grouped=1', be($dept))
        ->assertOk()->json('groups'));
    expect($deptGroups->every(fn ($g) => str_starts_with($g['key'], 'zone:')))->toBeTrue();
    $deptZone = $deptGroups->firstWhere('key', 'zone:'.$masaka->zone_id);
    $deptDist = collect($deptZone['children'])->firstWhere('key', 'district:'.$masaka->id);
    expect(collect($deptDist['submissions'])->pluck('id')->all())->toContain($other->id)
        ->and(collect($deptDist['submissions'])->pluck('id')->all())->not->toContain($own->id);
});

test('dashboard: officer sees status/tithe/membership by zone, trend, spark; zone & period filters work', function () {
    $d1 = $this->district('Makerere');
    $d2 = $this->district('Masaka');
    $conf = $d1->conference_id;
    [$c1] = app(CurrentConference::class)->within($conf, fn () => [
        Church::query()->create(['district_id' => $d1->id, 'name' => 'Alpha Church', 'type' => 'organised']),
    ]);
    [$c2] = app(CurrentConference::class)->within($conf, fn () => [
        Church::query()->create(['district_id' => $d2->id, 'name' => 'Gamma Church', 'type' => 'organised']),
    ]);
    $p1 = $this->makeUser('district_pastor', $d1);
    $p2 = $this->makeUser('district_pastor', $d2);
    $period = wflowPeriod();

    // Earlier quarters so the trend/spark series span six periods.
    app(CurrentConference::class)->within($conf, function () use ($period, $conf) {
        $y = $period->year;
        $n = $period->number;
        for ($i = 0; $i < 5; $i++) {
            $n--;
            if ($n === 0) {
                $n = 4;
                $y--;
            }
            $start = CarbonImmutable::create($y, ($n - 1) * 3 + 1, 1);
            $end = $start->addMonths(2)->endOfMonth();
            Period::withoutGlobalScope('conference')->firstOrCreate(
                ['conference_id' => $conf, 'cycle' => 'quarterly', 'year' => $y, 'number' => $n],
                ['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(),
                    'due_on' => $end->addDays(5)->toDateString(), 'label' => "Q{$n} {$y}"]);
        }
    });

    // d1 submits secretary_stats_q on time.
    $form = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    $row = fn (int $beginning) => [
        '3a' => 40, '3b' => 38, '3c' => $beginning,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];
    $h1 = be($p1);
    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $h1)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'stats' => ['church_'.$c1->id => $row(100)],
        'decl' => ['declaration' => true],
    ]], $h1)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $h1)->assertOk();

    // d2 submits church_tithe_q.
    $titheForm = Form::withoutGlobalScope('conference')->where('key', 'church_tithe_q')->firstOrFail();
    $h2 = be($p2);
    $id2 = $this->postJson("/api/v1/forms/{$titheForm->key}/periods/{$period->id}/draft", [], $h2)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id2}", ['answers' => [
        'tithe' => ['church_'.$c2->id => [
            'm1_received' => 1000000, 'm1_remitted' => 800000,
            'm2_received' => 1000000, 'm2_remitted' => 800000,
            'm3_received' => 1000000, 'm3_remitted' => 800000,
            'remarks' => 'e2e',
        ]],
        'decl' => ['declaration' => true],
    ]], $h2)->assertOk();
    $this->postJson("/api/v1/submissions/{$id2}/submit", [], $h2)->assertOk();

    $officer = $this->makeUser('executive_secretary');
    $res = $this->getJson('/api/v1/dashboard', be($officer))->assertOk();

    $status = $res->json('submission_status');
    $expectedDistricts = District::query()->whereNull('retired_on')->count();
    expect($status['expected'])->toBe($expectedDistricts)
        ->and($status['on_time'])->toBeGreaterThanOrEqual(1)
        ->and($status['missing'])->toBe($status['expected'] - $status['on_time'] - $status['late'])
        ->and(collect($status['by_zone'])->sum('expected'))->toBe($status['expected'])
        ->and($status['form_key'])->toBe('secretary_stats_q');

    $titheRow = collect($res->json('tithe_by_zone'))->firstWhere('zone_id', $d2->zone_id);
    expect($titheRow)->not->toBeNull()
        ->and((float) $titheRow['received'])->toBe(3000000.0)
        ->and((float) $titheRow['remitted'])->toBe(2400000.0);

    $shares = collect($res->json('membership_by_zone'))->pluck('share_pct');
    expect(abs($shares->sum() - 100))->toBeLessThan(1.0);
    $makerereZone = collect($res->json('membership_by_zone'))->firstWhere('zone_id', $d1->zone_id);
    expect((float) $makerereZone['membership'])->toBe(110.0); // 100 + 40 - 3c... stats.6 = 110

    $trend = $res->json('trend');
    expect($trend)->toHaveCount(6)
        ->and($trend[0])->toHaveKeys(['period_id', 'label', 'membership', 'baptisms']);
    expect(collect($trend)->sum('membership'))->toEqual(110.0);

    foreach ($res->json('kpis') as $kpi) {
        expect($kpi['spark'])->toHaveCount(6);
    }
    expect($res->json('context.periods'))->not->toBeEmpty()
        ->and($res->json('context.zones'))->not->toBeEmpty()
        ->and($res->json('context.period.id'))->toBe($period->id);

    // ?zone narrows the conference scope.
    $zoned = $this->getJson('/api/v1/dashboard?zone='.$d1->zone_id, be($officer))->assertOk();
    $zoneExpected = District::query()->where('zone_id', $d1->zone_id)->whereNull('retired_on')->count();
    expect($zoned->json('submission_status.expected'))->toBe($zoneExpected)
        ->and($zoned->json('context.zone.id'))->toBe($d1->zone_id)
        ->and(collect($zoned->json('membership_by_zone'))->pluck('zone_id')->all())->toBe([$d1->zone_id]);

    // Pastor: their own multi-form submission_status (scoped to the district); no sibling-district data.
    $mine = $this->getJson('/api/v1/dashboard', be($p1))->assertOk();
    expect($mine->json('submission_status.expected'))->toBeGreaterThan(0)
        ->and($mine->json('submission_status.by_zone'))->toBe([])
        ->and($mine->json('peers'))->toBeNull();

    // ?period with a monthly period → 422.
    $monthly = wflowPeriod('monthly');
    $this->getJson('/api/v1/dashboard?period='.$monthly->id, be($officer))->assertStatus(422);
    // ?period with the quarterly period → fine.
    $this->getJson('/api/v1/dashboard?period='.$period->id, be($officer))->assertOk();
});

test('grouped: group=zone is the default for officers; group=department only for view.all', function () {
    $masaka = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $masaka);
    submittedSabbath($masaka, $pastor);
    $officer = $this->makeUser('president');
    $dept = $this->makeUser('departmental_director');
    makeDepartmental($dept, 'personal_ministry_amr_men');

    $default = collect($this->getJson('/api/v1/submissions?grouped=1', be($officer))->assertOk()->json('groups'));
    $zoneFirst = collect($this->getJson('/api/v1/submissions?grouped=1&group=zone', be($officer))->assertOk()->json('groups'));
    $deptFirst = collect($this->getJson('/api/v1/submissions?grouped=1&group=department', be($officer))->assertOk()->json('groups'));
    expect($default->every(fn ($g) => str_starts_with($g['key'], 'zone:')))->toBeTrue()
        ->and($zoneFirst->pluck('key')->all())->toBe($default->pluck('key')->all())
        ->and($deptFirst->every(fn ($g) => str_starts_with($g['key'], 'dept:')))->toBeTrue();
    $zone = $default->firstWhere('key', 'zone:'.$masaka->zone_id);
    expect($zone['code'])->not->toBeNull()
        ->and(collect($zone['children'])->pluck('key'))->toContain('district:'.$masaka->id);

    // Departmentals stay zone-first even when they ask for departments.
    $deptGroups = collect($this->getJson('/api/v1/submissions?grouped=1&group=department', be($dept))->assertOk()->json('groups'));
    expect($deptGroups->isNotEmpty())->toBeTrue()
        ->and($deptGroups->every(fn ($g) => str_starts_with($g['key'], 'zone:')))->toBeTrue();
});

test('grouped roster: form + period lists every active district, missing ones included, with zone counts', function () {
    $makerere = $this->district('Makerere');
    $masaka = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $submitted = submittedSabbath($makerere, $pastor);
    $this->makeUser('district_pastor', $masaka, 'district_pastor', ['name' => 'Pastor Masaka', 'phone' => '+256700111222']);
    $officer = $this->makeUser('president');
    $period = wflowPeriod();
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $url = "/api/v1/submissions?grouped=1&form=sabbath_school_q&period={$period->id}";

    $res = $this->getJson($url, be($officer))->assertOk();
    $groups = collect($res->json('groups'));
    expect($groups->every(fn ($g) => str_starts_with($g['key'], 'zone:')))->toBeTrue();

    $districtNodes = $groups->flatMap(fn ($z) => $z['children']);
    $activeCount = District::withoutGlobalScope('conference')->where('conference_id', $makerere->conference_id)->whereNull('retired_on')->count();
    expect($districtNodes)->toHaveCount($activeCount)
        ->and($groups->sum('expected'))->toBe($activeCount)
        ->and($res->json('roster.expected'))->toBe($activeCount);

    $zone = $groups->firstWhere('key', 'zone:'.$makerere->zone_id);
    $expectedInZone = District::withoutGlobalScope('conference')->where('zone_id', $makerere->zone_id)->whereNull('retired_on')->count();
    expect($zone['expected'])->toBe($expectedInZone)
        ->and($zone['submitted'])->toBe($zone['on_time'] + $zone['late'])
        ->and($zone['submitted'])->toBeGreaterThanOrEqual(1)
        ->and($zone['missing'])->toBe($zone['expected'] - $zone['submitted']);

    $own = $districtNodes->firstWhere('key', 'district:'.$makerere->id);
    expect($own['missing'])->toBeFalse()
        ->and($own['status'])->toBe($submitted->is_late ? 'late' : 'on_time')
        ->and($own['submission_id'])->toBe($submitted->id)
        ->and($own['reference'])->toBe($submitted->reference_no)
        ->and($own['submitted_at'])->not->toBeNull()
        ->and($own['submissions'][0]['id'])->toBe($submitted->id);

    $missing = $districtNodes->firstWhere('key', 'district:'.$masaka->id);
    expect($missing['missing'])->toBeTrue()
        ->and($missing['status'])->toBe('missing')
        ->and($missing['submissions'])->toBe([])
        ->and($missing['due_on'])->toBe($form->dueOn($period)->toDateString())
        ->and(collect($missing['pastors'])->firstWhere('name', 'Pastor Masaka')['phone'])->toBe('+256700111222');

    // Department grouping wraps the roster under the form's department.
    $byDept = collect($this->getJson($url.'&group=department', be($officer))->assertOk()->json('groups'));
    expect($byDept)->toHaveCount(1)
        ->and($byDept[0]['key'])->toBe('dept:'.$form->department_id)
        ->and(collect($byDept[0]['children'])->sum('expected'))->toBe($activeCount);

    // A zone leader's roster is their zone only.
    $leader = $this->makeUser('zone_leader');
    makeZoneLeader($leader, $makerere);
    $leaderGroups = collect($this->getJson($url, be($leader))->assertOk()->json('groups'));
    expect($leaderGroups->pluck('key')->all())->toBe(['zone:'.$makerere->zone_id]);

    // Zone-level forms and form-without-period stay submissions-only.
    $plain = $this->getJson('/api/v1/submissions?grouped=1&form=sabbath_school_q', be($officer))->assertOk();
    expect($plain->json('roster'))->toBeNull()
        ->and(collect($plain->json('groups'))->flatMap(fn ($z) => $z['children'])->pluck('key'))->not->toContain('district:'.$masaka->id);
});

test('grouped roster: virtual status filters trim districts; outside roster mode they are 422', function () {
    $makerere = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $submitted = submittedSabbath($makerere, $pastor);
    $officer = $this->makeUser('president');
    $period = wflowPeriod();
    $url = "/api/v1/submissions?grouped=1&form=sabbath_school_q&period={$period->id}";

    $missing = collect($this->getJson($url.'&status=missing', be($officer))->assertOk()->json('groups'))
        ->flatMap(fn ($z) => $z['children']);
    expect($missing->isNotEmpty())->toBeTrue()
        ->and($missing->every(fn ($d) => $d['missing'] === true && $d['status'] === 'missing'))->toBeTrue()
        ->and($missing->pluck('key'))->not->toContain('district:'.$makerere->id);

    $status = $submitted->is_late ? 'late' : 'on_time';
    $matching = collect($this->getJson($url.'&status='.$status, be($officer))->assertOk()->json('groups'))
        ->flatMap(fn ($z) => $z['children']);
    expect($matching->pluck('key')->all())->toBe(['district:'.$makerere->id]);

    // Counts still describe the whole zone after filtering.
    $zone = collect($this->getJson($url.'&status=missing', be($officer))->json('groups'))->firstWhere('key', 'zone:'.$makerere->zone_id);
    if ($zone) {
        expect($zone['submitted'])->toBeGreaterThanOrEqual(1);
    }

    $this->getJson('/api/v1/submissions?grouped=1&status=missing', be($officer))->assertStatus(422);
    $this->getJson('/api/v1/submissions?status=late&form=sabbath_school_q&period='.$period->id, be($officer))->assertStatus(422);
    $this->getJson('/api/v1/submissions?grouped=1&status=submitted', be($officer))->assertOk();
});

test('church figures: per-church stats + tithe from metrics, zeros for silent churches, totals, scope', function () {
    $district = $this->district('Makerere');
    $other = $this->district('Masaka');
    $conf = $district->conference_id;
    [$alpha, $beta] = app(CurrentConference::class)->within($conf, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'company']),
    ]);
    $pastor = $this->makeUser('district_pastor', $district);
    $period = wflowPeriod();
    $row = fn (int $beginning, int $baptisms, int $sabbath) => [
        '3a' => 40, '3b' => 38, '3c' => $beginning,
        '4a' => $baptisms, '4b' => 0, '4c' => 0, '4d' => 0,
        '5a' => 0, '5b' => 0, '5c' => 0, '5d' => 0, '5e' => 0,
        '16a' => 41, '16b' => $sabbath,
    ];
    $headers = be($pastor);
    $statsId = $this->postJson("/api/v1/forms/secretary_stats_q/periods/{$period->id}/draft", [], $headers)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$statsId}", ['answers' => [
        'stats' => ['church_'.$alpha->id => $row(100, 5, 80), 'church_'.$beta->id => $row(50, 2, 30)],
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$statsId}/submit", [], $headers)->assertOk();

    $titheId = $this->postJson("/api/v1/forms/church_tithe_q/periods/{$period->id}/draft", [], $headers)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$titheId}", ['answers' => [
        'tithe' => ['church_'.$alpha->id => [
            'm1_received' => 1000000, 'm1_remitted' => 900000,
            'm2_received' => 1000000, 'm2_remitted' => 900000,
            'm3_received' => 1000000, 'm3_remitted' => 900000,
            'remarks' => 'ok',
        ], 'church_'.$beta->id => [
            'm1_received' => 0, 'm1_remitted' => 0, 'm2_received' => 0, 'm2_remitted' => 0,
            'm3_received' => 0, 'm3_remitted' => 0, 'remarks' => 'none',
        ]],
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$titheId}/submit", [], $headers)->assertOk();

    // Registered after both reports: listed with zeros.
    $gamma = app(CurrentConference::class)->within($conf, fn () => Church::query()->create(
        ['district_id' => $district->id, 'name' => 'Gamma Church', 'type' => 'branch']));

    $officer = $this->makeUser('executive_secretary');
    $url = "/api/v1/reports/church-figures?district_id={$district->id}&period_id={$period->id}";
    $res = $this->getJson($url, be($officer))->assertOk();
    $rows = collect($res->json('data'))->keyBy('church_id');

    $stats6 = fn (int $id) => (int) Metric::withoutGlobalScope('conference')
        ->where('submission_id', $statsId)->where('field_key', 'stats.6')->where('church_id', $id)->value('value_num');
    expect($rows[$alpha->id])->toMatchArray([
        'name' => 'Alpha Church', 'type' => 'organised', 'members' => $stats6($alpha->id),
        'baptisms' => 5, 'seventh_sabbath' => 80, 'tithe_received' => 3000000, 'tithe_remitted' => 2700000,
    ]);
    expect($rows[$beta->id])->toMatchArray([
        'type' => 'company', 'members' => $stats6($beta->id), 'baptisms' => 2, 'seventh_sabbath' => 30,
        'tithe_received' => 0, 'tithe_remitted' => 0,
    ]);
    expect($rows[$gamma->id])->toMatchArray([
        'type' => 'branch', 'members' => 0, 'baptisms' => 0, 'seventh_sabbath' => 0, 'tithe_received' => 0, 'tithe_remitted' => 0,
    ]);
    expect($res->json('totals'))->toMatchArray([
        'members' => $stats6($alpha->id) + $stats6($beta->id), 'baptisms' => 7, 'seventh_sabbath' => 110,
        'tithe_received' => 3000000, 'tithe_remitted' => 2700000,
    ]);

    // The district's own pastor may look; a pastor elsewhere may not.
    $this->getJson($url, be($pastor))->assertOk();
    $outsider = $this->makeUser('district_pastor', $other);
    $this->getJson($url, be($outsider))->assertForbidden();
    // A missing district (no stats report) still opens for officers, not for outsiders.
    $missingUrl = "/api/v1/reports/church-figures?district_id={$other->id}&period_id={$period->id}";
    $this->getJson($missingUrl, be($officer))->assertOk();
    $this->getJson($missingUrl, be($pastor))->assertForbidden();
});

test('dashboard: department view is wide, scoped to owned forms; zone filter applies', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $period = wflowPeriod();

    // Makerere submits the dept-4-owned sabbath_school_q AND the unowned secretary_stats_q.
    submittedSabbath($district, $pastor, $period);
    $statsForm = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    $h = be($pastor);
    $church = app(CurrentConference::class)->within($district->conference_id, fn () => Church::query()->create([
        'district_id' => $district->id, 'name' => 'Scope Church', 'type' => 'organised',
    ]));
    $id = $this->postJson("/api/v1/forms/{$statsForm->key}/periods/{$period->id}/draft", [], $h)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'stats' => ['church_'.$church->id => [
            '3a' => 1, '3b' => 1, '3c' => 2,
            '4a' => 0, '4b' => 0, '4c' => 0, '4d' => 0,
            '5a' => 0, '5b' => 0, '5c' => 0, '5d' => 0, '5e' => 0,
            '16a' => 1, '16b' => 1,
        ]],
        'decl' => ['declaration' => true],
    ]], $h)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $h)->assertOk();

    $dept = $this->makeUser('departmental_director');
    makeDepartmental($dept, 'personal_ministry_amr_men'); // owns sabbath_school_q + personal_ministries_q

    $res = $this->getJson('/api/v1/dashboard', be($dept))->assertOk();
    expect($res->json('role_view'))->toBe('department')
        ->and($res->json('context.zones'))->not->toBeEmpty()
        ->and($res->json('tithe_by_zone'))->not->toBeNull()
        ->and($res->json('membership_by_zone'))->not->toBeNull();

    $status = $res->json('submission_status');
    $districts = District::withoutGlobalScope('conference')->whereNull('retired_on')->count();
    $quarters = min(6, Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where(fn ($q) => $q->where('year', '<', $period->year)
            ->orWhere(fn ($qq) => $qq->where('year', $period->year)->where('number', '<=', $period->number)))
        ->count());
    // Two owned quarterly district forms → expected = 2 × active districts; stats_q never counts.
    expect($status['expected'])->toBe(2 * $districts)
        ->and($status['on_time'] + $status['late'])->toBe(1)
        ->and(collect($status['by_zone'])->sum('expected'))->toBe($status['expected'])
        ->and($status['spark'])->toHaveCount($quarters);
    $byForm = collect($status['by_form'])->keyBy('form_key');
    expect($byForm->keys()->all())->toEqualCanonicalizing(['sabbath_school_q', 'personal_ministries_q'])
        ->and($byForm['sabbath_school_q']['on_time'] + $byForm['sabbath_school_q']['late'])->toBe(1)
        ->and($byForm['personal_ministries_q']['missing'])->toBe($districts);

    // ?zone narrows the department scope just like the conference view.
    $zoneDistricts = District::withoutGlobalScope('conference')->where('zone_id', $district->zone_id)->whereNull('retired_on')->count();
    $zoned = $this->getJson('/api/v1/dashboard?zone='.$district->zone_id, be($dept))->assertOk();
    expect($zoned->json('submission_status.expected'))->toBe(2 * $zoneDistricts)
        ->and($zoned->json('context.zone.id'))->toBe($district->zone_id);
});

test('dashboard: department zone-level and monthly forms count subjects and periods right', function () {
    $period = wflowPeriod();
    $districts = District::withoutGlobalScope('conference')->whereNull('retired_on')->count();
    $zones = Zone::withoutGlobalScope('conference')->count();

    // women_children owns womens_ministries_q (zone-level, quarterly).
    $deptZone = $this->makeUser('departmental_director');
    makeDepartmental($deptZone, 'women_children');
    $res = $this->getJson('/api/v1/dashboard', be($deptZone))->assertOk();
    $status = $res->json('submission_status');
    expect($status['expected'])->toBe($zones)
        ->and(collect($status['by_form'])->pluck('form_key')->all())->toBe(['womens_ministries_q'])
        ->and(collect($status['by_zone'])->sum('expected'))->toBe($zones);

    // youth_chaplaincy_music owns youth_q (quarterly) + youth_m (monthly → up to 3 periods).
    $deptMonthly = $this->makeUser('departmental_director');
    makeDepartmental($deptMonthly, 'youth_chaplaincy_music');
    $res = $this->getJson('/api/v1/dashboard', be($deptMonthly))->assertOk();
    $byForm = collect($res->json('submission_status.by_form'))->keyBy('form_key');
    $monthlyPeriods = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->whereBetween('ends_on', [$period->starts_on->toDateString(), $period->ends_on->toDateString()])
        ->count();
    expect($byForm['youth_m']['expected'])->toBe($monthlyPeriods * $districts)
        ->and($byForm['youth_q']['expected'])->toBe($districts)
        ->and($res->json('submission_status.expected'))->toBe(($monthlyPeriods + 1) * $districts);
});

test('dashboard: pastor gets multi-form status plus per-church tithe and membership', function () {
    $district = $this->district('Makerere');
    $other = $this->district('Masaka');
    $pastor = $this->makeUser('district_pastor', $district);
    $period = wflowPeriod();

    $church = app(CurrentConference::class)->within($district->conference_id, fn () => Church::query()->create([
        'district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised',
    ]));

    // Pastor submits secretary_stats_q (one church row) and church_tithe_q for the quarter.
    $statsForm = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    $row = [
        '3a' => 40, '3b' => 38, '3c' => 100,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];
    $h = be($pastor);
    $id = $this->postJson("/api/v1/forms/{$statsForm->key}/periods/{$period->id}/draft", [], $h)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'stats' => ['church_'.$church->id => $row],
        'decl' => ['declaration' => true],
    ]], $h)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $h)->assertOk();

    $titheForm = Form::withoutGlobalScope('conference')->where('key', 'church_tithe_q')->firstOrFail();
    $id2 = $this->postJson("/api/v1/forms/{$titheForm->key}/periods/{$period->id}/draft", [], $h)->json('submission.id');
    $this->putJson("/api/v1/submissions/{$id2}", ['answers' => [
        'tithe' => ['church_'.$church->id => [
            'm1_received' => 1000000, 'm1_remitted' => 900000,
            'm2_received' => 1000000, 'm2_remitted' => 900000,
            'm3_received' => 1000000, 'm3_remitted' => 900000,
            'remarks' => 'e2e',
        ]],
        'decl' => ['declaration' => true],
    ]], $h)->assertOk();
    $this->postJson("/api/v1/submissions/{$id2}/submit", [], $h)->assertOk();

    // A left-over draft elsewhere must not count.
    $otherPastor = $this->makeUser('district_pastor', $other);
    SubmissionService::draft($otherPastor, $statsForm, $period);

    $res = $this->getJson('/api/v1/dashboard', be($pastor))->assertOk();
    expect($res->json('role_view'))->toBe('district');

    $status = $res->json('submission_status');
    expect($status)->not->toBeNull()
        ->and($status['by_zone'])->toBe([])
        ->and($status['on_time'] + $status['late'])->toBe(2) // stats + tithe, own district only
        ->and($status['expected'])->toBeGreaterThan($status['on_time'] + $status['late'])
        ->and($status['spark'])->toHaveCount(min(6, Period::withoutGlobalScope('conference')
        ->where('cycle', 'quarterly')
        ->where(fn ($q) => $q->where('year', '<', $period->year)
            ->orWhere(fn ($qq) => $qq->where('year', $period->year)->where('number', '<=', $period->number)))
        ->count()));
    $byForm = collect($status['by_form'])->keyBy('form_key');
    expect($byForm['secretary_stats_q']['on_time'] + $byForm['secretary_stats_q']['late'])->toBe(1)
        ->and($byForm['church_tithe_q']['on_time'] + $byForm['church_tithe_q']['late'])->toBe(1);

    $tithe = collect($res->json('tithe_by_church'))->firstWhere('church_id', $church->id);
    expect($tithe)->not->toBeNull()
        ->and((float) $tithe['received'])->toBe(3000000.0)
        ->and((float) $tithe['remitted'])->toBe(2700000.0);

    $members = collect($res->json('membership_by_church'))->firstWhere('church_id', $church->id);
    expect($members)->not->toBeNull()
        ->and((float) $members['membership'])->toBe(110.0);

    // The other district's churches/figures never leak in.
    expect(collect($res->json('membership_by_church'))->pluck('church_id')->all())
        ->toBe(Church::query()->where('district_id', $district->id)->whereNull('retired_on')->pluck('id')->all());
});

test('dashboard: a dual zone-leader/pastor defaults to district and switches by scope', function () {
    $district = $this->district('Makerere');
    $user = $this->makeUser('district_pastor', $district);
    // grant the zone_leader role + leadership as the org fix does
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($user->conference_id);
    $user->assignRole('zone_leader');
    $registrar->setPermissionsTeamId(null);
    makeZoneLeader($user, $district);

    $plain = $this->getJson('/api/v1/dashboard', be($user));
    $plain->assertOk()->assertJsonPath('role_view', 'district');

    $zoned = $this->getJson('/api/v1/dashboard?scope=zone', be($user));
    $zoned->assertOk()->assertJsonPath('role_view', 'zone');
    expect($zoned->json('districts'))->not->toBeNull();

    $back = $this->getJson('/api/v1/dashboard?scope=district', be($user));
    $back->assertOk()->assertJsonPath('role_view', 'district');

    $this->getJson('/api/v1/dashboard?scope=bogus', be($user))->assertStatus(422);
});

test('dashboard: a zone-only leader keeps the zone view whatever the scope param', function () {
    $district = $this->district('Makerere');
    $user = $this->makeUser('zone_leader');
    makeZoneLeader($user, $district);

    $this->getJson('/api/v1/dashboard', be($user))->assertOk()->assertJsonPath('role_view', 'zone');
    $this->getJson('/api/v1/dashboard?scope=district', be($user))->assertOk()->assertJsonPath('role_view', 'zone');
});
