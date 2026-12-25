<?php

use App\Console\Commands\NotifyReminders;
use App\Forms\LabelTokens;
use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Conference;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Posting;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\SubmissionChange;
use App\Models\User;
use App\Services\BackupService;
use App\Services\Export\PaperData;
use App\Services\PeriodService;
use App\Services\Postings\PostingRules;
use App\Services\ReportingRules;
use App\Services\ReportScope;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * Fixes from the phase 1 review: the IT admin never reaches report content or giving through a
 * delegation, an assistant seat or a posting (D2, D19, D62, D67); tenant scoping of the staff list;
 * history, attachments and previews follow section routing and the giving audit; treasurer refusals
 * stay with the pastorate (D37); drafts stay private; Seen-by on the assembled export (D27); tokens
 * in exports (D30, D72); the President's report counts (D72, DESIGN 2.1); draft.merged text (D66);
 * weekly and annual periods (D59); posting dates (D31); settings as policies (D33, D34).
 */

function rfh(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function rfWithin(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function rfTeam(): void
{
    app(PermissionRegistrar::class)->setPermissionsTeamId(test()->cuc()->id);
}

/** A sent sabbath_school_q (recipient: personal_ministry_amr_men) for the pastor's district. */
function rfSentSabbath(User $pastor): Submission
{
    return rfWithin(function () use ($pastor) {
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

/** Re-point a submission at a copy of its definition with a test-only giving section `gv`. */
function rfWithGivingSection(Submission $submission): Submission
{
    return rfWithin(function () use ($submission) {
        $definition = $submission->formVersion->definition;
        $definition['sections'][] = [
            'key' => 'gv', 'title' => ['en' => 'Members giving'], 'layout' => 'fields', 'personal_data' => 'giving',
            'fields' => [['key' => 'gv1', 'type' => 'integer', 'label' => ['en' => 'Amount']]],
        ];
        $version = FormVersion::query()->create([
            'form_id' => $submission->form_id,
            'version' => (int) FormVersion::query()->where('form_id', $submission->form_id)->max('version') + 1,
            'definition' => $definition, 'checksum' => hash('sha256', json_encode($definition)),
            'cycle' => $submission->formVersion->cycle, 'subject_level' => $submission->formVersion->subject_level,
        ]);
        $submission->forceFill(['form_version_id' => $version->id])->save();

        return $submission->fresh();
    });
}

function rfGivingAudits(Submission $submission, string $context): int
{
    return AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')
        ->where('subject_id', (string) $submission->id)->where('meta->context', $context)->count();
}

/** A submitted report of $formKey in $period for the district, created directly. */
function rfSubmitted(string $formKey, Period $period, int $districtId, User $by): Submission
{
    return rfWithin(function () use ($formKey, $period, $districtId, $by) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $districtId, 'status' => 'submitted', 'answers' => [],
            'reference_no' => 'RF-'.$formKey.'-'.$period->id, 'submitted_by' => $by->id, 'submitted_at' => now(),
        ]);
    });
}

// ---------------------------------------------------------------- SEC-1, F7: delegations (D62, D67)

test('the IT admin cannot delegate to themselves or another admin; grants are district-only, dated and name the officer', function () {
    $admin = $this->makeUser('it_admin');
    $otherAdmin = $this->makeUser('it_admin');
    $president = $this->makeUser('president');
    $delegate = $this->makeUser('district_pastor', $this->district('Masaka'));
    $district = $this->district('Makerere');
    $body = ['scope_type' => 'district', 'scope_id' => $district->id, 'expires_on' => now()->addDays(10)->toDateString(), 'requested_by' => $president->id];

    $this->postJson('/api/v1/admin/delegations', ['user_id' => $admin->id] + $body, rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'delegation_to_self');
    $this->postJson('/api/v1/admin/delegations', ['user_id' => $otherAdmin->id] + $body, rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');
    $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id, 'scope_type' => 'conference'] + $body, rfh($admin))->assertStatus(422);
    $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id] + array_diff_key($body, ['expires_on' => 1]), rfh($admin))->assertStatus(422);
    $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id] + array_diff_key($body, ['requested_by' => 1]), rfh($admin))->assertStatus(422);
    $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id, 'requested_by' => $delegate->id] + $body, rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'requested_by_not_officer');

    $id = $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id] + $body, rfh($admin))->assertCreated()
        ->assertJsonPath('delegation.requested_by', $president->id)->json('delegation.id');
    expect(DB::table('delegations')->where('id', $id)->value('requested_by'))->toBe($president->id)
        ->and(AuditLog::withoutGlobalScope('conference')->where('action', 'delegation.create')->where('meta->requested_by', $president->id)->exists())->toBeTrue();
    $row = collect($this->getJson('/api/v1/admin/delegations', rfh($admin))->assertOk()->json('data'))->firstWhere('id', $id);
    expect($row['requested_by']['id'])->toBe($president->id);
});

