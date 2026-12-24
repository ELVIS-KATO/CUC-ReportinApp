<?php

use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * End-to-end: a pastor drafts, saves and submits the Sabbath School quarterly form;
 * the server sanitises, recalculates, checks and flattens metrics.
 */
function currentQuarterPeriod(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->orderByDesc('year')->orderByDesc('number')
        ->get()
        ->first(fn (Period $p) => $p->starts_on->isPast()) ?? Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')->firstOrFail();
}

/** Answers with every required sabbath-school field filled (zeros are allowed). */
function fullSabbathAnswers(array $overrides = []): array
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

    return array_replace_recursive($answers, $overrides);
}

test('a pastor drafts, saves with server recalculation, submits, and metrics are written', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = currentQuarterPeriod();

    // 1. draft
    $draft = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers);
    $draft->assertOk()->assertJsonPath('submission.status', 'draft');
    $id = $draft->json('submission.id');

    // j1 must be prefilled with the number of districts in Makerere's zone (CKZ has 8)
    expect($draft->json('submission.answers.j.j1'))->toBe(8);

    // 2. save partial answers — calculated fields recomputed server-side,
    //    a client-injected calculated value is ignored.
    $answers = [
        'head' => ['coordinator_name' => 'Jane Nansubuga', 'coordinator_contact' => '0772000111'],
        'a' => ['a1' => 2, 'a2' => 1, 'a3' => 5, 'a4' => 999, 'a5' => 3, 'a6' => 4, 'a7' => 5],
        'j' => ['j1' => 8, 'j2' => 5, 'j3' => 10, 'j4' => 6],
    ];
    $saved = $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], $headers);
    $saved->assertOk();
    expect($saved->json('submission.answers.a.a4'))->toBe(8) // 2+1+5, not the injected 999
        ->and($saved->json('submission.answers.j.j5'))->toBe(4) // 10-6
        ->and((float) $saved->json('submission.completeness_pct'))->toBeLessThan(100.0);

    // 3. submitting while required fields are blank is refused
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422);
    expect($submit->json('error.code'))->toBe('incomplete_submission');

    // 4. complete every required field; checks pass; submission succeeds
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => fullSabbathAnswers()], $headers)->assertOk();
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertOk();
    expect($submit->json('submission.status'))->toBe('submitted')
        ->and($submit->json('submission.reference_no'))->toStartWith('CUC-')
        ->and((float) $submit->json('submission.completeness_pct'))->toBe(100.0);

    // 5. metrics rows exist and never expose the injected value
    $submission = Submission::withoutGlobalScope('conference')->findOrFail($id);
    expect((float) $submission->metrics()->where('field_key', 'a.a4')->first()->value_num)->toBe(8.0)
        ->and($submission->metrics()->count())->toBeGreaterThan(40);

    // 6. a submitted report cannot be edited or resubmitted
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => fullSabbathAnswers()], $headers)->assertStatus(422);
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers)
        ->assertStatus(409)->assertJsonPath('error.code', 'already_sent'); // D66 send lock
});

test('error checks block submission', function () {
    $this->onDate(TestCase::BEFORE_2027); // sends a report of the current quarter: the 2026 send rule ("monthlies first")
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = currentQuarterPeriod();
    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');

    // j4 (6) > j3 (2) violates check ss-j4
    $answers = fullSabbathAnswers(['j' => ['j1' => 8, 'j2' => 5, 'j3' => 2, 'j4' => 6]]);
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], $headers)->assertOk();

    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422);
    expect($submit->json('error.code'))->toBe('check_failed');
});

test("another district's pastor cannot touch the submission", function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $other = $this->makeUser('district_pastor', $this->district('Wakiso'));
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = currentQuarterPeriod();
    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $this->tokenHeaders($pastor))->json('submission.id');

    $otherHeaders = $this->tokenHeaders($other);
    // The sanctum RequestGuard caches the first authenticated user of this app instance;
    // forget it so the second bearer token is actually checked.
    Auth::forgetGuards();
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => []], $otherHeaders)->assertForbidden();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $otherHeaders)->assertForbidden();
});

test('read-only auto values on district_monthly survive a full-replace save', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'district_monthly')->firstOrFail();
    $period = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->orderByDesc('year')->orderByDesc('number')->firstOrFail();
    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');

    // Auto values are server-owned and cannot arrive through the save API, so seed
    // them directly — this simulates values already stored on the draft.
    $submission = Submission::withoutGlobalScope('conference')->findOrFail($id);
    $answers = $submission->answers ?? [];
    $answers['a']['a_district'] = 'Makerere';
    $answers['a']['a_zone'] = 'Central Kampala';
    $answers['a']['a_submission_date'] = '2026-01-31';
    $answers['a']['a_leader_name'] = 'District Leader';
    $submission->answers = $answers;
    $submission->save();

    // A full-replace save that never echoes the auto fields must not delete them.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => ['a' => ['a_members' => 100]]], $headers)->assertOk();

    $fresh = Submission::withoutGlobalScope('conference')->findOrFail($id);
    expect($fresh->answers['a']['a_district'])->toBe('Makerere')
        ->and($fresh->answers['a']['a_zone'])->toBe('Central Kampala')
        ->and($fresh->answers['a']['a_submission_date'])->toBe('2026-01-31')
        ->and($fresh->answers['a']['a_leader_name'])->toBe('District Leader');
});

test('one draft per district per period — repeated drafting returns the same row', function () {
    $pastor = $this->makeUser('district_pastor', $this->district('Makerere'));
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $period = currentQuarterPeriod();

    $first = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers);
    $again = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers);
    expect($again->json('submission.id'))->toBe($first->json('submission.id'));
});

test('pending users cannot reach the forms endpoints', function () {
    $pending = User::factory()->create(['status' => 'pending', 'conference_id' => $this->cuc()->id]);
    $this->getJson('/api/v1/forms', $this->tokenHeaders($pending))->assertForbidden();
});
