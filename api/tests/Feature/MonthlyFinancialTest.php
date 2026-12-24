<?php

use App\Models\Church;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Support\CurrentConference;

function monthlyPeriod(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->orderByDesc('year')->orderByDesc('number')
        ->get()
        ->first(fn (Period $p) => $p->starts_on->isPast()) ?? Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->firstOrFail();
}

test('monthly financial report: pastor and month prefill, per-church totals calculate and submit', function () {
    $conference = $this->cuc();
    $district = $this->district('Makerere');
    [$churchA, $churchB] = app(CurrentConference::class)->within($conference->id, function () use ($district) {
        return [
            Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
            Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'organised']),
        ];
    });

    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'monthly_financial')->firstOrFail();
    $period = monthlyPeriod();

    $draft = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers);
    $draft->assertOk()->assertJsonPath('submission.status', 'draft');
    $id = $draft->json('submission.id');

    // Pastor name and month are checked before saving; churches come from the register.
    expect($draft->json('submission.answers.details.pastor_name'))->toBe($pastor->name)
        ->and($draft->json('submission.answers.details.month'))->toBe($period->label)
        ->and($draft->json("submission.answers.remittances.church_{$churchA->id}._church_name"))->toBe('Alpha Church')
        ->and($draft->json("submission.answers.remittances.church_{$churchB->id}._church_name"))->toBe('Beta Church');

    $answers = $draft->json('submission.answers');
    $answers['remittances']["church_{$churchA->id}"]['tithe'] = 1000;
    $answers['remittances']["church_{$churchA->id}"]['camp_off'] = 500;
    $answers['remittances']["church_{$churchB->id}"]['tithe'] = 250;

    $saved = $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], $headers);
    $saved->assertOk();
    expect((int) $saved->json("submission.answers.remittances.church_{$churchA->id}.total"))->toBe(1500)
        ->and((int) $saved->json("submission.answers.remittances.church_{$churchB->id}.total"))->toBe(250)
        ->and((int) $saved->json('submission.answers.remittances._totals.total'))->toBe(1750)
        // The read-only month auto value survives a full-replace save.
        ->and($saved->json('submission.answers.details.month'))->toBe($period->label);

    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertOk()->assertJsonPath('submission.status', 'submitted');

    $submission = Submission::withoutGlobalScope('conference')->findOrFail($id);
    expect($submission->metrics()->where('field_key', 'remittances.total')->count())->toBeGreaterThan(0);
});

test('monthly financial report: blank pastor blocks submission', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'monthly_financial')->firstOrFail();
    $period = monthlyPeriod();

    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');
    $answers = $this->getJson("/api/v1/submissions/{$id}", $headers)->json('submission.answers');
    $answers['details']['pastor_name'] = '';

    $this->putJson("/api/v1/submissions/{$id}", ['answers' => $answers], $headers)->assertOk();
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422)->assertJsonPath('error.code', 'incomplete_submission');
});

test('monthly financial report: a district with no churches in the register cannot submit', function () {
    // Kyanja (EKZ) has no churches seeded — the remittances table would be empty.
    $district = $this->district('Kyanja');
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'monthly_financial')->firstOrFail();
    $period = monthlyPeriod();

    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');

    // Pastor name and month are prefilled, so completeness alone would pass —
    // the require_church_rows guard must still block the submit.
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422)->assertJsonPath('error.code', 'check_failed');
});