test('the officer named in requested_by must hold an approved account', function (string $status) {
    $admin = $this->makeUser('it_admin');
    $treasurer = $this->makeUser('executive_treasurer', attributes: ['status' => $status]);
    $delegate = $this->makeUser('district_pastor', $this->district('Masaka'));
    $body = ['user_id' => $delegate->id, 'scope_type' => 'district', 'scope_id' => $this->district('Makerere')->id,
        'expires_on' => now()->addDays(10)->toDateString(), 'requested_by' => $treasurer->id];

    $this->postJson('/api/v1/admin/delegations', $body, rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'requested_by_not_active')
        ->assertJsonPath('error.details.field', 'requested_by');
    expect(DB::table('delegations')->where('user_id', $delegate->id)->exists())->toBeFalse();
})->with(['pending', 'rejected', 'deactivated']);

test('a grant for all forms tells the officer so in the notification', function () {
    $admin = $this->makeUser('it_admin');
    $president = $this->makeUser('president');
    $delegate = $this->makeUser('district_pastor', $this->district('Masaka'));

    $this->postJson('/api/v1/admin/delegations', ['user_id' => $delegate->id, 'scope_type' => 'district', 'scope_id' => $this->district('Makerere')->id,
        'expires_on' => now()->addDays(10)->toDateString(), 'requested_by' => $president->id], rfh($admin))->assertCreated();

    $note = AppNotification::query()->where('user_id', $president->id)->where('type', 'delegation_granted')->sole();
    expect($note->body)->toContain('may fill '.__('cuc.delegation.all_forms').' for Makerere');
});

test('a delegation never opens report content to an IT admin, whenever it was granted', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = rfSentSabbath($pastor);
    $admin = $this->makeUser('it_admin');
    rfWithin(fn () => Delegation::query()->create([
        'user_id' => $admin->id, 'scope_type' => 'conference', 'granted_by' => $admin->id, 'expires_on' => now()->addDays(5)->toDateString(),
    ]));

    expect($this->getJson('/api/v1/submissions', rfh($admin))->assertOk()->json('meta.total'))->toBe(0);
    $this->getJson("/api/v1/submissions/{$submission->id}", rfh($admin))->assertForbidden();
    rfTeam();
    expect(rfWithin(fn () => ReportScope::canFillSubmission($admin, $submission)))->toBeFalse()
        ->and(rfWithin(fn () => ReportScope::fillableForms($admin)))->toHaveCount(0);
});

// ---------------------------------------------------------------- SEC-2: assistants

test('the IT admin cannot make themselves or another admin an officer assistant', function () {
    $admin = $this->makeUser('it_admin');
    $otherAdmin = $this->makeUser('it_admin');
    $president = $this->makeUser('president');

    $this->postJson('/api/v1/admin/assistants', ['user_id' => $admin->id, 'officer_user_id' => $president->id], rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'assistant_self');
    $this->postJson('/api/v1/admin/assistants', ['user_id' => $otherAdmin->id, 'officer_user_id' => $president->id], rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');
    $this->postJson('/api/v1/admin/assistants', ['user_id' => $president->id, 'officer_user_id' => $president->id], rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'assistant_self');
    rfTeam();
    expect($otherAdmin->fresh()->hasRole(Access::OFFICER_ASSISTANT))->toBeFalse();
});

// ---------------------------------------------------------------- SEC-3, F1: postings and the IT admin (D19)

test('no posting route gives an IT admin a reporting role', function () {
    $admin = $this->makeUser('it_admin');
    $otherAdmin = $this->makeUser('it_admin');
    $district = $this->district('Makerere');
    $church = rfWithin(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'RF Church', 'type' => 'organised']));
    $office = Department::withoutGlobalScope('conference')->where('key', 'president')->value('id');
    $pastor = $this->makeUser('district_pastor', $this->district('Masaka'));
    $pastorPosting = Posting::withoutGlobalScope('conference')->where('user_id', $pastor->id)->firstOrFail();

    $this->postJson('/api/v1/admin/postings', [
        'user_id' => $admin->id, 'post_type' => 'church', 'position' => 'church_treasurer', 'church_id' => $church->id, 'acknowledge_warnings' => true,
    ], rfh($admin))->assertStatus(422)->assertJsonPath('error.code', 'posting_self');
    foreach ([
        ['post_type' => 'church', 'position' => 'church_treasurer', 'church_id' => $church->id],
        ['post_type' => 'district', 'position' => 'district_pastor', 'district_id' => $district->id],
        ['post_type' => 'zone', 'position' => 'zone_leader', 'zone_id' => $district->zone_id],
        ['post_type' => 'unit', 'position' => 'holder', 'department_id' => $office],
    ] as $post) {
        $this->postJson('/api/v1/admin/postings', ['user_id' => $otherAdmin->id, 'acknowledge_warnings' => true] + $post, rfh($admin))
            ->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');
    }
    $this->postJson('/api/v1/admin/postings/transfer', [
        'posting_id' => $pastorPosting->id, 'ends_on' => now()->toDateString(), 'to_user_id' => $otherAdmin->id,
        'starts_on' => now()->addDay()->toDateString(), 'acknowledge_warnings' => true,
    ], rfh($admin))->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');
    expect(Posting::withoutGlobalScope('conference')->find($pastorPosting->id)->ends_on)->toBeNull();
    $this->postJson("/api/v1/admin/users/{$otherAdmin->id}/posting", ['district_id' => $district->id, 'position' => 'district_pastor'], rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');
    $this->postJson('/api/v1/admin/zone-leaders', ['zone_id' => $district->zone_id, 'user_id' => $otherAdmin->id, 'acknowledge_warnings' => true], rfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'it_admin_role_conflict');

    rfTeam();
    expect(Posting::withoutGlobalScope('conference')->whereIn('user_id', [$admin->id, $otherAdmin->id])->exists())->toBeFalse()
        ->and($otherAdmin->fresh()->hasAnyRole(Access::NOT_WITH_IT_ADMIN))->toBeFalse();
});

