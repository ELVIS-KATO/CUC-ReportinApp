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
 * Engine gaps: blocks layout with scope switch (stewardship_q), derived
 * repeating rows and review panels (land_q).
 */
function titheSeedChurches(District $district): array
{
    return app(CurrentConference::class)->within($district->conference_id, fn () => [
        Church::query()->create(['district_id' => $district->id, 'name' => 'Alpha Church', 'type' => 'organised']),
        Church::query()->create(['district_id' => $district->id, 'name' => 'Beta Church', 'type' => 'company']),
    ]);
}

/** A complete stewardship block (every required head field, matrix cell and signatory). */
function stewardshipBlock(array $overrides = []): array
{
    $months = ['m1' => 1000, 'm2' => 1100, 'm3' => 900];
    $activityMonths = ['m1' => 1, 'm2' => 1, 'm3' => 1];

    return array_replace_recursive([
        'head' => [
            'total_membership' => 100,
            'tithe_participants' => 40,
            'offering_participants' => 55,
        ],
        'tithes' => [
            'tithe_returned' => $months,
            'offering_given' => ['m1' => 500, 'm2' => 600, 'm3' => 400],
        ],
        'activities' => [
            'wop' => $activityMonths, 'wop_attendance' => $activityMonths,
            'seminars' => $activityMonths, 'seminars_attendance' => $activityMonths,
            'visits' => $activityMonths, 'commitments' => $activityMonths,
            'standing_orders' => $activityMonths, 'app_letters' => $activityMonths,
            'sabbath' => $activityMonths,
        ],
        'questions' => ['strategic_plan' => true],
        'sign' => [
            'coordinator_name' => 'Coord A', 'district_leader_name' => 'Leader A',
            'treasurer_name' => 'Treasurer A', 'declaration' => true,
        ],
    ], $overrides);
}

function quarterlyPeriod(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->orderBy('year')->orderBy('number')->firstOrFail();
}

test('stewardship scope switch: per-church blocks and whole-district block', function () {
    $district = $this->district('Kampala A');
    [$alpha, $beta] = titheSeedChurches($district);
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'stewardship_q')->firstOrFail();
    $period = quarterlyPeriod();

    // Draft: one block per church plus the _district block; scope defaults to per_church.
    $draft = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->assertOk();
    $id = $draft->json('submission.id');
    $rowA = 'church_'.$alpha->id;
    $rowB = 'church_'.$beta->id;
    $answers = Submission::withoutGlobalScope('conference')->findOrFail($id)->answers;
    expect($answers['church'][$rowA]['_church_id'])->toBe($alpha->id)
        ->and($answers['church'][$rowB]['_church_id'])->toBe($beta->id)
        ->and($answers['church']['_district'])->toBeArray()
        ->and($answers['_meta']['scope'])->toBe('per_church');

    // Per-church scope requires EVERY church block complete — fill only one and it fails.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'church' => [$rowA => stewardshipBlock()],
    ]], $headers)->assertOk();
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422);
    expect($submit->json('error.code'))->toBe('incomplete_submission');

    // Fill the second church block (PUT replaces the answers payload wholesale) →
    // per-church submission succeeds, with per-church metrics.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'church' => [$rowA => stewardshipBlock(), $rowB => stewardshipBlock()],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers)->assertOk();

    $metrics = Submission::withoutGlobalScope('conference')->findOrFail($id)->metrics;
    $alphaMetric = $metrics->first(fn ($m) => $m->field_key === 'head.total_membership' && $m->row_key === (string) $rowA);
    expect($alphaMetric)->not->toBeNull()
        ->and($alphaMetric->church_id)->toBe($alpha->id)
        ->and((float) $alphaMetric->value_num)->toBe(100.0);
});

test('stewardship district scope ignores per-church blocks and runs block checks', function () {
    $district = $this->district('Kira Central');
    titheSeedChurches($district);
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'stewardship_q')->firstOrFail();
    $period = quarterlyPeriod();

    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');

    // District scope with a block check violation: participants above membership → error.
    $put = $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        '_meta' => ['scope' => 'district'],
        'church' => ['_district' => stewardshipBlock(['head' => ['tithe_participants' => 150]])],
    ]], $headers)->assertOk();
    $storedAnswers = Submission::withoutGlobalScope('conference')->findOrFail($id)->answers;
    expect($storedAnswers['_meta']['scope'] ?? 'MISSING')->toBe('district');
    $submit = $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers);
    $submit->assertStatus(422);
    expect($submit->json('error.code'))->toBe('check_failed');

    // Fixed block → submits; only the _district block produces metrics.
    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        '_meta' => ['scope' => 'district'],
        'church' => ['_district' => stewardshipBlock()],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers)->assertOk();

    $metrics = Submission::withoutGlobalScope('conference')->findOrFail($id)->metrics;
    expect($metrics->where('church_id', '!=', null))->toBeEmpty();
    expect($metrics->first(fn ($m) => $m->field_key === 'head.total_membership'))->not->toBeNull();
});

