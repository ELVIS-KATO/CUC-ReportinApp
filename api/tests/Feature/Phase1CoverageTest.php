<?php

use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\Export\PaperData;
use App\Services\RecipientResolver;
use App\Services\ReportingRules;
use App\Services\SubmissionService;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). Sends reports of the current quarter, which the 2026 send rule ("monthlies first") allows; from Q1 2027 a quarter is sent only after it ends.
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/*
 * DESIGN 10.3 rules that had no test (review F15): the grant table for every role, district_monthly
 * section routing (D71, D74), the "Edited" footer without lateness (D50, D53), the edit window
 * snapshot and a zero-hour window (D35), the other sender editing after already_sent (D63), and a
 * station director never filling (D38). Weekly and annual periods, the giving.view audit, the posting
 * warning codes and the draft.merged text are in Phase1ReviewFixesTest.
 */

function covh(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function covWithin(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** A sent sabbath_school_q for the pastor's district in the quarter open today. */
function covSent(User $pastor): Submission
{
    return covWithin(function () use ($pastor) {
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

/** A form-scope reporting policy effective for every period (test set-up only). */
function covFormPolicy(string $formKey, string $key, mixed $value): void
{
    $form = Form::withoutGlobalScope('conference')->where('key', $formKey)->firstOrFail();
    DB::table('reporting_policies')->insert([
        'conference_id' => $form->conference_id, 'scope' => 'form', 'cycle' => null, 'form_id' => $form->id,
        'key' => $key, 'value' => json_encode($value), 'effective_from' => '2000-01-01',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    app()->forgetInstance(ReportingRules::class);
}

// ---------------------------------------------------------------- (1) the grant table, every role

dataset('grant table', [
    // Phase 9 (L241): accounts.privileged.manage for the system owners, account_changes.view for the officers.
    // Final finish (D101 Q33, L342.3): the system owners read every report, giving by name included, read-only.
    'system_owner' => ['system_owner', [
        'accounts.privileged.manage', 'audit.view', 'conferences.manage', 'demo.manage', 'giving.view', 'interventions.request', 'it_admins.manage',
        'reports.export', 'reports.view.all', 'system.portal',
    ]],
    // Phase 11: givers.rights.log and auditors.assign.
    'it_admin' => ['it_admin', [
        'announcements.moderate', 'announcements.send', 'audit.view', 'auditors.assign', 'backups.manage', 'currencies.manage', 'data.purge',
        'delegations.manage', 'departments.manage', 'edit_requests.decide', 'form_audiences.manage', 'forms.design', 'givers.rights.log',
        'interventions.request', 'postings.manage', 'reminders.send', 'reporting_policies.manage', 'settings.manage', 'staff.view',
        'structure.manage', 'structure.rename', 'support.manage', 'users.approve', 'users.manage',
    ]],
    // Phase 11 (L303, L309): givers.view, givers.rights.carry_out and treasury.workspace for the officers.
    'president' => ['president', $officers = [
        'account_changes.view', 'announcements.send', 'forms.request', 'giving.view', 'givers.rights.carry_out', 'givers.view',
        'interventions.decide', 'reminders.send', 'reports.export', 'reports.mark_received', 'reports.return', 'reports.view.all', 'reports.waive',
        'staff.view', 'structure.rename', 'targets.manage', 'treasury.workspace',
    ]],
    'executive_secretary' => ['executive_secretary', $officers],
    // Phase 11 (L305.4, L307.4, L310.2) and the final finish (D97 P53, L342.1): the approval of an "Audited" mark.
    'executive_treasurer' => ['executive_treasurer', [...$officers, 'audit.findings.raise', 'audit.periods.approve', 'auditors.assign', 'treasury.manage']],
    'officer_assistant' => ['officer_assistant', ['reports.export', 'reports.view.all']],
    'departmental_director' => ['departmental_director', [
        'announcements.send', 'forms.request', 'interventions.decide', 'reports.export', 'reports.mark_received',
        'reports.return', 'reports.view.seen_by', 'reports.waive',
    ]],
    'zone_leader' => ['zone_leader', ['reports.export', 'reports.fill.zone', 'reports.view.zone']],
    // Phase 11 (L303.4, L303.6, L310.4).
    'district_pastor' => ['district_pastor', $pastors = [
        'audit.findings.confirm', 'giving.view', 'givers.merge.confirm', 'givers.rights.carry_out', 'givers.view', 'reports.edit_submitted',
        'reports.export', 'reports.fill.church', 'reports.fill.district', 'reports.request_edit', 'reports.return', 'reports.sign_off',
        'reports.view.district', 'structure.rename', 'treasurers.approve',
    ]],
    'associate_pastor' => ['associate_pastor', $pastors],
    // Phase 11 (L303, L310.4).
    'church_treasurer' => ['church_treasurer', [
        'audit.findings.answer', 'giving.view', 'givers.manage', 'givers.view', 'reports.edit_submitted', 'reports.export', 'reports.fill.church',
        'reports.request_edit', 'reports.sign_off', 'reports.view.church',
    ]],
    'delegated_user' => ['delegated_user', []],
    // Phase 11 (L310.1, D51).
    'church_auditor' => ['church_auditor', ['audit.findings.raise', 'audit.periods.mark', 'giving.view', 'givers.view', 'reports.export']],
]);

test('every role holds exactly the permissions of the RBAC grant table', function (string $role, array $expected) {
    $conferenceId = $role === 'system_owner' ? null : $this->cuc()->id;
    $row = Role::query()->where('name', $role)->where('conference_id', $conferenceId)->firstOrFail();

    expect($row->permissions->pluck('name')->sort()->values()->all())->toBe(collect($expected)->sort()->values()->all());
})->with('grant table');

// ---------------------------------------------------------------- (2) district_monthly section routing (D71, D74)

test('district_monthly sections reach each recipient unit as routed, and a section recipient can act on the report', function () {
    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $keys = range('a', 'n');
    $ministerial = $this->makeUser('departmental_director');
    $this->postToUnit($ministerial, 'ministerial_family', 'member');
    $education = $this->makeUser('departmental_director');
    $this->postToUnit($education, 'education_parl');
    $president = $this->makeUser('president');

    covWithin(function () use ($form, $keys, $ministerial, $education, $president) {
        expect(RecipientResolver::visibleSections($ministerial, $form, $keys))->toBe(['a', 'b', 'd', 'f', 'h', 'j', 'k', 'l', 'm', 'n'])
            ->and(RecipientResolver::visibleSections($education, $form, $keys))->toBe(['a', 'g'])
            ->and(RecipientResolver::visibleSections($president, $form, $keys))->toBeNull()
            ->and(RecipientResolver::isRecipient($ministerial, $form))->toBeTrue();
    });

    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();
    $submission = covWithin(fn () => Submission::query()->create([
        'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
        'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
        'status' => 'submitted', 'answers' => [], 'reference_no' => 'COV-DM-1',
        'submitted_by' => $pastor->id, 'submitted_at' => now(),
    ]));

    $shown = $this->getJson("/api/v1/submissions/{$submission->id}", covh($education))->assertOk()->json('submission.definition.sections');
    expect(array_column($shown, 'key'))->toBe(['a', 'g', 'n_sign_off']); // the sign-off goes with what is shown (D3)

    $this->postJson("/api/v1/submissions/{$submission->id}/received", [], covh($ministerial))->assertOk();
    $this->postJson("/api/v1/submissions/{$submission->id}/review", ['note' => 'Please check section K'], covh($ministerial))->assertOk();
    $this->postJson("/api/v1/submissions/{$submission->id}/return", ['note' => 'Section K is incomplete'], covh($ministerial))->assertOk();
    expect($submission->fresh()->status)->toBe('returned');
});

// ---------------------------------------------------------------- (4) the Edited footer (D50, D53)

test('the PDF footer says Edited after an edit, and never late or on time', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = covSent($pastor);
    $submission->forceFill(['is_late' => true])->save();
    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1']], covh($pastor))
        ->assertOk();
    $officer = $this->makeUser('executive_secretary');

    $html = covWithin(fn () => strip_tags(view('reports.submission', PaperData::build(
        $submission->fresh()->loadMissing(['form', 'formVersion', 'period', 'district', 'zone', 'submitter', 'conference']),
        $officer,
    ))->render()));

    expect($html)->toContain('Edited 1 time(s) after sending')->not->toMatch('/\b(late|on[ _-]?time)\b/i');
});

// ---------------------------------------------------------------- (5) edit window (D35)

test('a zero-hour edit window closes editing at once', function () {
    covFormPolicy('sabbath_school_q', 'edit_window_hours', 0);
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = covSent($pastor);

    expect($submission->fresh()->edit_window_ends_at)->toBeNull();
    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1']], covh($pastor))
        ->assertStatus(422)->assertJsonPath('error.code', 'edit_window_closed');
});

test('the edit window is a snapshot: a later policy change does not shorten a report already sent', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $submission = covSent($pastor);
    $endsAt = $submission->fresh()->edit_window_ends_at;
    expect($endsAt->gt(now()->addHours(47)))->toBeTrue();

    covFormPolicy('sabbath_school_q', 'edit_window_hours', 0);

    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 6]], 'changed_paths' => ['a.a1']], covh($pastor))
        ->assertOk();
    expect($submission->fresh()->edit_window_ends_at->toIso8601String())->toBe($endsAt->toIso8601String());
});

// ---------------------------------------------------------------- (6) the other sender (D63)

test('after already_sent the associate can still edit inside the window', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('associate_pastor', $district, 'associate_pastor');
    $submission = covSent($pastor);

    $this->postJson("/api/v1/submissions/{$submission->id}/submit", [], covh($associate))
        ->assertStatus(409)->assertJsonPath('error.code', 'already_sent');
    $this->postJson("/api/v1/submissions/{$submission->id}/edits", ['answers' => ['a' => ['a1' => 7]], 'changed_paths' => ['a.a1']], covh($associate))
        ->assertOk()->assertJsonPath('submission.edited.by.id', $associate->id);
    expect($submission->fresh()->answers['a']['a1'])->toBe(7);
});

// ---------------------------------------------------------------- (8) a station director never fills (D38)

test('a station director cannot fill a report for a district of the station', function () {
    $station = Zone::withoutGlobalScope('conference')->where('code', 'SBS')->firstOrFail();
    expect($station->type)->toBe('station');
    $director = $this->makeUser('zone_leader');
    $this->postToZone($director, $station->id);
    $district = $this->district('Masaka');
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->firstOrFail();

    $this->postJson("/api/v1/forms/district_monthly/periods/{$period->id}/draft", ['district_id' => $district->id], covh($director))
        ->assertForbidden();
});
