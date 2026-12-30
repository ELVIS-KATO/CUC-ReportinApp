<?php

use App\Models\District;
use App\Models\DraftFieldEdit;
use App\Models\EditRequest;
use App\Models\Form;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;

/*
 * The Reports list (L176, L183, L184): filters by the month a period ends, by department and by a
 * list of statuses; `?year=` counts the matches per month over every page; each row carries the
 * period's dates, who may edit it now, its latest edit request, who sent it and who filled it.
 */

function p6lH(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p6lIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p6lPeriod(string $cycle, int $year, int $number): Period
{
    return Period::withoutGlobalScope('conference')->where('cycle', $cycle)->where('year', $year)->where('number', $number)->firstOrFail();
}

/** A report of the district with its status and send set directly. */
function p6lReport(string $formKey, Period $period, int $districtId, string $status, ?User $sender = null, array $extra = []): Submission
{
    return p6lIn(function () use ($formKey, $period, $districtId, $status, $sender, $extra) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $sent = $status !== 'draft';

        return Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $districtId, 'zone_id' => District::query()->findOrFail($districtId)->zone_id,
            'status' => $status, 'answers' => [],
            'submitted_by' => $sent ? $sender?->id : null, 'submitted_at' => $sent ? now()->subDays(3) : null,
            'reference_no' => $sent ? 'P6L-'.$form->id.'-'.$period->id : null,
            ...$extra,
        ]);
    });
}

function p6lEditRequest(Submission $submission, User $by, string $status, ?string $grantEndsAt = null): EditRequest
{
    return p6lIn(fn () => EditRequest::query()->create([
        'submission_id' => $submission->id, 'requested_by' => $by->id, 'reason' => 'A figure is wrong',
        'status' => $status, 'grant_ends_at' => $grantEndsAt, 'decided_at' => $status === 'pending' ? null : now(),
    ]));
}

/** @return list<int> the ids of the list for the query, sorted */
function p6lIds(User $user, string $query): array
{
    return collect(test()->getJson('/api/v1/submissions?'.$query, p6lH($user))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
}

function p6lSorted(array $ids): array
{
    return collect($ids)->sort()->values()->all();
}

test('the list filters by the month a period ends, by department and by a list of statuses, together (L176, L183)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $q3 = p6lPeriod('quarterly', 2026, 3);
    $sabbath = p6lReport('sabbath_school_q', $q3, $district->id, 'submitted', $pastor);
    $stats = p6lReport('secretary_stats_q', $q3, $district->id, 'returned', $pastor);
    $youth = p6lReport('youth_m', p6lPeriod('monthly', 2026, 10), $district->id, 'submitted', $pastor);
    $draft = p6lReport('youth_q', p6lPeriod('quarterly', 2026, 4), $district->id, 'draft');

    // A quarter sits under its last month.
    expect(p6lIds($pastor, 'month=2026-09'))->toBe(p6lSorted([$sabbath->id, $stats->id]))
        ->and(p6lIds($pastor, 'month=2026-10'))->toBe([$youth->id])
        ->and(p6lIds($pastor, 'month=2026-08'))->toBe([])
        // A department's forms; the officers' forms (an office or no unit).
        ->and(p6lIds($pastor, 'department=personal_ministry_amr_men'))->toBe([$sabbath->id])
        ->and(p6lIds($pastor, 'department=youth_chaplaincy_music'))->toBe(p6lSorted([$youth->id, $draft->id]))
        ->and(p6lIds($pastor, 'department=officers'))->toBe([$stats->id])
        // A list of statuses.
        ->and(p6lIds($pastor, 'status=submitted,returned'))->toBe(p6lSorted([$sabbath->id, $stats->id, $youth->id]))
        ->and(p6lIds($pastor, 'status=returned'))->toBe([$stats->id])
        // The filters combine.
        ->and(p6lIds($pastor, "status=submitted,returned&month=2026-09&district={$district->id}"))->toBe(p6lSorted([$sabbath->id, $stats->id]))
        ->and(p6lIds($pastor, 'status=submitted&department=officers'))->toBe([])
        ->and(p6lIds($pastor, 'status=submitted,draft&department=youth_chaplaincy_music&month=2026-12'))->toBe([$draft->id]);

    foreach (['month=2026-13', 'month=Sep', 'department=Youth-Music', 'status=submitted,sent', 'status=submitted,', 'status=missing', 'status=submitted,late'] as $bad) {
        $this->getJson('/api/v1/submissions?'.$bad, p6lH($pastor))->assertStatus(422);
    }
});

