<?php

use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\User;
use App\Services\ReportingRules;
use App\Services\SubmissionService;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

// Pinned to a day before 2027 whatever the suite's date (TestCase::onDate). The monthly church grid (church_monthly is monthly until 2026), Q4 2026 under "monthlies first" and Q1 2027 after the switch.
beforeEach(fn () => $this->onDate(TestCase::BEFORE_2027));

/** Fresh headers for $user after resetting the memoised sanctum guard (test-app quirk). */
function drBe(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function drDistrict(int $churches = 2, int $skip = 0): District
{
    $district = District::withoutGlobalScope('conference')->orderBy('id')->skip($skip)->firstOrFail();
    app(CurrentConference::class)->within($district->conference_id, function () use ($district, $churches) {
        for ($n = 1; $n <= $churches; $n++) {
            Church::query()->create([
                'district_id' => $district->id,
                'name' => "Test Church {$district->id}-{$n}",
                'type' => 'organised',
            ]);
        }
    });

    return $district->fresh();
}

/** A monthly period whose window has opened — used for the church_monthly grid. */
function drMonthPeriod(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
        ->orderByDesc('year')->orderByDesc('number')
        ->get()
        ->first(fn (Period $p) => $p->starts_on->isPast())
        ?? Period::withoutGlobalScope('conference')->where('cycle', 'monthly')->firstOrFail();
}

function drMonthParam(Period $period): string
{
    return sprintf('%04d-%02d', $period->year, $period->number);
}

function drRowValues(): array
{
    return [
        'memberships' => 100, 'ss_membership' => 80,
        'tithe_ytd' => 500, 'offering_ytd' => 200, 'kireka_ytd' => 0,
        'camp_offering_ytd' => 0, 'camp_expense_ytd' => 0,
        'tithe_returners' => 40, 'offering_returners' => 30,
        'small_groups' => 5, 'baptisms_ytd' => 2,
    ];
}

test('pastor sees district overview and church grid for the current month', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $period = drMonthPeriod();
    $month = drMonthParam($period);

    $overview = $this->getJson("/api/v1/districts/{$district->id}/overview?month={$month}", drBe($pastor))
        ->assertOk()->json();

    expect($overview['district']['id'])->toBe($district->id)
        ->and($overview['church_count'])->toBe(Church::withoutGlobalScope('conference')->where('district_id', $district->id)->count())
        // One chip per month of the year up to the open month (all twelve for an earlier year).
        ->and($overview['months'])->toHaveCount($period->year === ConferenceClock::now()->year ? ConferenceClock::now()->month : 12)
        ->and($overview['month']['number'])->toBe($period->number);

    $grid = $this->getJson("/api/v1/districts/{$district->id}/church-grid?month={$month}", drBe($pastor))
        ->assertOk()->json();

    expect($grid['columns'])->toHaveCount(16)
        ->and($grid['churches'])->toHaveCount(Church::withoutGlobalScope('conference')->where('district_id', $district->id)->count())
        ->and($grid['churches'][0]['status'])->toBe('not_started')
        ->and($grid['can_fill'])->toBeTrue();
});

test('pastor fills a church row, grid totals update, submit gated until all filled', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $period = drMonthPeriod();
    $month = drMonthParam($period);
    $headers = drBe($pastor);
    $churches = Church::withoutGlobalScope('conference')->where('district_id', $district->id)->orderBy('name')->get();

    // Partial row → in_progress, not fillable as complete.
    $partial = $this->patchJson("/api/v1/districts/{$district->id}/churches/{$churches[0]->id}/monthly", [
        'month' => $month, 'values' => ['memberships' => 100],
    ], $headers)->assertOk()->json();
    expect($partial['row_status'])->toBe('in_progress');

    // Full row → filled.
    $this->patchJson("/api/v1/districts/{$district->id}/churches/{$churches[0]->id}/monthly", [
        'month' => $month, 'values' => drRowValues(), 'mark_filled' => true,
    ], $headers)->assertOk()->assertJsonPath('row_status', 'filled');

    // Submit while other churches are still not_started → blocked.
    $this->postJson("/api/v1/districts/{$district->id}/church-grid/submit", [
        'month' => $month, 'declaration' => true,
    ], $headers)->assertStatus(422);

    // Fill every remaining church, then submit.
    foreach ($churches->slice(1) as $church) {
        $this->patchJson("/api/v1/districts/{$district->id}/churches/{$church->id}/monthly", [
            'month' => $month, 'values' => drRowValues(), 'mark_filled' => true,
        ], $headers)->assertOk();
    }

    $this->postJson("/api/v1/districts/{$district->id}/church-grid/submit", [
        'month' => $month,
    ], $headers)->assertStatus(422); // declaration is required

    $this->postJson("/api/v1/districts/{$district->id}/church-grid/submit", [
        'month' => $month, 'declaration' => true,
    ], $headers)->assertOk()->assertJsonPath('status', 'submitted');

    $submission = Submission::withoutGlobalScope('conference')->latest()->first();
    expect($submission->reference_no)->not->toBeNull();
});