test('an office takes only a holder and a department only a director or members', function () {
    $admin = $this->makeUser('it_admin');
    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $office = Department::withoutGlobalScope('conference')->where('key', 'president')->value('id');
    $department = Department::withoutGlobalScope('conference')->where('key', 'youth_chaplaincy_music')->value('id');
    $post = fn (int $unit, string $position) => $this->postJson('/api/v1/admin/postings', [
        'user_id' => $user->id, 'post_type' => 'unit', 'position' => $position, 'department_id' => $unit, 'acknowledge_warnings' => true,
    ], rfh($admin));

    $post($office, 'member')->assertStatus(422)->assertJsonPath('error.code', 'invalid_position');
    $post($office, 'director')->assertStatus(422)->assertJsonPath('error.code', 'invalid_position');
    $post($department, 'holder')->assertStatus(422)->assertJsonPath('error.code', 'invalid_position');
    $post($department, 'member')->assertCreated();
    rfTeam();
    expect($user->fresh()->hasRole(Access::PRESIDENT))->toBeFalse();
});

// ---------------------------------------------------------------- SEC-4: staff list tenancy

test('the staff list shows only the caller’s conference', function () {
    $officer = $this->makeUser('executive_secretary');
    $mine = User::factory()->create(['conference_id' => $this->cuc()->id, 'name' => 'Staff Here', 'status' => 'approved']);
    $other = Conference::query()->create(['name' => 'Other Conference', 'slug' => 'other-rf']);
    DatabaseSeeder::seedRoles($other->id);
    User::factory()->create(['conference_id' => $other->id, 'name' => 'Staff Elsewhere', 'status' => 'approved']);
    User::factory()->create(['conference_id' => null, 'name' => 'Staff Global Owner', 'status' => 'approved']);

    $names = collect($this->getJson('/api/v1/staff?search=Staff', rfh($officer))->assertOk()->json('data'))->pluck('name');
    expect($names)->toContain($mine->name)->not->toContain('Staff Elsewhere')->not->toContain('Staff Global Owner');
});

// ---------------------------------------------------------------- SEC-7, F11: history and preview (D2)

test('change history drops sections the viewer is not shown and audits giving reads once', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = rfWithGivingSection(rfSentSabbath($pastor));
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');
    rfWithin(function () use ($submission, $pastor) {
        foreach ([['a.a1', 2, 6], ['gv.gv1', 100, 150]] as [$path, $old, $new]) {
            SubmissionChange::query()->create([
                'submission_id' => $submission->id, 'revision_id' => $submission->revisions()->max('id'), 'field_path' => $path,
                'old_value' => $old, 'new_value' => $new, 'user_id' => $pastor->id, 'reason' => 'edit_window',
            ]);
        }
    });

    $forDirector = collect($this->getJson("/api/v1/submissions/{$submission->id}/changes", rfh($director))->assertOk()->json('data'));
    expect($forDirector->pluck('field_path')->all())->toBe(['a.a1'])
        ->and(rfGivingAudits($submission, 'history'))->toBe(0);

    $forPastor = collect($this->getJson("/api/v1/submissions/{$submission->id}/changes", rfh($pastor))->assertOk()->json('data'));
    expect($forPastor->pluck('field_path')->all())->toBe(['a.a1', 'gv.gv1'])
        ->and($forPastor->last()['new_value'])->toBe(150)
        ->and(rfGivingAudits($submission, 'history'))->toBe(1);
});

