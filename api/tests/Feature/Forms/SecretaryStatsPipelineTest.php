<?php

use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Support\CurrentConference;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). Sends reports of the current quarter, which the 2026 send rule ("monthlies first") allows; from Q1 2027 a quarter is sent only after it ends.
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/**
 * The Secretary's Statistical Report is a church_table: rows are the district's
 * registered churches, column 6 is a server-side calculation, and next quarter's
 * "at beginning" (3c) is carried forward from the previous report's column 6.
 */

/** Two churches on the register of the given district. */
function seedChurches(District $district): array
{
    return app(CurrentConference::class)->within($district->conference_id, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'company']),
    ]);
}

/** One full stats row: 3c=100 beginning, +15 added, -5 dropped → 110 at end. */
function statsRow(int $beginning = 100, array $overrides = []): array
{
    return array_merge([
        '3a' => 40, '3b' => 38, '3c' => $beginning,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ], $overrides);
}

/** The two earliest quarterly periods (previous, current) of the seeded calendar. */
function twoQuarterlyPeriods(): array
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->orderBy('year')->orderBy('number')->limit(2)->get()->values()->all();
}

test('carry-forward, server recalculation and totals on the statistical report', function () {
    $district = $this->district('Makerere');
    [$alpha, $beta] = seedChurches($district);
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    [$q1, $q2] = twoQuarterlyPeriods();

    // ---- Q1: draft → rows exist for both churches; fill, submit.
    $draft1 = $this->postJson("/api/v1/forms/{$form->key}/periods/{$q1->id}/draft", [], $headers)->assertOk();
    $id1 = $draft1->json('submission.id');
    $rowA = 'church_'.$alpha->id;
    $rowB = 'church_'.$beta->id;
    expect($draft1->json("submission.answers.stats.{$rowA}._church_id"))->toBe($alpha->id)
        ->and($draft1->json("submission.answers.stats.{$rowB}._church_id"))->toBe($beta->id);

    $this->putJson("/api/v1/submissions/{$id1}", ['answers' => [
        'stats' => [
            $rowA => statsRow(100),
            $rowB => statsRow(200, ['4a' => 10]),   // 200 + (10+3+2+2) - 5 = 212
            '_totals' => ['6' => 9999],             // client-injected total — must be ignored
        ],
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();

    // Column 6 is computed server-side: A = 100+15-5 = 110, B = 200+17-5 = 212.
    $saved = Submission::withoutGlobalScope('conference')->findOrFail($id1);
    expect($saved->answers['stats'][$rowA]['6'])->toBe(110)
        ->and($saved->answers['stats'][$rowB]['6'])->toBe(212)
        ->and($saved->answers['stats']['_totals']['6'])->toBe(322)
        ->and($saved->answers['stats']['_totals']['3a'])->toBe(80);

    $this->postJson("/api/v1/submissions/{$id1}/submit", [], $headers)->assertOk();

    // ---- Q2: draft carries each church's column 6 forward into 3c.
    $draft2 = $this->postJson("/api/v1/forms/{$form->key}/periods/{$q2->id}/draft", [], $headers)->assertOk();
    $id2 = $draft2->json('submission.id');
    expect($draft2->json("submission.answers.stats.{$rowA}.3c"))->toBe(110)
        ->and($draft2->json("submission.answers.stats.{$rowB}.3c"))->toBe(212);

    // _meta.carry flags use dotted keys like "stats.church_5.3c" — read them off the model.
    $draftAnswers = Submission::withoutGlobalScope('conference')->findOrFail($id2)->answers;
    expect($draftAnswers['_meta']['carry']["stats.{$rowA}.3c"] ?? null)->toBeTrue()
        ->and($draftAnswers['_meta']['carry']["stats.{$rowB}.3c"] ?? null)->toBeTrue();

    // The _meta flags survive a save; injected calc cells are recomputed.
    $saved2 = $this->putJson("/api/v1/submissions/{$id2}", ['answers' => [
        'stats' => [
            $rowA => statsRow(110, ['6' => 999]),   // carried 3c=110; client '6' ignored → 120
            $rowB => statsRow(212),
        ],
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();
    expect($saved2->json("submission.answers.stats.{$rowA}.3c"))->toBe(110)
        ->and($saved2->json("submission.answers.stats.{$rowA}.6"))->toBe(120)
        ->and($saved2->json('submission.answers.stats._totals.6'))->toBe(120 + 222);

    $savedAnswers = Submission::withoutGlobalScope('conference')->findOrFail($id2)->answers;
    expect($savedAnswers['_meta']['carry']["stats.{$rowA}.3c"] ?? null)->toBeTrue();

    $this->postJson("/api/v1/submissions/{$id2}/submit", [], $headers)->assertOk();

    // Metrics: per-church cells plus the _totals row stats_metric() reads.
    $metrics = Submission::withoutGlobalScope('conference')->findOrFail($id2)->metrics;
    $totals = $metrics->first(fn ($m) => $m->field_key === 'stats.6' && $m->row_key === '_totals');
    $cell = $metrics->first(fn ($m) => $m->field_key === 'stats.6' && $m->church_id === $alpha->id);
    expect((float) $totals->value_num)->toBe(342.0)
        ->and((float) $cell->value_num)->toBe(120.0);
});

test('a negative value in a min:0 column blocks submission', function () {
    $district = $this->district('Wakiso');
    seedChurches($district);
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    [$q1] = twoQuarterlyPeriods();

    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$q1->id}/draft", [], $headers)->json('submission.id');
    $rows = [];
    foreach (Church::withoutGlobalScope('conference')->where('district_id', $district->id)->get() as $church) {
        $rows['church_'.$church->id] = statsRow(100);
    }
    $rows[array_key_first($rows)]['4a'] = -5; // baptisms cannot be negative

    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'stats' => $rows,
        'decl' => ['declaration' => true],
    ]], $headers)->assertOk();

    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422);
    expect($submit->json('error.code'))->toBe('check_failed');
});
