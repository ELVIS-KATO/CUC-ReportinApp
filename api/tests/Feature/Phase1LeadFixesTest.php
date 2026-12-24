<?php

use App\Exceptions\AppException;
use App\Forms\Definition;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Conference;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\OfficerAssistant;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionChange;
use App\Models\SubmissionReceipt;
use App\Models\User;
use App\Services\BackupService;
use App\Services\ReceiptService;
use App\Services\SubmissionService;
use App\Support\Access;
use App\Support\CurrentConference;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * Lead follow-ups after the phase 1 review: assistant and delegated seats only through their own
 * screens and fail closed; derived values in the edit history (DESIGN 6.2); literal search; quiet
 * auto receipt; real generated columns in the PHP dump; the requesting officer told of a
 * delegation (D67); weekly and annual cycles in the definition schema (D59, D32/D39); the v1 2026
 * church_monthly window; user counts scoped to the caller's conference.
 */

function lfh(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function lfWithin(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function lfTeam(): void
{
    app(PermissionRegistrar::class)->setPermissionsTeamId(test()->cuc()->id);
}

/** A sent sabbath_school_q (recipient: personal_ministry_amr_men) for the pastor's district. */
function lfSentSabbath(User $pastor): Submission
{
    return lfWithin(function () use ($pastor) {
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

/** Re-point a sent report at a copy of its definition with a giving section `gv` (gv2 = gv1 * 2). */
function lfWithGivingCalc(Submission $submission): Submission
{
    return lfWithin(function () use ($submission) {
        $definition = $submission->formVersion->definition;
        $definition['sections'][] = [
            'key' => 'gv', 'title' => ['en' => 'Members giving'], 'layout' => 'fields', 'personal_data' => 'giving',
            'fields' => [
                ['key' => 'gv1', 'type' => 'integer', 'label' => ['en' => 'Amount']],
                ['key' => 'gv2', 'type' => 'integer', 'label' => ['en' => 'Double'], 'calc' => '$gv1 * 2'],
            ],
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

function lfOtherConference(string $slug): Conference
{
    $other = Conference::query()->create(['name' => 'Other Conference '.$slug, 'slug' => $slug]);
    DatabaseSeeder::seedRoles($other->id);

    return $other;
}

// ---------------------------------------------------------------- 1: assistant and delegated seats

test('officer_assistant and delegated_user cannot be given through POST /admin/users', function (string $role) {
    $admin = $this->makeUser('it_admin');
    $this->postJson('/api/v1/admin/users', ['name' => 'Seat Taker', 'email' => "seat.{$role}@example.org", 'role' => $role], lfh($admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.details.0.field', 'role');
    expect(User::query()->where('email', "seat.{$role}@example.org")->exists())->toBeFalse();
})->with([Access::OFFICER_ASSISTANT, Access::DELEGATED_USER]);

test('the assistant role grants nothing without a live seat (fail closed)', function () {
    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    lfTeam();
    $user->assignRole(Access::OFFICER_ASSISTANT);

    expect($user->fresh()->hasPermissionTo('reports.view.all'))->toBeFalse()
        ->and($user->fresh()->hasPermissionTo('reports.export'))->toBeFalse()
        ->and($user->fresh()->effectivePermissions()->all())->toBe([]);

    $officer = $this->makeUser('president');
    $seat = OfficerAssistant::withoutGlobalScope('conference')->create([
        'conference_id' => $this->cuc()->id, 'assistant_user_id' => $user->id, 'officer_user_id' => $officer->id, 'permissions' => null,
    ]);
    lfTeam();
    expect($user->fresh()->hasPermissionTo('reports.view.all'))->toBeTrue();

    // A revoked (soft-deleted) seat closes it again.
    $seat->delete();
    lfTeam();
    expect($user->fresh()->hasPermissionTo('reports.view.all'))->toBeFalse();
    $this->getJson('/api/v1/me', lfh($user))->assertOk()->assertJsonPath('user.permissions', []);
});

test('a pastor who also holds the assistant role keeps the pastor grants without a seat', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    lfTeam();
    $pastor->assignRole(Access::OFFICER_ASSISTANT);

    $fresh = $pastor->fresh();
    expect($fresh->hasPermissionTo('reports.fill.district'))->toBeTrue()
        ->and($fresh->hasPermissionTo('reports.export'))->toBeTrue()   // also a pastor grant
        ->and($fresh->hasPermissionTo('reports.view.all'))->toBeFalse(); // assistant-only, no seat
});

// ---------------------------------------------------------------- 2: derived values in the history

test('an edit records the calculated paths it changed, and giving rows stay hidden from non-D2 viewers', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = lfWithGivingCalc(lfSentSabbath($pastor));
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", [
        'answers' => ['a' => ['a1' => 6], 'gv' => ['gv1' => 150]], 'changed_paths' => ['a.a1', 'gv.gv1'],
    ], lfh($pastor))->assertOk();

    $rows = lfWithin(fn () => SubmissionChange::query()->where('submission_id', $submission->id)->orderBy('id')->get());
    expect($rows->pluck('field_path')->all())->toBe(['a.a1', 'gv.gv1', 'a.a4', 'gv.gv2'])
        ->and($rows->firstWhere('field_path', 'gv.gv2')->new_value)->toEqual(300)
        ->and($rows->pluck('revision_id')->unique())->toHaveCount(1);

    $forDirector = collect($this->getJson("/api/v1/submissions/{$submission->id}/changes", lfh($director))->assertOk()->json('data'));
    expect($forDirector->pluck('field_path')->all())->toBe(['a.a1', 'a.a4']);

    $forPastor = collect($this->getJson("/api/v1/submissions/{$submission->id}/changes", lfh($pastor))->assertOk()->json('data'));
    expect($forPastor->pluck('field_path')->all())->toBe(['a.a1', 'gv.gv1', 'a.a4', 'gv.gv2'])
        ->and($forPastor->firstWhere('field_path', 'gv.gv2')['new_value'])->toEqual(300);
    // One giving.view audit for the history read, counting both giving rows.
    $audits = AuditLog::withoutGlobalScope('conference')->where('action', 'giving.view')
        ->where('subject_id', (string) $submission->id)->where('meta->context', 'history')->get();
    expect($audits)->toHaveCount(1);
});

// ---------------------------------------------------------------- 3: literal search

test('percent and underscore in search are literal on /staff and /admin/users', function () {
    $admin = $this->makeUser('it_admin');
    $conference = $this->cuc()->id;
    User::factory()->create(['conference_id' => $conference, 'name' => 'Qzx_Wanjiku', 'status' => 'approved']);
    User::factory()->create(['conference_id' => $conference, 'name' => 'QzxYWanjiku', 'status' => 'approved']);
    User::factory()->create(['conference_id' => $conference, 'name' => 'Qzx 100% Okello', 'status' => 'approved']);
    User::factory()->create(['conference_id' => $conference, 'name' => 'Qzx 100 Okello', 'status' => 'approved']);

    foreach (['/api/v1/staff', '/api/v1/admin/users'] as $url) {
        $names = fn (string $q) => collect($this->getJson($url.'?search='.rawurlencode($q), lfh($admin))->assertOk()->json('data'))->pluck('name')->all();
        expect($names('Qzx_'))->toBe(['Qzx_Wanjiku'])
            ->and($names('100%'))->toBe(['Qzx 100% Okello'])
            ->and($names('Qzx'))->toHaveCount(4);
    }
});

// ---------------------------------------------------------------- 4: quiet auto receipt

test('an automatic receipt is skipped quietly when the report changed status under the lock', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = lfSentSabbath($pastor);
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');

    // The opener loaded it as sent; it is returned before the receipt takes the row lock.
    $stale = lfWithin(fn () => Submission::query()->findOrFail($submission->id));
    DB::table('submissions')->where('id', $submission->id)->update(['status' => 'returned']);
    lfWithin(fn () => ReceiptService::autoOnOpen($stale, $director));
    expect(lfWithin(fn () => SubmissionReceipt::query()->where('submission_id', $submission->id)->count()))->toBe(0);

    // A manual receipt is still refused.
    expect(fn () => lfWithin(fn () => ReceiptService::mark($stale, $director)))->toThrow(AppException::class);
});

test('the GET still shows the report when it is returned between the open and the receipt lock', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = lfSentSabbath($pastor);
    $director = $this->makeUser('departmental_director');
    $this->postToUnit($director, 'personal_ministry_amr_men');
    $headers = lfh($director);

    $fired = false;
    Submission::retrieved(function (Submission $s) use ($submission, &$fired) {
        if (! $fired && $s->id === $submission->id) {
            $fired = true; // the route binding loaded it as sent; the pastor's return lands now
            DB::table('submissions')->where('id', $submission->id)->update(['status' => 'returned']);
        }
    });

    $this->getJson("/api/v1/submissions/{$submission->id}", $headers)->assertOk()
        ->assertJsonPath('submission.id', $submission->id);
    expect($fired)->toBeTrue()
        ->and(lfWithin(fn () => SubmissionReceipt::query()->where('submission_id', $submission->id)->count()))->toBe(0);
});

// ---------------------------------------------------------------- 5: generated columns in the PHP dump

test('the PHP dumper leaves out only real generated columns', function () {
    expect(BackupService::isGeneratedColumn('STORED GENERATED'))->toBeTrue()
        ->and(BackupService::isGeneratedColumn('VIRTUAL GENERATED'))->toBeTrue()
        ->and(BackupService::isGeneratedColumn('PERSISTENT GENERATED'))->toBeTrue()
        ->and(BackupService::isGeneratedColumn('stored generated'))->toBeTrue()
        ->and(BackupService::isGeneratedColumn('DEFAULT_GENERATED'))->toBeFalse()
        ->and(BackupService::isGeneratedColumn('DEFAULT_GENERATED on update CURRENT_TIMESTAMP'))->toBeFalse()
        ->and(BackupService::isGeneratedColumn('auto_increment'))->toBeFalse()
        ->and(BackupService::isGeneratedColumn(''))->toBeFalse();
});

// ---------------------------------------------------------------- 6: D67 accountability

test('granting a delegation tells the officer who asked, and the audit records it', function () {
    $admin = $this->makeUser('it_admin');
    $president = $this->makeUser('president');
    $delegate = $this->makeUser('district_pastor', $this->district('Masaka'));
    $district = $this->district('Makerere');

    $id = $this->postJson('/api/v1/admin/delegations', [
        'user_id' => $delegate->id, 'requested_by' => $president->id, 'scope_type' => 'district',
        'scope_id' => $district->id, 'expires_on' => now()->addDays(10)->toDateString(),
    ], lfh($admin))->assertCreated()->json('delegation.id');

    $note = AppNotification::query()->where('user_id', $president->id)->where('type', 'delegation_granted')->sole();
    expect($note->data['delegation_id'])->toBe($id)
        ->and($note->body)->toContain($delegate->name)->toContain($district->name)
        ->and(AppNotification::query()->where('user_id', $delegate->id)->where('type', 'delegation_granted')->exists())->toBeFalse();
    $audit = AuditLog::withoutGlobalScope('conference')->where('action', 'delegation.create')->sole();
    expect($audit->meta['notified'])->toBe([$president->id])->and($audit->meta['requested_by'])->toBe($president->id);
});

// ---------------------------------------------------------------- 7a: weekly and annual cycles

test('the definition schema and the builder accept weekly and annual cycles, and nothing else', function (string $cycle) {
    $template = json_decode(file_get_contents(database_path('forms/templates/starter_departmental_q.json')), true);
    $template['cycle'] = $cycle;
    expect((new Definition($template))->cycle())->toBe($cycle);

    $admin = $this->makeUser('it_admin');
    $this->postJson('/api/v1/design/forms', [
        'key' => "lead_{$cycle}_form", 'title' => 'LEAD '.strtoupper($cycle).' REPORT', 'cycle' => $cycle,
        'subject_level' => 'district', 'template' => 'starter_departmental_q',
    ], lfh($admin))->assertCreated();
    expect(Form::withoutGlobalScope('conference')->where('key', "lead_{$cycle}_form")->value('cycle'))->toBe($cycle);
})->with(['weekly', 'annual']);

test('an unknown cycle is still refused', function () {
    $template = json_decode(file_get_contents(database_path('forms/templates/starter_departmental_q.json')), true);
    $template['cycle'] = 'daily';
    expect(fn () => new Definition($template))->toThrow(InvalidArgumentException::class);

    $this->postJson('/api/v1/design/forms', [
        'key' => 'lead_daily_form', 'title' => 'X', 'cycle' => 'daily', 'subject_level' => 'district',
    ], lfh($this->makeUser('it_admin')))->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.details.0.field', 'cycle');
});

// ---------------------------------------------------------------- 7b: F10, the v1 2026 window

test('the 2026 monthly church_monthly counts departmental reports of the calendar year', function () {
    $this->onDate(TestCase::BEFORE_2027); // church_monthly is monthly in 2026
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $make = function (string $formKey, Period $period) use ($district, $pastor) {
        lfWithin(function () use ($formKey, $period, $district, $pastor) {
            $form = Form::query()->where('key', $formKey)->firstOrFail();
            Submission::query()->create([
                'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
                'subject_type' => 'district', 'district_id' => $district->id, 'status' => 'submitted', 'answers' => [],
                'reference_no' => 'LF-'.$formKey.'-'.$period->id, 'submitted_by' => $pastor->id, 'submitted_at' => now(),
            ]);
        });
    };
    $period = fn (string $cycle, int $year, int $number) => Period::withoutGlobalScope('conference')
        ->where('conference_id', $this->cuc()->id)->where('cycle', $cycle)->where('year', $year)->where('number', $number)->firstOrFail();
    $make('sabbath_school_q', $period('quarterly', 2026, 1));   // 2026, an earlier quarter: counted
    $make('youth_m', $period('monthly', 2026, 2));              // 2026: counted
    $make('youth_q', $period('quarterly', 2027, 1));            // next year: not counted
    $make('secretary_stats_q', $period('quarterly', 2026, 2));  // an office's form: never counted

    $report = lfWithin(fn () => SubmissionService::draft($pastor, Form::query()->where('key', 'church_monthly')->firstOrFail(), $period('monthly', 2026, 11)));
    [$cycle, $extras] = lfWithin(fn () => [$report->fresh()->formVersion->definition['cycle'], SubmissionService::contextData($report->fresh())[4]]);
    expect($cycle)->toBe('monthly')   // the v1 2026 version governs
        ->and($extras['dept_reports_count'])->toBe(2);
});

// ---------------------------------------------------------------- 8: user counts in the caller's conference

test('the overview and profile user counts cover only the caller’s conference', function () {
    $admin = $this->makeUser('it_admin');
    $cuc = $this->cuc()->id;
    $other = lfOtherConference('other-lf');
    User::factory()->count(2)->create(['conference_id' => $cuc, 'status' => 'pending']);
    User::factory()->count(3)->create(['conference_id' => $other->id, 'status' => 'pending']);
    User::factory()->count(4)->create(['conference_id' => $other->id, 'status' => 'approved']);
    $pendingHere = User::query()->where('conference_id', $cuc)->where('status', 'pending')->count();
    $activeHere = User::query()->where('conference_id', $cuc)->where('status', 'approved')->count();

    $overview = $this->getJson('/api/v1/admin/overview', lfh($admin))->assertOk();
    expect($overview->json('attention.pending_approvals'))->toBe($pendingHere)
        ->and($overview->json('users.pending'))->toBe($pendingHere)
        ->and($overview->json('users.active'))->toBe($activeHere);

    $tiles = collect($this->getJson('/api/v1/me/summary', lfh($admin))->assertOk()->json('tiles'));
    expect($tiles->firstWhere('key', 'pending_approvals')['value'])->toBe($pendingHere);
});