test('a preview that returns giving is audited once; one without giving is not', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = rfWithGivingSection(rfSentSabbath($pastor));
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');

    $this->postJson("/api/v1/submissions/{$submission->id}/preview", [], rfh($pastor))->assertOk();
    expect(rfGivingAudits($submission, 'preview'))->toBe(1);
    $preview = $this->postJson("/api/v1/submissions/{$submission->id}/preview", [], rfh($director))->assertOk()->json();
    expect($preview['answers'] ?? [])->not->toHaveKey('gv')
        ->and(rfGivingAudits($submission, 'preview'))->toBe(1);
});

// ---------------------------------------------------------------- SEC-8: attachments (D2, D68)

test('attachments follow section routing; a whole-page photo goes only to viewers of every section', function () {
    Storage::fake();
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = rfSubmitted('district_monthly', Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail(), $this->district('Makerere')->id, $pastor);
    [$page, $sectionG, $sectionB] = rfWithin(fn () => collect(['stamped_page', 'g', 'b'])->map(function ($key) use ($submission, $pastor) {
        Storage::put("attachments/{$submission->id}/{$key}.jpg", 'x');

        return Attachment::query()->create([
            'submission_id' => $submission->id, 'field_key' => $key, 'path' => "attachments/{$submission->id}/{$key}.jpg",
            'mime' => 'image/jpeg', 'size' => 1, 'checksum' => 'x', 'uploaded_by' => $pastor->id,
        ]);
    })->all());
    $education = $this->makeUser('departmental_director');
    $this->postToUnit($education, 'education_parl');
    $president = $this->makeUser('president');

    $listed = collect($this->getJson("/api/v1/submissions/{$submission->id}", rfh($education))->assertOk()->json('submission.attachments'))->pluck('field_key');
    expect($listed->all())->toBe(['g']);
    $this->get("/api/v1/attachments/{$page->id}", rfh($education))->assertForbidden();
    $this->get("/api/v1/attachments/{$sectionB->id}", rfh($education))->assertForbidden();
    $this->get("/api/v1/attachments/{$sectionG->id}", rfh($education))->assertOk();

    $all = collect($this->getJson("/api/v1/submissions/{$submission->id}", rfh($president))->assertOk()->json('submission.attachments'))->pluck('field_key');
    expect($all->sort()->values()->all())->toBe(['b', 'g', 'stamped_page']);
    $this->get("/api/v1/attachments/{$page->id}", rfh($president))->assertOk();
});

// ---------------------------------------------------------------- SEC-9: treasurer refusals (D37)

test('the IT admin cannot refuse a church treasurer registration; the district pastor can', function () {
    $district = $this->district('Makerere');
    $church = rfWithin(fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'RF Treasury Church', 'type' => 'organised']));
    $pastor = $this->makeUser('district_pastor', $district);
    $admin = $this->makeUser('it_admin');
    $treasurer = User::factory()->create(['conference_id' => $this->cuc()->id, 'status' => 'pending']);
    rfWithin(fn () => Posting::query()->create([
        'user_id' => $treasurer->id, 'post_type' => 'church', 'position' => 'church_treasurer',
        'church_id' => $church->id, 'district_id' => $district->id, 'status' => 'pending',
    ]));

    $this->postJson("/api/v1/registrations/{$treasurer->id}/reject", ['reason' => 'no'], rfh($admin))->assertNotFound();
    expect($treasurer->fresh()->status)->toBe('pending');
    $this->postJson("/api/v1/treasurer-registrations/{$treasurer->id}/reject", ['reason' => 'Unknown to the church'], rfh($pastor))->assertOk();
    expect($treasurer->fresh()->status)->toBe('rejected');
});

// ---------------------------------------------------------------- SEC-10, F14: announcements

test('an unpublished announcement stays private to its author', function () {
    Storage::fake('local');
    $author = $this->makeUser('president');
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    Storage::disk('local')->put('announcements/draft.pdf', 'x');
    $draft = rfWithin(fn () => Announcement::query()->create([
        'title' => 'Draft', 'body' => 'Not yet', 'author_id' => $author->id, 'audience' => [], 'audience_kind' => 'everyone',
        'attachment_path' => 'announcements/draft.pdf', 'published_at' => null,
    ]));

    $this->postJson("/api/v1/announcements/{$draft->id}/read", [], rfh($pastor))->assertNotFound();
    $this->get("/api/v1/announcements/{$draft->id}/attachment", rfh($pastor))->assertNotFound();
    $this->get("/api/v1/announcements/{$draft->id}/attachment", rfh($author))->assertOk();
});