test('the year adds the count of each month over every page, and rows carry the period dates (L183)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    // 12 monthly and 16 quarterly reports in 2026 (28: two pages), one monthly in 2027.
    foreach (range(1, 12) as $month) {
        p6lReport('youth_m', p6lPeriod('monthly', 2026, $month), $district->id, 'submitted', $pastor);
    }
    foreach (['sabbath_school_q', 'youth_q', 'personal_ministries_q', 'secretary_stats_q'] as $key) {
        foreach (range(1, 4) as $quarter) {
            p6lReport($key, p6lPeriod('quarterly', 2026, $quarter), $district->id, $quarter === 2 ? 'returned' : 'submitted', $pastor);
        }
    }
    p6lReport('youth_m', p6lPeriod('monthly', 2027, 1), $district->id, 'submitted', $pastor);

    $res = $this->getJson('/api/v1/submissions?year=2026', p6lH($pastor))->assertOk();
    $expected = [1 => 1, 2 => 1, 3 => 5, 4 => 1, 5 => 1, 6 => 5, 7 => 1, 8 => 1, 9 => 5, 10 => 1, 11 => 1, 12 => 5];
    expect($res->json('meta.total'))->toBe(28)
        ->and($res->json('data'))->toHaveCount(25)
        ->and($res->json('meta.months'))->toBe($expected);

    // The same filters, except the month: the strip keeps every month while one is chosen.
    $june = $this->getJson('/api/v1/submissions?year=2026&month=2026-06', p6lH($pastor))->assertOk();
    expect($june->json('meta.total'))->toBe(5)
        ->and($june->json('meta.months'))->toBe($expected);
    $returned = $this->getJson('/api/v1/submissions?year=2026&status=returned', p6lH($pastor))->assertOk();
    expect($returned->json('meta.months'))->toBe([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 4, 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0, 12 => 0]);
    // No year, no counts.
    expect($this->getJson('/api/v1/submissions', p6lH($pastor))->assertOk()->json('meta'))->not->toHaveKey('months');

    $row = collect($this->getJson('/api/v1/submissions?year=2026&month=2026-09', p6lH($pastor))->json('data'))->firstWhere('form_key', 'sabbath_school_q');
    expect($row['period'])->toMatchArray(['label' => 'Q3 2026', 'starts_on' => '2026-07-01', 'ends_on' => '2026-09-30']);
});

