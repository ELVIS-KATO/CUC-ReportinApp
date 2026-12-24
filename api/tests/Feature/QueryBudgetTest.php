<?php

use App\Models\District;
use App\Models\Form;
use App\Models\Metric;
use App\Models\Period;
use App\Models\ReportingPolicy;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
 * Query budgets: the dashboard, My Forms, the profile summary and the reports list must not run a
 * query per form, period, district or zone. Each endpoint is measured, then more published forms
 * (with their own due rules), districts, reports and figures are added, and it is measured again:
 * the count must stay the same and within the budget.
 */

const QB_DASHBOARD_BUDGET = 26; // p4 B2: +1, the forms' published versions, read once so each period uses its own version's subject (L118)

const QB_LIST_BUDGET = 20;

/** A protected TestCase helper (makeUser, district, cuc) called from a plain function. */
function qbHelper(TestCase $t, string $method, mixed ...$args): mixed
{
    return (fn () => $this->{$method}(...$args))->call($t);
}

/** Queries one GET runs, as a fresh request would (no memo carried over from an earlier call). */
function qbQueries(TestCase $t, string $uri, User $user): int
{
    Auth::forgetGuards();
    app()->forgetInstance(ReportingRules::class);
    // Per-request memos start empty, as in production (one PHP process per request).
    app()->forgetInstance(StructureTimeline::class);
    $headers = qbHelper($t, 'tokenHeaders', $user);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $t->getJson($uri, $headers)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/** The latest started quarter, the period the dashboard opens on. */
function qbQuarter(): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', 'quarterly')
        ->where('starts_on', '<=', now()->toDateString())
        ->orderByDesc('year')->orderByDesc('number')->firstOrFail();
}

/**
 * $n more districts in $zone, and $n copies of the stats and youth forms (district level,
 * published, each with its own due-rule policy), every one with a submitted report from every new
 * district this quarter and membership figures.
 */
function qbAddLoad(TestCase $t, int $n, Zone $zone, string $tag): void
{
    $conferenceId = qbHelper($t, 'cuc')->id;
    app(CurrentConference::class)->within($conferenceId, function () use ($n, $zone, $tag) {
        $quarter = qbQuarter();
        $districts = collect(range(1, $n))->map(fn ($i) => District::query()->create([
            'zone_id' => $zone->id, 'name' => "QB {$tag} District {$i}",
        ]));
        $templates = Form::query()->whereIn('key', ['secretary_stats_q', 'youth_q'])->get();
        foreach ($templates as $template) {
            foreach (range(1, $n) as $i) {
                $form = Form::query()->create([
                    'key' => "qb_{$tag}_{$template->key}_{$i}", 'name' => "QB {$template->name} {$i}",
                    'department_id' => $template->department_id, 'cycle' => 'quarterly', 'subject_level' => 'district',
                    'status' => 'published', 'current_version_id' => $template->current_version_id,
                    'filler' => $template->filler, 'requires_sign_off' => false,
                ]);
                ReportingPolicy::query()->create([
                    'scope' => 'form', 'form_id' => $form->id, 'key' => 'due_rule',
                    'value' => ['type' => 'days_after_end', 'days' => 3 + $i], 'effective_from' => '2000-01-01',
                ]);
                foreach ($districts as $district) {
                    $submission = Submission::query()->create([
                        'form_id' => $form->id, 'form_version_id' => $template->current_version_id,
                        'period_id' => $quarter->id, 'subject_type' => 'district',
                        'district_id' => $district->id, 'zone_id' => $zone->id,
                        'status' => 'submitted', 'is_late' => $i % 2 === 0, 'submitted_at' => now(),
                        'reference_no' => "QB-{$tag}-{$form->id}-{$district->id}",
                    ]);
                    Metric::query()->create([
                        'submission_id' => $submission->id, 'form_id' => $form->id, 'period_id' => $quarter->id,
                        'district_id' => $district->id, 'zone_id' => $zone->id,
                        'field_key' => 'stats.6', 'row_key' => '_totals', 'value_num' => '10.0000',
                    ]);
                }
            }
        }
    });
}

/** The four dashboard roles of the brief: president, district pastor, departmental director, zone leader. */
function qbUsers(TestCase $t): array
{
    $district = qbHelper($t, 'district', 'Makerere');
    $zone = Zone::withoutGlobalScope('conference')->findOrFail($district->zone_id);

    $president = qbHelper($t, 'makeUser', 'president');
    $pastor = qbHelper($t, 'makeUser', 'district_pastor', $district);
    $director = qbHelper($t, 'makeUser', 'departmental_director');
    $t->postToUnit($director, 'youth_chaplaincy_music');
    $zoneLeader = qbHelper($t, 'makeUser', 'zone_leader');
    $t->postToZone($zoneLeader, $zone->id);

    return [$zone, ['president' => $president, 'district_pastor' => $pastor, 'departmental_director' => $director, 'zone_leader' => $zoneLeader]];
}