test('legacy announcements addressed to renamed roles still reach those roles', function () {
    $admin = $this->makeUser('it_admin');
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    rfWithin(fn () => Announcement::query()->create([
        'title' => 'For admins (old key)', 'body' => 'x', 'author_id' => $pastor->id, 'audience' => ['roles' => ['conference_admin']],
        'audience_kind' => 'legacy', 'published_at' => now(),
    ]));
    $titles = fn (User $u) => collect($this->getJson('/api/v1/announcements', rfh($u))->assertOk()->json('data'))->pluck('title');
    expect($titles($admin))->toContain('For admins (old key)');

    $migration = require database_path('migrations/2026_12_22_000014_add_audience_kind_to_announcements.php');
    expect($migration)->toBeObject();
});

// ---------------------------------------------------------------- F2: assembled export (D27)

test('the assembled Women’s Ministries export follows Seen by', function () {
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('starts_on', '<=', now()->toDateString())
        ->orderByDesc('starts_on')->firstOrFail();
    $youth = $this->makeUser('departmental_director');
    $this->postToUnit($youth, 'youth_chaplaincy_music');
    $women = $this->makeUser('departmental_director');
    $this->postToUnit($women, 'women_children');

    $this->get("/api/v1/forms/womens_ministries_q/periods/{$period->id}/assembled.xlsx", rfh($youth))->assertForbidden();
    $this->get("/api/v1/forms/womens_ministries_q/periods/{$period->id}/assembled.xlsx", rfh($women))->assertOk();
});

// ---------------------------------------------------------------- F3: tokens in exports (D30, D72)

test('PDF and Excel headers show the quarter, never raw label tokens', function () {
    $this->onDate(TestCase::BEFORE_2027); // Q1 2027 and its church_monthly version, seen from 2026
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail();
    $submission = rfWithin(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'church_monthly')->firstOrFail(), $period));
    $data = rfWithin(fn () => PaperData::build($submission->fresh(['form', 'formVersion', 'period', 'district', 'conference']), $pastor));
    $text = json_encode($data['blocks'], JSON_UNESCAPED_UNICODE);

    expect($text)->not->toContain('{qs}')->not->toContain('{qe}')->not->toContain('{y}')
        ->and($text)->toContain('Jan – Mar 2027');
    expect(LabelTokens::tokens($period)['{m}'])->toBe('Jan');
});

// ---------------------------------------------------------------- F4, F10: President's report counts

test('the President’s report counts departmental reports of its quarter only, never office-owned forms', function () {
    $this->onDate(TestCase::BEFORE_2027); // Q1 2027 and its church_monthly version, seen from 2026
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $q1 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2027)->where('number', 1)->firstOrFail();
    $q2 = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->where('year', 2027)->where('number', 2)->firstOrFail();
    $jan = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->where('year', 2027)->where('number', 1)->firstOrFail();
    rfSubmitted('sabbath_school_q', $q1, $district->id, $pastor);      // departmental, in the quarter
    rfSubmitted('youth_m', $jan, $district->id, $pastor);              // departmental, in the quarter
    rfSubmitted('youth_q', $q2, $district->id, $pastor);               // departmental, next quarter
    rfSubmitted('district_monthly', $jan, $district->id, $pastor);     // the President's office
    rfSubmitted('secretary_stats_q', $q1, $district->id, $pastor);     // the Executive Secretary's office
    $report = rfWithin(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'church_monthly')->firstOrFail(), $q1));

    $extras = rfWithin(fn () => SubmissionService::contextData($report->fresh())[4]);
    expect($extras['dept_reports_count'])->toBe(2);
});

// ---------------------------------------------------------------- F5: draft.merged text (D66)

test('the draft.merged notification renders its text, not its key', function () {
    expect(__('cuc.notifications.draft.merged.title', ['form' => 'Sabbath School']))->toBe('Shared draft merged: Sabbath School')
        ->and(__('cuc.notifications.draft.merged.body', ['form' => 'X', 'subject' => 'Y', 'name' => 'Z', 'resolved' => '']))
        ->not->toContain('cuc.notifications');
});

// ---------------------------------------------------------------- F6: weekly and annual periods (D59)