test('rows say who may edit now, the latest edit request, who sent and who filled (L176, L184)', function () {
    $district = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $district);
    $associate = $this->makeUser('district_pastor', $district, 'associate_pastor');
    $officer = $this->makeUser('executive_secretary');
    $q3 = p6lPeriod('quarterly', 2026, 3);

    // Inside its edit window, filled by two people.
    $open = p6lReport('sabbath_school_q', $q3, $district->id, 'submitted', $associate, ['edit_window_ends_at' => now()->addHours(5)]);
    p6lIn(function () use ($open, $pastor, $associate) {
        foreach ([$pastor, $associate, $pastor] as $n => $user) {
            DraftFieldEdit::query()->create(['submission_id' => $open->id, 'field_path' => 'a.a'.($n + 1),
                'answers_version' => $n + 1, 'user_id' => $user->id, 'edited_at' => now()->subDays(4)]);
        }
    });
    // Window over: a live grant, a refused request, a grant that has ended.
    $granted = p6lReport('youth_q', $q3, $district->id, 'submitted', $pastor, ['edit_window_ends_at' => now()->subDay()]);
    p6lEditRequest($granted, $pastor, 'granted', now()->addHour()->toDateTimeString());
    $refused = p6lReport('personal_ministries_q', $q3, $district->id, 'submitted', $pastor, ['edit_window_ends_at' => now()->subDay()]);
    p6lEditRequest($refused, $pastor, 'refused');
    $ended = p6lReport('secretary_stats_q', $q3, $district->id, 'submitted', $pastor, ['edit_window_ends_at' => now()->subDay()]);
    p6lEditRequest($ended, $pastor, 'granted', now()->subHour()->toDateTimeString());
    $draft = p6lReport('youth_q', p6lPeriod('quarterly', 2026, 4), $district->id, 'draft');

    $rows = collect($this->getJson('/api/v1/submissions', p6lH($pastor))->assertOk()->json('data'))->keyBy('id');
    expect($rows[$open->id])->toMatchArray([
        'can' => ['edit' => true, 'request_edit' => false, 'fill' => false],
        'edit_request' => null,
        'filled_by' => [['id' => $pastor->id, 'name' => $pastor->name], ['id' => $associate->id, 'name' => $associate->name]],
    ])
        ->and($rows[$open->id]['sent']['by'])->toBe(['id' => $associate->id, 'name' => $associate->name])
        ->and($rows[$open->id]['sent']['at'])->not->toBeNull()
        ->and($rows[$open->id]['edit_window_ends_at'])->not->toBeNull()
        ->and($rows[$open->id]['department'])->toMatchArray(['key' => 'personal_ministry_amr_men', 'kind' => 'department']);
    // A live grant keeps editing open after the window (L184).
    expect($rows[$granted->id]['can'])->toBe(['edit' => true, 'request_edit' => false, 'fill' => false])
        ->and($rows[$granted->id]['edit_request'])->toMatchArray(['status' => 'granted'])
        ->and($rows[$granted->id]['edit_request']['grant_ends_at'])->not->toBeNull()
        ->and($rows[$granted->id]['edit_request']['requested_at'])->not->toBeNull();
    expect($rows[$refused->id]['can'])->toBe(['edit' => false, 'request_edit' => true, 'fill' => false])
        ->and($rows[$refused->id]['edit_request']['status'])->toBe('refused');
    expect($rows[$ended->id]['can'])->toBe(['edit' => false, 'request_edit' => true, 'fill' => false])
        ->and($rows[$ended->id]['edit_request']['status'])->toBe('granted');
    expect($rows[$draft->id])->toMatchArray(['can' => ['edit' => false, 'request_edit' => false, 'fill' => true], 'sent' => null, 'filled_by' => []]);

    // An officer reads the same rows but fills none of them; the grouped tree carries the same keys.
    $officerRows = collect($this->getJson("/api/v1/submissions?district={$district->id}", p6lH($officer))->assertOk()->json('data'))->keyBy('id');
    expect($officerRows[$open->id]['can'])->toBe(['edit' => false, 'request_edit' => false, 'fill' => false])
        ->and($officerRows[$open->id]['filled_by'])->toHaveCount(2);
    $tree = $this->getJson('/api/v1/submissions?grouped=1', p6lH($pastor))->assertOk()->json();
    $flat = [];
    $walk = function (array $nodes) use (&$walk, &$flat) {
        foreach ($nodes as $node) {
            foreach ($node['submissions'] ?? [] as $s) {
                $flat[$s['id']] = $s;
            }
            $walk($node['children'] ?? []);
        }
    };
    $walk($tree['groups']);
    expect($flat[$granted->id]['can']['edit'] ?? null)->toBeTrue()
        ->and($flat[$open->id]['filled_by'] ?? null)->toHaveCount(2);

    // The full report carries the edit request and the fillers too.
    $full = $this->getJson("/api/v1/submissions/{$granted->id}", p6lH($pastor))->assertOk()->json('submission');
    expect($full['edit_request']['status'])->toBe('granted')
        ->and($full['can']['edit'])->toBeTrue()
        ->and($full['filled_by'])->toBe([])
        ->and($full)->toHaveKey('church_rows');
});