test('land_q derived rows, editable defaults and the review panel', function () {
    $district = $this->district('Luzira');
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    $form = Form::withoutGlobalScope('conference')->where('key', 'land_q')->firstOrFail();
    $period = quarterlyPeriod();

    $id = $this->postJson("/api/v1/forms/{$form->key}/periods/{$period->id}/draft", [], $headers)->json('submission.id');

    $this->putJson("/api/v1/submissions/{$id}", ['answers' => [
        'a' => [
            ['location' => 'Makindye', 'block' => 'B1', 'plot' => '10', 'registration' => 'Title', 'date_acquired' => '2020-01-15'],
            ['location' => 'Nateete', 'block' => 'B2', 'plot' => '11', 'registration' => 'Agreement', 'date_acquired' => '2021-03-01'],
        ],
        // Client tries to write the derived location — server must overwrite from A.
        'b' => [
            ['location' => 'FORGED', 'title_available' => true, 'survey_plan' => true, 'land_agreement' => true, 'boundaries_marked' => true],
            ['title_available' => false, 'survey_plan' => false, 'land_agreement' => true, 'boundaries_marked' => false, 'remarks' => 'Title in process'],
        ],
        'c' => [['location' => 'Nateete', 'issue' => 'Boundary dispute', 'action_taken' => 'Mediation', 'support_required' => 'Legal counsel']],
        'd' => [],
        'e' => [],
        'f' => ['f_surveyed' => 2],
        // Office-use panel: anything the pastor sends must be dropped.
        'g' => ['date_received' => '2026-01-01', 'reviewed_by' => 'Forged Officer'],
    ]], $headers)->assertOk();

    $saved = Submission::withoutGlobalScope('conference')->findOrFail($id)->answers;

    // B rows were re-derived from A — forged location replaced.
    expect($saved['b'][0]['location'])->toBe('Makindye')
        ->and($saved['b'][1]['location'])->toBe('Nateete')
        ->and($saved['b'][1]['remarks'])->toBe('Title in process');

    // Review panel is not in the fill payload at all.
    expect($saved['g'] ?? null)->toBeNull();

    // F defaults computed from the tables.
    expect($saved['f']['f_total'])->toBe(2)
        ->and($saved['f']['f_titles'])->toBe(1)
        ->and($saved['f']['f_disputes'])->toBe(1);

    // Consistent summary → submits clean.
    $this->postJson("/api/v1/submissions/{$id}/submit", [], $headers)->assertOk();
});

test('a submitted stats report prefills each stewardship church block membership', function () {
    $district = $this->district('Kanyanya');
    [$alpha] = titheSeedChurches($district);
    $pastor = $this->makeUser('district_pastor', $district);
    $headers = $this->tokenHeaders($pastor);
    [$q1, $q2] = Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->orderBy('year')->orderBy('number')->limit(2)->get()->values()->all();

    // Submit a Q1 stats report so each church has a column-6 membership.
    $statsForm = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    $statsId = $this->postJson("/api/v1/forms/{$statsForm->key}/periods/{$q1->id}/draft", [], $headers)->json('submission.id');
    $rows = [];
    foreach ([$alpha] as $church) {
        $rows['church_'.$church->id] = [
            '3a' => 40, '3b' => 38, '3c' => 100,
            '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
            '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
            '16a' => 41, '16b' => 42,
        ];
    }
    // Beta gets membership 200+15-5 = 210.
    $rows['church_'.Church::withoutGlobalScope('conference')->where('name', 'Beta Church')->first()->id] = [
        '3a' => 40, '3b' => 38, '3c' => 200,
        '4a' => 8, '4b' => 3, '4c' => 2, '4d' => 2,
        '5a' => 2, '5b' => 1, '5c' => 1, '5d' => 0, '5e' => 1,
        '16a' => 41, '16b' => 42,
    ];
    $this->putJson("/api/v1/submissions/{$statsId}", ['answers' => [
        'stats' => $rows, 'decl' => ['declaration' => true],
    ]], $headers)->assertOk();
    $this->postJson("/api/v1/submissions/{$statsId}/submit", [], $headers)->assertOk();

    // Draft Q2 stewardship: each church block's membership prefilled from column 6.
    $stForm = Form::withoutGlobalScope('conference')->where('key', 'stewardship_q')->firstOrFail();
    $draft = $this->postJson("/api/v1/forms/{$stForm->key}/periods/{$q2->id}/draft", [], $headers)->assertOk();
    $answers = $draft->json('submission.answers');
    expect($answers['church']['church_'.$alpha->id]['head']['total_membership'])->toBe(110);
});