test('weekly periods follow the Sabbaths (53 in some years) and annual periods the calendar year, due by policy', function () {
    $this->onDate(TestCase::BEFORE_2027); // generates the periods from 2026 through 2028
    $conferenceId = $this->cuc()->id;
    expect(PeriodService::sabbaths(2027))->toHaveCount(52)
        ->and(PeriodService::sabbaths(2028))->toHaveCount(53);
    rfWithin(fn () => ReportingPolicy::query()->create([
        'scope' => 'cycle', 'cycle' => 'weekly', 'key' => 'due_rule', 'value' => ['type' => 'days_after_end', 'days' => 3], 'effective_from' => '2000-01-01',
    ]));
    // The seed already made 2028 when the suite's date is in 2027 or 2028 (with the default due
    // rule, and generating never changes a period that exists): make the year fresh under this policy.
    rfWithin(fn () => Period::query()->where('year', 2028)->forceDelete());
    PeriodService::generate($conferenceId, 2028);

    $weeks = Period::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('cycle', 'weekly')->where('year', 2028)->orderBy('number')->get();
    expect($weeks)->toHaveCount(53)
        ->and($weeks->first()->label)->toBe('Sabbath 1 Jan 2028')
        ->and($weeks->first()->starts_on->toDateString())->toBe('2027-12-26')
        ->and($weeks->first()->due_on->toDateString())->toBe('2028-01-04')
        ->and($weeks->last()->number)->toBe(53);
    $year = Period::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('cycle', 'annual')->where('year', 2028)->sole();
    expect($year->starts_on->toDateString())->toBe('2028-01-01')
        ->and($year->ends_on->toDateString())->toBe('2028-12-31')
        ->and($year->due_on->toDateString())->toBe('2029-01-05');
    expect(PeriodService::generate($conferenceId, 2028))->toBe(0);
});

// ---------------------------------------------------------------- F8, F9: posting dates and warnings (D31)

test('overlap warnings use the posting’s own dates, and ending the last holder warns of a vacancy', function () {
    $admin = $this->makeUser('it_admin');
    $district = $this->district('Makerere');
    $first = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $second = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $third = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $body = fn (User $u, string $from) => ['user_id' => $u->id, 'post_type' => 'district', 'position' => 'district_pastor', 'district_id' => $district->id, 'starts_on' => $from];
    Posting::withoutGlobalScope('conference')->where('district_id', $district->id)->where('post_type', 'district')->update(['status' => 'ended', 'ends_on' => now()->subDays(2)->toDateString()]);

    $from = now()->addMonth()->startOfMonth();
    $id = $this->postJson('/api/v1/admin/postings', $body($first, now()->subDay()->toDateString()), rfh($admin))->assertCreated()->json('posting.id');
    // A handover dated end of one month / first of the next is not an overlap.
    $this->postJson("/api/v1/admin/postings/{$id}/end", ['ends_on' => $from->copy()->subDay()->toDateString()], rfh($admin))->assertOk();
    $this->postJson('/api/v1/admin/postings', $body($second, $from->toDateString()), rfh($admin))->assertCreated()->assertJsonPath('warnings', []);
    // A future-dated duplicate is an overlap even though neither holds the post today.
    $this->postJson('/api/v1/admin/postings', $body($third, $from->toDateString()), rfh($admin))->assertStatus(409)
        ->assertJsonPath('error.details.warnings.0', 'post_over_filled');

    $zonePosting = $this->postJson('/api/v1/admin/postings', [
        'user_id' => $third->id, 'post_type' => 'zone', 'position' => 'zone_leader', 'zone_id' => $district->zone_id, 'acknowledge_warnings' => true,
    ], rfh($admin))->assertCreated()->json('posting.id');
    Posting::withoutGlobalScope('conference')->where('post_type', 'zone')->where('zone_id', $district->zone_id)->whereKeyNot($zonePosting)->update(['status' => 'ended']);
    $this->postJson("/api/v1/admin/postings/{$zonePosting}/end", [], rfh($admin))->assertOk()->assertJsonPath('warnings', ['post_vacant']);
});

test('posting warning codes: associate without a church, zone leader without a pastorate, church outside the district', function () {
    $district = $this->district('Makerere');
    $other = $this->district('Masaka');
    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $church = rfWithin(fn () => Church::query()->create(['district_id' => $other->id, 'name' => 'RF Elsewhere', 'type' => 'organised']));
    $draft = fn (array $a) => new Posting(['user_id' => $user->id, 'status' => 'active', 'starts_on' => now()->toDateString()] + $a);

    rfWithin(function () use ($draft, $district, $church) {
        expect(PostingRules::warningsFor($draft(['post_type' => 'district', 'position' => 'associate_pastor', 'district_id' => $district->id])))
            ->toContain(PostingRules::ASSOCIATE_WITHOUT_CHURCH)
            ->and(PostingRules::warningsFor($draft(['post_type' => 'district', 'position' => 'associate_pastor', 'district_id' => $district->id, 'church_id' => $church->id])))
            ->toContain(PostingRules::CHURCH_OUTSIDE_DISTRICT)
            ->and(PostingRules::warningsFor($draft(['post_type' => 'zone', 'position' => 'zone_leader', 'zone_id' => $district->zone_id])))
            ->toContain(PostingRules::ZONE_LEADER_WITHOUT_PASTORATE);
    });
});