test('the district filter takes one id or a comma list, and every id must be one the caller sees (L191)', function () {
    $makerere = $this->district('Makerere');
    $wakiso = $this->district('Wakiso');
    $masaka = $this->district('Masaka');
    $q3 = p6lPeriod('quarterly', 2026, 3);
    [$a, $b, $c] = array_map(fn (District $d) => p6lReport('sabbath_school_q', $q3, $d->id, 'submitted', null, ['reference_no' => "P6L-DL-{$d->id}"]),
        [$makerere, $wakiso, $masaka]);
    $pastor = $this->makeUser('district_pastor', $makerere);
    // CKZ holds Makerere and Wakiso; Masaka is outside it.
    $leader = $this->makeUser('zone_leader');
    $this->postToZone($leader, $makerere->zone_id);
    expect($wakiso->zone_id)->toBe($makerere->zone_id)->and($masaka->zone_id)->not->toBe($makerere->zone_id);
    $officer = $this->makeUser('executive_secretary');

    // The zone leader names one or both districts of the zone.
    expect(p6lIds($leader, "district={$makerere->id}"))->toBe([$a->id])
        ->and(p6lIds($leader, "district={$makerere->id},{$wakiso->id}"))->toBe(p6lSorted([$a->id, $b->id]))
        ->and(p6lIds($leader, "district={$wakiso->id},{$wakiso->id}"))->toBe([$b->id]);
    // One district outside the caller's view refuses the whole list (as F3).
    $this->getJson("/api/v1/submissions?district={$makerere->id},{$masaka->id}", p6lH($leader))->assertForbidden();
    $this->getJson("/api/v1/submissions?district={$masaka->id}", p6lH($leader))->assertForbidden();
    $this->getJson("/api/v1/submissions?grouped=1&district={$masaka->id}", p6lH($leader))->assertForbidden();
    expect(p6lIds($pastor, "district={$makerere->id}"))->toBe([$a->id]);
    $this->getJson("/api/v1/submissions?district={$makerere->id},{$wakiso->id}", p6lH($pastor))->assertForbidden();

    // An officer sees every district and names any of them; the grouped tree follows the same list.
    expect(p6lIds($officer, "district={$makerere->id},{$masaka->id}"))->toBe(p6lSorted([$a->id, $c->id]))
        ->and(p6lIds($officer, "district={$makerere->id},{$wakiso->id},{$masaka->id}&form=sabbath_school_q"))->toBe(p6lSorted([$a->id, $b->id, $c->id]));
    $tree = $this->getJson("/api/v1/submissions?grouped=1&district={$wakiso->id},{$masaka->id}&form=sabbath_school_q&period={$q3->id}", p6lH($officer))
        ->assertOk()->json('groups');
    $districts = [];
    $walk = function (array $nodes) use (&$walk, &$districts) {
        foreach ($nodes as $node) {
            if (str_starts_with((string) ($node['key'] ?? ''), 'district:')) {
                $districts[] = (int) substr($node['key'], strlen('district:'));
            }
            $walk($node['children'] ?? []);
        }
    };
    $walk($tree);
    expect(p6lSorted($districts))->toBe(p6lSorted([$wakiso->id, $masaka->id]));

    foreach (['district=1,', 'district=,1', 'district=abc', 'district=1;2', 'district=-1'] as $bad) {
        $this->getJson('/api/v1/submissions?'.$bad, p6lH($officer))->assertStatus(422);
    }
});