test('pastor cannot open another district or fill a church outside it', function () {
    $district = drDistrict();
    $other = drDistrict(1, 1);
    $pastor = $this->makeUser('district_pastor', $district);
    $month = drMonthParam(drMonthPeriod());

    $this->getJson("/api/v1/districts/{$other->id}/overview?month={$month}", drBe($pastor))->assertForbidden();

    $foreignChurch = Church::withoutGlobalScope('conference')->where('district_id', $other->id)->firstOrFail();
    $this->patchJson("/api/v1/districts/{$district->id}/churches/{$foreignChurch->id}/monthly", [
        'month' => $month, 'values' => drRowValues(),
    ], drBe($pastor))->assertNotFound(); // church doesn't belong to that district
});

test('row checks reject returners above memberships', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $month = drMonthParam(drMonthPeriod());
    $church = Church::withoutGlobalScope('conference')->where('district_id', $district->id)->firstOrFail();

    $this->patchJson("/api/v1/districts/{$district->id}/churches/{$church->id}/monthly", [
        'month' => $month,
        'values' => array_merge(drRowValues(), ['tithe_returners' => 500]), // > memberships
        'mark_filled' => true,
    ], drBe($pastor))->assertStatus(422);
});

test('quarter endpoint blocks forms until the quarter months are submitted or waived', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $conference = $this->cuc();

    $quarter = drLegacyQuarter();
    $year = $quarter->year;
    $q = $quarter->number;

    $data = $this->getJson("/api/v1/districts/{$district->id}/quarter?year={$year}&quarter={$q}", drBe($pastor))
        ->assertOk()->json();

    expect($data['missing_months'])->not->toBeEmpty()
        ->and(collect($data['forms'])->every(fn ($f) => $f['blocked'] === true))->toBeTrue();

    // Waiving the missing months unblocks the forms.
    $form = Form::withoutGlobalScope('conference')->where('key', 'church_monthly')->firstOrFail();
    app(CurrentConference::class)->within($conference->id, function () use ($data, $district, $form, $pastor) {
        foreach ($data['missing_months'] as $m) {
            PeriodWaiver::query()->create([
                'district_id' => $district->id, 'form_id' => $form->id, 'period_id' => $m['period_id'],
                'granted_by' => $pastor->id, 'granted_at' => now(), 'reason' => 'test',
            ]);
        }
    });

    $data = $this->getJson("/api/v1/districts/{$district->id}/quarter?year={$year}&quarter={$q}", drBe($pastor))
        ->assertOk()->json();
    expect(collect($data['forms'])->every(fn ($f) => $f['blocked'] === false))->toBeTrue();

    // From 2027 church_monthly is quarterly itself: no month blocks the quarter (D70).
    $next = drFirstQuarterlyQuarter();
    $data = $this->getJson("/api/v1/districts/{$district->id}/quarter?year={$next->year}&quarter={$next->number}", drBe($pastor))
        ->assertOk()->json();
    expect($data['missing_months'])->toBe([]);
});