test('creating an account and moving a pastor return the posting warnings; a move syncs the roles', function () {
    $admin = $this->makeUser('it_admin');
    $district = $this->district('Makerere');
    $this->makeUser('district_pastor', $district);

    $created = $this->postJson('/api/v1/admin/users', [
        'name' => 'Second Pastor', 'email' => 'second.pastor@example.test', 'role' => 'district_pastor', 'district_id' => $district->id,
    ], rfh($admin))->assertCreated();
    expect($created->json('warnings'))->toContain('post_over_filled');

    $mover = $this->makeUser('district_pastor', $this->district('Masaka'));
    $moved = $this->postJson("/api/v1/admin/users/{$mover->id}/posting", ['district_id' => $district->id, 'position' => 'associate_pastor'], rfh($admin))->assertOk();
    expect($moved->json('warnings'))->toContain('associate_without_church');
    rfTeam();
    expect($mover->fresh()->hasRole(Access::DISTRICT_PASTOR))->toBeFalse()
        ->and($mover->fresh()->hasRole(Access::ASSOCIATE_PASTOR))->toBeTrue();
});

// ---------------------------------------------------------------- P1-DS-01/02: settings are policies (D33, D34)

test('the settings screen writes reporting policies from the next period, and an emptied reminder list switches reminders off', function () {
    $admin = $this->makeUser('it_admin');
    $conferenceId = $this->cuc()->id;

    $settings = $this->putJson('/api/v1/admin/settings', ['due_offset_days' => 9, 'reminder_days_before' => [], 'reminder_days_after' => []], rfh($admin))
        ->assertOk()->json('settings');
    expect($settings['due_offset_days'])->toBe(9)
        ->and($settings['reminder_days_before'])->toBe([])
        ->and($settings['reminder_days_after'])->toBe([]);
    foreach (ReportingRules::LEGACY_CYCLES as $cycle) {
        $from = rfWithin(fn () => ReportingRules::nextEffectiveFrom($cycle));
        expect(ReportingRules::cycleValue($conferenceId, $cycle, $from, 'due_rule')['days'])->toBe(9)
            ->and(ReportingRules::remindersEnabled(ReportingRules::cycleValue($conferenceId, $cycle, $from, 'reminders')))->toBeFalse();
        // The period already open keeps its rule (D33).
        expect(ReportingRules::cycleValue($conferenceId, $cycle, now()->toDateString(), 'due_rule')['days'])->toBe(5);
    }
    $next = Period::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('cycle', 'monthly')
        ->where('starts_on', '>', now()->toDateString())->orderBy('starts_on')->firstOrFail();
    expect($next->due_on->toDateString())->toBe($next->ends_on->copy()->addDays(9)->toDateString());

    $this->putJson('/api/v1/admin/settings', ['reminder_days_before' => [3]], rfh($admin))->assertOk()
        ->assertJsonPath('settings.reminder_days_before', [3])->assertJsonPath('settings.reminder_days_after', []);
});

test('the reminders copied by migration 000013 keep a switched-off reminder off', function () {
    $migration = require database_path('migrations/2026_12_22_000013_create_reporting_policies.php');

    expect($migration::reminders([], []))->toMatchArray(['enabled' => false, 'start_days_before' => 0, 'continue_days_after' => 0])
        ->and($migration::reminders([7, 3], []))->toMatchArray(['enabled' => true, 'start_days_before' => 7, 'continue_days_after' => 0])
        ->and($migration::reminders(null, [2]))->toMatchArray(['enabled' => true, 'start_days_before' => 7, 'continue_days_after' => 2]);
    expect(NotifyReminders::firesToday(['enabled' => false], now(), now()))->toBeFalse();
});

// ---------------------------------------------------------------- P1-DS-07: an edit that changes nothing

test('an edit that changes nothing is refused and leaves no trace', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = rfSentSabbath($pastor);

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 2]], 'changed_paths' => ['a.a1']], rfh($pastor))
        ->assertStatus(422)->assertJsonPath('error.code', 'no_changes');
    $after = $submission->fresh();
    expect($after->edit_count)->toBe(0)
        ->and(rfWithin(fn () => SubmissionChange::query()->where('submission_id', $submission->id)->count()))->toBe(0)
        ->and(rfWithin(fn () => $after->revisions()->where('action', 'edit')->count()))->toBe(0);
});

// ---------------------------------------------------------------- P1-DS-08: unique keys that hold