test('the dashboard runs a bounded number of queries for every role, whatever the number of forms and districts', function () {
    [$zone, $users] = qbUsers($this);
    qbAddLoad($this, 2, $zone, 'a');

    // The first call warms the process-wide caches (permission registrar and the like).
    collect($users)->each(fn (User $u) => qbQueries($this, '/api/v1/dashboard', $u));
    $before = collect($users)->map(fn (User $u) => qbQueries($this, '/api/v1/dashboard', $u));
    qbAddLoad($this, 4, $zone, 'b');
    $after = collect($users)->map(fn (User $u) => qbQueries($this, '/api/v1/dashboard', $u));

    foreach ($users as $role => $user) {
        expect($after[$role])->toBe($before[$role], "{$role}: dashboard queries grew with more forms and districts")
            ->and($after[$role])->toBeLessThanOrEqual(QB_DASHBOARD_BUDGET, "{$role}: dashboard over budget");
    }
});

test('My Forms, the profile summary and the reports list run no query per form or report', function () {
    [$zone, $users] = qbUsers($this);
    $pastor = $users['district_pastor'];
    $district = $this->district('Makerere');
    qbAddLoad($this, 1, $zone, 'a');
    $own = fn () => app(CurrentConference::class)->within($this->cuc()->id, function () use ($district, $zone) {
        // Reports from the pastor's own district for the new forms, so the lists have rows to show.
        $quarter = qbQuarter();
        Form::query()->where('key', 'like', 'qb_%')->get()->each(fn (Form $form) => Submission::query()->firstOrCreate(
            ['form_id' => $form->id, 'period_id' => $quarter->id, 'subject_type' => 'district', 'district_id' => $district->id],
            ['form_version_id' => $form->current_version_id, 'zone_id' => $zone->id, 'status' => 'draft',
                'reference_no' => "QB-own-{$form->id}"],
        ));
    });
    $own();

    $uris = ['/api/v1/my/forms', '/api/v1/my/forms?include_past=1', '/api/v1/me/summary', '/api/v1/submissions', '/api/v1/submissions?grouped=1'];
    collect($uris)->each(fn ($uri) => qbQueries($this, $uri, $pastor)); // warm-up, as above
    $before = collect($uris)->mapWithKeys(fn ($uri) => [$uri => qbQueries($this, $uri, $pastor)]);
    qbAddLoad($this, 3, $zone, 'b');
    $own();
    $after = collect($uris)->mapWithKeys(fn ($uri) => [$uri => qbQueries($this, $uri, $pastor)]);

    foreach ($uris as $uri) {
        expect($after[$uri])->toBe($before[$uri], "{$uri}: queries grew with more forms and reports")
            ->and($after[$uri])->toBeLessThanOrEqual(QB_LIST_BUDGET, "{$uri}: over budget");
    }
    $president = $users['president'];
    foreach (['/api/v1/submissions', '/api/v1/submissions?grouped=1', '/api/v1/me/summary'] as $uri) {
        expect(qbQueries($this, $uri, $president))->toBeLessThanOrEqual(QB_LIST_BUDGET, "president {$uri}: over budget");
    }
});

test('the dashboard and My Forms answer the same after the batching (figures, counts, due dates)', function () {
    [$zone, $users] = qbUsers($this);
    qbAddLoad($this, 2, $zone, 'a');
    $headers = fn (User $u) => tap($this->tokenHeaders($u), fn () => Auth::forgetGuards());

    $wide = $this->getJson('/api/v1/dashboard', $headers($users['president']))->assertOk();
    $summaries = collect($wide->json('period_summaries'))->keyBy('form_key');
    $quarter = qbQuarter();
    // Each copy has its own due rule (3 + i days after the end) and 2 reports, the even copy's late.
    expect($summaries['qb_a_secretary_stats_q_1']['submitted'])->toBe(2)
        ->and($summaries['qb_a_secretary_stats_q_1']['late'])->toBe(0)
        ->and($summaries['qb_a_secretary_stats_q_2']['late'])->toBe(2)
        ->and($summaries['qb_a_secretary_stats_q_1']['due_on'])->toBe($quarter->ends_on->copy()->addDays(4)->toDateString())
        ->and($summaries['qb_a_youth_q_2']['due_on'])->toBe($quarter->ends_on->copy()->addDays(5)->toDateString());
    $rows = collect($wide->json('districts'))->filter(fn ($d) => str_starts_with($d['name'], 'QB a District'));
    expect($rows)->toHaveCount(2)
        ->and($rows->every(fn ($d) => $d['submitted'] === 4))->toBeTrue();

    $director = $this->getJson('/api/v1/dashboard', $headers($users['departmental_director']))->assertOk();
    $byForm = collect($director->json('submission_status.by_form'))->keyBy('form_key');
    expect($director->json('role_view'))->toBe('department')
        ->and($byForm['qb_a_youth_q_1']['on_time'])->toBe(2)
        ->and($byForm['qb_a_youth_q_2']['late'])->toBe(2)
        ->and($byForm->keys()->filter(fn ($k) => str_starts_with($k, 'qb_a_secretary')))->toBeEmpty();

    $mine = $this->getJson('/api/v1/my/forms', $headers($users['district_pastor']))->assertOk();
    $item = collect($mine->json('data'))->firstWhere('form.key', 'qb_a_youth_q_1');
    expect($item['period']['id'])->toBe($quarter->id)
        ->and($item['period']['due_on'])->toBe($quarter->ends_on->copy()->addDays(4)->toDateString())
        ->and($item['display_status'])->toBe('not_started');
});