test('the quarter tab reads the send_gate_monthly_forms policy, like the send gate (review S7)', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $quarter = drLegacyQuarter();
    $url = "/api/v1/districts/{$district->id}/quarter?year={$quarter->year}&quarter={$quarter->number}";
    expect($this->getJson($url, drBe($pastor))->assertOk()->json('missing_months'))->not->toBeEmpty();

    // The quarterly cycle stops waiting for monthly forms; one form still waits by its own policy.
    $stats = Form::withoutGlobalScope('conference')->where('key', 'secretary_stats_q')->firstOrFail();
    app(CurrentConference::class)->within($this->cuc()->id, function () use ($stats) {
        ReportingPolicy::query()->create(['scope' => 'cycle', 'cycle' => 'quarterly', 'key' => 'send_gate_monthly_forms',
            'value' => [], 'effective_from' => '2026-01-01']);
        ReportingPolicy::query()->create(['scope' => 'form', 'form_id' => $stats->id, 'key' => 'send_gate_monthly_forms',
            'value' => ['church_monthly'], 'effective_from' => '2026-01-01']);
    });
    app()->forgetInstance(ReportingRules::class);

    $data = $this->getJson($url, drBe($pastor))->assertOk()->json();
    $blocked = collect($data['forms'])->mapWithKeys(fn ($f) => [$f['form']['key'] => $f['blocked']]);
    expect($data['missing_months'])->toBe([])
        ->and($blocked['secretary_stats_q'])->toBeTrue()
        ->and($blocked->except('secretary_stats_q')->filter()->all())->toBe([]);
});

test('forms endpoint can return grouped, display-named metadata', function () {
    $pastor = $this->makeUser('district_pastor', drDistrict());

    $groups = $this->getJson('/api/v1/forms?grouped=1', drBe($pastor))->assertOk()->json('groups');
    $cycles = collect($groups)->pluck('cycle');
    expect($cycles)->toContain('monthly')->toContain('quarterly');

    $monthly = collect($groups)->firstWhere('cycle', 'monthly')['forms'];
    $churchMonthly = collect($monthly)->firstWhere('key', 'church_monthly');
    expect($churchMonthly['display_name'])->toBe("Monthly Church Statistics (President's Office)");
});

/** Complete sabbath-school answers (same fixture the pipeline tests use). */
function drSsComplete(): array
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

/**
 * Q4 2026: the last quarter under the "monthlies first" send rule while church_monthly is still
 * monthly (from 2027 it is quarterly, D70). The seeded grid version is backdated so the rule binds
 * (it binds only for quarters that open after the grid went live).
 */
function drLegacyQuarter(): Period
{
    $form = Form::withoutGlobalScope('conference')->where('key', 'church_monthly')->firstOrFail();
    FormVersion::withoutGlobalScope('conference')->where('form_id', $form->id)->orderBy('version')->limit(1)
        ->update(['published_at' => '2026-01-01 00:00:00']);

    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('year', 2026)->where('number', 4)->firstOrFail();
}

/** Q1 2027, the first quarter after church_monthly became quarterly. */
function drFirstQuarterlyQuarter(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('year', 2027)->where('number', 1)->firstOrFail();
}

test('quarterly submit is blocked by missing months until they are submitted or waived', function () {
    $district = drDistrict();
    $pastor = $this->makeUser('district_pastor', $district);
    $quarter = drLegacyQuarter();
    $form = Form::withoutGlobalScope('conference')->where('key', 'sabbath_school_q')->firstOrFail();
    $conference = $this->cuc();

    $submission = app(CurrentConference::class)->within($conference->id, function () use ($pastor, $form, $quarter) {
        $sub = SubmissionService::draft($pastor, $form, $quarter);
        $sub->answers = drSsComplete();
        $sub->save();

        return $sub;
    });

    // Missing all three months → hard block at submit.
    $response = $this->postJson("/api/v1/submissions/{$submission->id}/submit", [], drBe($pastor));
    if ($response->status() !== 422) {
        throw new Exception('expected 422, got '.$response->status().': '.substr($response->getContent(), 0, 500));
    }
    expect($response->json('error.code'))->toBe('missing_monthly_reports');

    // Waivers for the quarter's months unblock it.
    $monthly = Form::withoutGlobalScope('conference')->where('key', 'church_monthly')->firstOrFail();
    app(CurrentConference::class)->within($conference->id, function () use ($quarter, $district, $monthly, $pastor) {
        $firstMonth = ($quarter->number - 1) * 3 + 1;
        $periods = Period::withoutGlobalScope('conference')->where('cycle', 'monthly')
            ->where('year', $quarter->year)->whereBetween('number', [$firstMonth, $firstMonth + 2])->get();
        foreach ($periods as $p) {
            PeriodWaiver::query()->create([
                'district_id' => $district->id, 'form_id' => $monthly->id, 'period_id' => $p->id,
                'granted_by' => $pastor->id, 'granted_at' => now(), 'reason' => 'no churches active',
            ]);
        }
    });

    $this->postJson("/api/v1/submissions/{$submission->id}/submit", [], drBe($pastor))
        ->assertOk();
});