test('the routing and policy unique keys refuse duplicates with null columns', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'monthly_financial')->firstOrFail();
    $row = ['conference_id' => $form->conference_id, 'form_id' => $form->id, 'department_id' => null, 'audience' => 'zone_leaders',
        'relation' => 'viewer', 'section_key' => null, 'created_at' => now(), 'updated_at' => now()];
    DB::table('form_audiences')->insert($row);
    expect(fn () => DB::table('form_audiences')->insert($row))->toThrow(QueryException::class);

    $policy = ['conference_id' => $form->conference_id, 'scope' => 'cycle', 'cycle' => 'monthly', 'form_id' => null, 'key' => 'edit_window_hours',
        'value' => '24', 'effective_from' => '2031-01-01', 'created_at' => now(), 'updated_at' => now()];
    DB::table('reporting_policies')->insert($policy);
    expect(fn () => DB::table('reporting_policies')->insert($policy))->toThrow(QueryException::class);
});

// ---------------------------------------------------------------- P1-DS-05: the PHP dumper restores

test('the PHP dumper leaves generated columns out so the dump restores', function () {
    config(['backup.mysqldump' => PHP_BINARY]); // not mysqldump: forces the PHP dumper
    $backup = BackupService::run();
    $sql = gzdecode(file_get_contents(storage_path('app/'.$backup->path)));
    expect($sql)->toContain('php dumper')->toContain('INSERT INTO `reporting_policies` (');

    $pdo = DB::connection()->getPdo();
    $cfg = config('database.connections.'.config('database.default'));
    $scratch = 'cuc_v3_restore_rf';
    $pdo->exec("DROP DATABASE IF EXISTS `{$scratch}`");
    $pdo->exec("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $restore = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$scratch};charset=utf8mb4", $cfg['username'], $cfg['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $restore->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'");
        foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '' && ! str_starts_with($stmt, '--')) {
                $restore->exec($stmt);
            }
        }
        foreach (['reporting_policies', 'form_audiences', 'postings', 'users'] as $table) {
            expect((int) $restore->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn())->toBe(DB::table($table)->count(), $table);
        }
        $phone = DB::table('users')->whereNotNull('phone')->value('phone');
        if ($phone !== null) {
            expect($restore->query('SELECT COUNT(*) FROM users WHERE phone = '.$pdo->quote($phone))->fetchColumn())->toBeGreaterThan(0);
        }
    } finally {
        $pdo->exec("DROP DATABASE IF EXISTS `{$scratch}`");
    }
});

// ---------------------------------------------------------------- P1-DS-11: builder publishing

test('publishing in the builder syncs filler and sign-off, refuses a bad applies_from, and stores the due rule as a policy', function () {
    $admin = $this->makeUser('it_admin');
    $form = Form::withoutGlobalScope('conference')->where('key', 'youth_q')->firstOrFail();
    $definition = rfWithin(fn () => $form->currentVersion->definition);

    // Phase 5 (L143): a draft saves on the structural checks; a bad date comes back as an issue
    // and blocks submitting it for review.
    $saved = $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => ['applies_from' => '2027-13-01'] + $definition], rfh($admin))->assertOk();
    expect(collect($saved->json('issues'))->pluck('code')->all())->toContain('invalid_applies_from');
    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], rfh($admin))->assertStatus(422)->assertJsonPath('error.code', 'definition_invalid');
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => ['applies_from' => '2020-01-01'] + $definition], rfh($admin))->assertOk();
    $owner = $this->makeUser('departmental_director');
    $this->postToUnit($owner, 'youth_chaplaincy_music');
    $approve = function () use ($admin, $owner, $form) {
        $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], rfh($admin))->assertOk();
        $draft = rfWithin(fn () => $form->fresh()->draftVersion());
        $this->postJson("/api/v1/form-reviews/{$draft->id}/approve", ['checksum' => $draft->checksum, 'applies_to_current_period' => false], rfh($owner))->assertCreated();
    };
    $approve();
    $this->postJson('/api/v1/design/forms/youth_q/publish', [], rfh($admin))->assertStatus(422)->assertJsonPath('error.code', 'invalid_applies_from');
    $this->postJson('/api/v1/design/forms/youth_q/withdraw-review', [], rfh($admin))->assertOk();

    $next = ['applies_from' => null, 'requires_sign_off' => true, 'filler' => 'pastorate', 'due_rule' => ['offset_days' => 12]] + $definition;
    $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => $next], rfh($admin))->assertOk();
    $approve();
    $this->postJson('/api/v1/design/forms/youth_q/publish', [], rfh($admin))->assertOk();
    $fresh = $form->fresh();
    expect($fresh->requires_sign_off)->toBeTrue()
        ->and(rfWithin(fn () => ReportingPolicy::query()->where('scope', 'form')->where('form_id', $form->id)->where('key', 'due_rule')->latest('id')->value('value')))
        ->toBe(['type' => 'days_after_end', 'days' => 12]);
});
