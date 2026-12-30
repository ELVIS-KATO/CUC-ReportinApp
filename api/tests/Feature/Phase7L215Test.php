<?php

use App\Models\AppNotification;
use App\Models\Backup;
use App\Models\Conference;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Metric;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\Forms\FormChecks;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use App\Support\ReportingStart;
use App\Support\Settings\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
 * L215, after the follow-up API review: a display name lists one form only today and later (both
 * ways, after NFC); reporting has a start date (`reporting.starts_on`): a period that ends before
 * it is not expected on the Home, the roster across forms, the district screens or My Forms and
 * gets no reminder or overdue notice; the department Home's zone filter; the backup reminder per
 * conference.
 */

function p7wIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p7wAs(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

/** Set (or clear, with null) the conference's reporting start date. */
function p7wStart(?string $on): void
{
    Settings::instance()->write(test()->cuc()->id, 'reporting.starts_on', $on);
}

function p7wDirector(string $unit = 'youth_chaplaincy_music'): User
{
    $user = test()->makeUser('departmental_director');
    test()->postToUnit($user, $unit);

    return $user;
}

/** The period of the cycle that started $back periods before the current one. */
function p7wPeriod(string $cycle, int $back = 0): Period
{
    return p7wIn(fn () => Period::query()->where('cycle', $cycle)->where('starts_on', '<=', ConferenceClock::today())
        ->orderByDesc('starts_on')->skip($back)->firstOrFail());
}

/** A report of the form for the district (`field@row` => value metrics). */
function p7wReport(string $formKey, Period $period, District $district, array $metrics = [], string $status = 'submitted'): Submission
{
    return p7wIn(function () use ($formKey, $period, $district, $metrics, $status) {
        $form = Form::query()->where('key', $formKey)->firstOrFail();
        $submission = Submission::query()->create([
            'form_id' => $form->id, 'form_version_id' => $form->current_version_id, 'period_id' => $period->id,
            'subject_type' => 'district', 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'status' => $status, 'is_late' => false, 'answers' => [], 'submitted_at' => $status === 'draft' ? null : now(),
            'reference_no' => $status === 'draft' ? null : "P7W-{$form->id}-{$period->id}-{$district->id}",
        ]);
        foreach ($metrics as $key => $value) {
            [$field, $row] = explode('@', $key) + [1 => null];
            Metric::query()->create(['submission_id' => $submission->id, 'form_id' => $form->id, 'period_id' => $period->id,
                'district_id' => $district->id, 'zone_id' => $district->zone_id, 'field_key' => $field, 'row_key' => $row, 'value_num' => $value]);
        }

        return $submission;
    });
}

/* ---------------------------------------------------------------------------------------------
 * L215.1: display_name_taken
 * ------------------------------------------------------------------------------------------- */

test('a display name another form will list under later, or lists under today, is refused (L215.1)', function () {
    $this->onDate(TestCase::BEFORE_2027); // church_monthly's version 2 applies from 2027-01-01
    $admin = $this->makeUser('it_admin');
    $definition = $this->getJson('/api/v1/design/forms/youth_m', p7wAs($admin))->assertOk()->json('published.definition');
    $save = fn (array $changes) => $this->putJson('/api/v1/design/forms/youth_m/draft', ['definition' => $changes + $definition], p7wAs($admin));

    // Version 2's name, before it applies; version 1's, today's; whatever the case and spacing.
    foreach (["Quarterly Church Statistics (President's Office)", "  monthly church  STATISTICS (president's office) "] as $name) {
        $save(['display_name' => $name])->assertStatus(422)->assertJsonPath('error.code', 'display_name_taken')
            ->assertJsonPath('error.details.field', 'display_name')->assertJsonPath('error.details.form_key', 'church_monthly');
    }
    expect(p7wIn(fn () => Form::query()->where('key', 'youth_m')->value('display_name')))->toBe('Youth Ministries Monthly Report');

    // Both ways: no display name, and the title is another form's listing name.
    $untitled = ['display_name' => null];
    $save($untitled + ['title' => ['en' => 'Youth Ministries Quarterly Report', 'lg' => null]])->assertStatus(422)
        ->assertJsonPath('error.code', 'display_name_taken')->assertJsonPath('error.details.field', 'title')->assertJsonPath('error.details.form_key', 'youth_q');
    $save($untitled + ['title' => ['en' => 'monthly  financial report', 'lg' => null]])->assertStatus(422)
        ->assertJsonPath('error.details.field', 'title')->assertJsonPath('error.details.form_key', 'monthly_financial');
    // A display name of its own lets the same title save; a title nobody lists under saves without one.
    $save(['display_name' => 'Youth Monthly L215', 'title' => ['en' => 'Monthly Financial Report', 'lg' => null]])->assertOk();
    $save($untitled)->assertOk();

    // An import whose title (with no display name) is another form's listing name: kept, with the warning.
    $file = $this->get('/api/v1/design/forms/monthly_financial/export', p7wAs($admin))->assertOk()->getContent();
    $import = $this->post('/api/v1/design/forms/import', [
        'mode' => 'new', 'key' => 'mf_l215', 'file' => UploadedFile::fake()->createWithContent('mf.cucform.json', $file),
    ], p7wAs($admin))->assertCreated()->json();
    expect($import['warnings'])->toContain(['code' => 'display_name_taken', 'key' => 'monthly_financial']);
});

test('a version in review holds its name, a draft does not; names compare after NFC (L215.1)', function () {
    $admin = $this->makeUser('it_admin');
    $youthQ = $this->getJson('/api/v1/design/forms/youth_q', p7wAs($admin))->assertOk()->json('published.definition');
    $youthM = $this->getJson('/api/v1/design/forms/youth_m', p7wAs($admin))->assertOk()->json('published.definition');
    $saveQ = fn (string $name) => $this->putJson('/api/v1/design/forms/youth_q/draft', ['definition' => ['display_name' => $name] + $youthQ], p7wAs($admin));
    $saveM = fn (string $name) => $this->putJson('/api/v1/design/forms/youth_m/draft', ['definition' => ['display_name' => $name] + $youthM], p7wAs($admin));

    // youth_q's draft only: the name is not held yet.
    $saveQ('Draft Only L215')->assertOk();
    $saveM('Draft Only L215')->assertOk();

    // In review, precomposed "é" (U+00E9): youth_m may not take it, even written decomposed (e + U+0301).
    $saveQ("Caf\u{00E9} Report")->assertOk();
    $this->postJson('/api/v1/design/forms/youth_q/submit-review', [], p7wAs($admin))->assertOk();
    $saveM("Cafe\u{0301} Report")->assertStatus(422)->assertJsonPath('error.code', 'display_name_taken')
        ->assertJsonPath('error.details.form_key', 'youth_q');
    $saveM('CAF'."\u{00C9}".' report')->assertStatus(422);
    $saveM('Coffee Report')->assertOk();
});

test('the seeded forms pass the rule: no version lists under another form\'s name (L215.1)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $clashes = p7wIn(function () {
        $out = [];
        foreach (Form::query()->with('versions')->orderBy('key')->get() as $form) {
            foreach ($form->versions as $version) {
                $other = FormChecks::displayNameOwner(is_array($version->definition) ? $version->definition : [], $form);
                if ($other !== null) {
                    $out[] = "{$form->key} v{$version->version} lists as {$other->key}";
                }
            }
        }

        return $out;
    });
    $keys = p7wIn(fn () => Form::query()->whereNotNull('current_version_id')->pluck('key'));
    // The 14 paper forms and, since D97 (L342.4), the church's weekly report.
    expect($clashes)->toBe([])->and($keys)->toHaveCount(15);
});

/* ---------------------------------------------------------------------------------------------
 * L215.2: reporting.starts_on
 * ------------------------------------------------------------------------------------------- */

test('the reporting start date is a calendar setting: a date or null, applied at once (L215.2)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $admin = $this->makeUser('it_admin');
    $item = fn () => collect($this->getJson('/api/v1/admin/settings', p7wAs($admin))->assertOk()->json('groups'))
        ->firstWhere('key', 'calendar')['items'];
    $find = fn () => collect($item())->firstWhere('key', 'reporting.starts_on');
    expect($find())->toMatchArray(['type' => 'date', 'value' => null, 'default' => null, 'applies' => 'now']);

    $this->putJson('/api/v1/admin/settings', ['values' => ['reporting.starts_on' => '2026-11-01']], p7wAs($admin))->assertOk();
    expect($find()['value'])->toBe('2026-11-01')
        ->and(ReportingStart::on($this->cuc()->id))->toBe('2026-11-01');
    foreach (['2026-11-31', '01/11/2026', 'soon', 20261101] as $bad) {
        $this->putJson('/api/v1/admin/settings', ['values' => ['reporting.starts_on' => $bad]], p7wAs($admin))
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    }

    // The rule: a period that ends before the date is not expected; one that ends on it is.
    $october = p7wPeriod('monthly', 1);
    $november = p7wPeriod('monthly');
    expect($october->ends_on->toDateString())->toBe('2026-10-31')
        ->and(ReportingStart::expects($october))->toBeFalse()
        ->and(ReportingStart::expects($november))->toBeTrue();
    p7wStart('2026-10-31');
    expect(ReportingStart::expects($october))->toBeTrue();

    // Cleared: every period is expected again.
    $this->putJson('/api/v1/admin/settings', ['values' => ['reporting.starts_on' => null]], p7wAs($admin))->assertOk();
    expect($find()['value'])->toBeNull()->and(ReportingStart::on($this->cuc()->id))->toBeNull()
        ->and(ReportingStart::expects($october))->toBeTrue();
});

test('the department Home: a month before reporting started counts only its sent reports (L215.2)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $youth = p7wDirector();
    $october = p7wPeriod('monthly', 1);
    p7wReport('youth_m', $october, $this->district('Makerere'));
    $status = fn () => $this->getJson('/api/v1/dashboard', p7wAs($youth))->assertOk()->json('submission_status');
    $row = fn (array $s) => collect($s['by_form'])->firstWhere('form_key', 'youth_m');

    $without = $status();
    $before = $row($without);
    expect($before['expected'] % 3)->toBe(0); // October, November and December, every district
    $districts = intdiv($before['expected'], 3);
    expect($before['on_time'] + $before['late'])->toBe(1);

    p7wStart('2026-11-01');
    $with = $status();
    $after = $row($with);
    // October: Makerere's sent report only; November and December: every district, not due yet.
    expect($after['expected'])->toBe(2 * $districts + 1)
        ->and($after['on_time'] + $after['late'])->toBe(1)
        ->and($after['missing'])->toBe(0)
        ->and($after['not_due'])->toBe(2 * $districts)
        ->and($with['missing'])->toBe(0)
        ->and($without['missing'])->toBeGreaterThanOrEqual($with['missing'])
        ->and($with['expected'])->toBe($with['on_time'] + $with['late'] + $with['missing'] + $with['not_due'])
        ->and(collect($with['by_zone'])->sum('expected'))->toBe($with['expected']);
});

test('the conference Home: a quarter before reporting started counts only its sent reports (L215.2)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $officer = $this->makeUser('executive_secretary');
    $q3 = p7wPeriod('quarterly', 1);
    p7wReport('secretary_stats_q', $q3, $this->district('Makerere'));
    $past = fn () => $this->getJson("/api/v1/dashboard?period={$q3->id}", p7wAs($officer))->assertOk()->json('submission_status');

    $without = $past();
    expect($without['on_time'])->toBe(1)->and($without['missing'])->toBe($without['expected'] - 1)
        ->and($without['expected'])->toBeGreaterThan(1);
    p7wStart('2026-10-01');
    $with = $past();
    expect($with)->toMatchArray(['expected' => 1, 'on_time' => 1, 'late' => 0, 'missing' => 0, 'not_due' => 0])
        ->and(collect($with['by_zone'])->sum('expected'))->toBe(1)
        ->and(collect($with['by_zone'])->sum('missing'))->toBe(0);

    // Today's periods, before a start date still to come: nothing owed in the summaries or per district.
    p7wStart(null);
    // Phase 8 (L223.5): the districts list is the zone view's only.
    $zoneLeader = $this->makeUser('zone_leader');
    $this->postToZone($zoneLeader, $this->district('Makerere')->zone_id);
    $now = $this->getJson('/api/v1/dashboard', p7wAs($officer))->assertOk()->json();
    expect(collect($now['period_summaries'])->contains(fn ($r) => $r['expected'] > $r['submitted']))->toBeTrue()
        ->and(collect($this->getJson('/api/v1/dashboard', p7wAs($zoneLeader))->assertOk()->json('districts'))->sum('expected'))->toBeGreaterThan(0);
    p7wStart('2027-01-01');
    $later = $this->getJson('/api/v1/dashboard', p7wAs($officer))->assertOk()->json();
    expect(collect($later['period_summaries'])->every(fn ($r) => $r['expected'] === $r['submitted'] && $r['overdue'] === 0))->toBeTrue()
        ->and(collect($this->getJson('/api/v1/dashboard', p7wAs($zoneLeader))->assertOk()->json('districts'))->every(fn ($d) => $d['expected'] === $d['submitted'] && $d['overdue'] === 0))->toBeTrue()
        ->and($later['submission_status']['expected'])->toBe($later['submission_status']['on_time'] + $later['submission_status']['late']);
});

test('the roster across forms and the district screens leave out what was not expected (L215.2)', function () {
    $this->onDate(TestCase::BEFORE_2027);
    $youth = p7wDirector();
    $makerere = $this->district('Makerere');
    $october = p7wPeriod('monthly', 1);
    $sent = p7wReport('youth_m', $october, $makerere);
    $roster = fn () => $this->getJson('/api/v1/submissions/roster?unit=mine&month=2026-10', p7wAs($youth))->assertOk()->json();

    $without = $roster()['totals'];
    expect($without['expected'])->toBeGreaterThan(1)->and($without['sent'] + $without['late'])->toBe(1);
    p7wStart('2026-11-01');
    $with = $roster();
    expect($with['totals'])->toBe(['expected' => 1, 'sent' => 1, 'late' => 0, 'not_submitted' => 0, 'not_due' => 0, 'waived' => 0, 'returned' => 0]);
    $entries = collect($with['zones'])->flatMap(fn ($z) => collect($z['districts'])->flatMap(fn ($d) => $d['forms']));
    expect($entries)->toHaveCount(1)->and($entries->first()['submission_id'])->toBe($sent->id);

    // The district list's month: rows as before, nothing missing.
    p7wStart(null);
    $officer = $this->makeUser('executive_secretary');
    $list = fn () => $this->getJson('/api/v1/reports/districts?month=2026-10', p7wAs($officer))->assertOk()->json();
    $open = $list();
    expect($open['summary']['missing'])->toBeGreaterThan(0);
    p7wStart('2026-11-01');
    $closed = $list();
    expect($closed['summary']['missing'])->toBe(0)->and($closed['districts'])->toBe($open['districts']);

    // The quarter tab: no form owed and no month missing for a quarter before reporting started.
    p7wStart(null);
    p7wIn(fn () => FormVersion::query()->where('form_id', Form::query()->where('key', 'church_monthly')->value('id'))
        ->whereNotNull('published_at')->update(['published_at' => '2025-12-01 08:00:00']));
    $pastor = $this->makeUser('district_pastor', $makerere);
    $quarter = fn () => $this->getJson("/api/v1/districts/{$makerere->id}/quarter?year=2026&quarter=3", p7wAs($pastor))->assertOk()->json();
    $q3 = $quarter();
    expect($q3['total'])->toBeGreaterThan(0)->and(collect($q3['missing_months'])->pluck('month')->all())->toBe([7, 8, 9]);
    p7wStart('2026-10-01');
    $q3 = $quarter();
    expect($q3['total'])->toBe(0)->and($q3['forms'])->toBe([])->and($q3['missing_months'])->toBe([]);
});

test('My Forms owes nothing that ended before reporting started; a draft still shows (L215.2)', function () {
    $this->onDate(TestCase::BEFORE_2027); // Q4 2026 is current, Q1 to Q3 earlier
    $makerere = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $makerere);
    p7wIn(fn () => Posting::query()->where('user_id', $pastor->id)->update(['starts_on' => '2025-06-01']));
    [$q1, $q2, $q3, $q4] = array_map(fn (int $n) => p7wIn(fn () => Period::query()->where('cycle', 'quarterly')->where('year', 2026)->where('number', $n)->firstOrFail()), [1, 2, 3, 4]);
    $items = fn () => collect($this->getJson('/api/v1/my/forms', p7wAs($pastor))->assertOk()->json('data'))->where('form.key', 'youth_q')->pluck('period.id')->all();
    $due = fn () => collect($this->getJson('/api/v1/me/summary', p7wAs($pastor))->assertOk()->json('tiles'))->firstWhere('key', 'reports_due')['value'];

    // L201: youth_q has always applied, so every unsent quarter since the posting started is owed.
    expect($items())->toBe([$q4->id, $q3->id, $q2->id, $q1->id]);
    $dueBefore = $due();

    // The later of the posting start and the reporting start bounds.
    p7wStart('2026-07-01');
    expect($items())->toBe([$q4->id, $q3->id])->and($due())->toBeLessThan($dueBefore);
    // A report started for an earlier quarter still shows.
    $draft = p7wReport('youth_q', $q1, $makerere, status: 'draft');
    expect($items())->toEqualCanonicalizing([$q4->id, $q3->id, $q1->id]);
    // L220.2: each item carries its report's answers_version, null with no report.
    p7wIn(fn () => Submission::query()->whereKey($draft->id)->update(['answers_version' => 4]));
    $byPeriod = collect($this->getJson('/api/v1/my/forms', p7wAs($pastor))->assertOk()->json('data'))->where('form.key', 'youth_q')->keyBy('period.id');
    expect($byPeriod[$q1->id]['submission_id'])->toBe($draft->id)
        ->and($byPeriod[$q1->id]['answers_version'])->toBe(4)
        ->and($byPeriod[$q4->id]['submission_id'])->toBeNull()
        ->and($byPeriod[$q4->id])->toHaveKey('answers_version')
        ->and($byPeriod[$q4->id]['answers_version'])->toBeNull();
    // The current period is listed whatever the date.
    p7wStart('2027-01-01');
    expect($items())->toEqualCanonicalizing([$q4->id, $q1->id]);
});

test('no reminder and no overdue notice for a period before reporting started (L215.2)', function () {
    $makerere = $this->district('Makerere');
    $pastor = $this->makeUser('district_pastor', $makerere);
    $this->makeUser('executive_secretary');
    // A month that ended 10 days ago and was due 5 days ago: the post-deadline reminder and the overdue sweep fire.
    $period = p7wIn(function () {
        $due = ConferenceClock::now()->startOfDay()->subDays(5);

        return Period::query()->create([
            'cycle' => 'monthly', 'year' => 2099, 'number' => 9, 'label' => 'L215 month',
            'starts_on' => $due->copy()->subDays(40)->toDateString(), 'ends_on' => $due->copy()->subDays(5)->toDateString(), 'due_on' => $due->toDateString(),
        ]);
    });
    $form = p7wIn(fn () => Form::query()->where('key', 'district_monthly')->firstOrFail());
    $overdue = fn () => AppNotification::withoutGlobalScope('conference')->where('user_id', $pastor->id)->where('type', 'report_overdue')
        ->where('data->key', "overdue:{$form->key}:{$period->id}:district:{$makerere->id}")->count();
    $reminders = fn () => AppNotification::withoutGlobalScope('conference')->where('user_id', $pastor->id)->where('type', 'report_reminder')
        ->where('data->key', "autoremind:{$form->key}:{$period->id}:district:{$makerere->id}:".ConferenceClock::today())->count();

    p7wStart($period->ends_on->copy()->addDay()->toDateString());
    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $this->artisan('reports:notify-overdue')->assertSuccessful();
    expect($overdue())->toBe(0)->and($reminders())->toBe(0);
    // Nothing chased for any period that ended before the date.
    $start = ReportingStart::on($this->cuc()->id);
    $chased = AppNotification::withoutGlobalScope('conference')->whereIn('type', ['report_overdue', 'report_reminder'])->get()
        ->map(fn (AppNotification $n) => $n->data['period_id'] ?? null)->filter()->unique();
    expect(p7wIn(fn () => Period::query()->whereIn('id', $chased)->where('ends_on', '<', $start)->count()))->toBe(0);

    p7wStart(null);
    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $this->artisan('reports:notify-overdue')->assertSuccessful();
    expect($overdue())->toBe(1)->and($reminders())->toBe(1);
});

/* ---------------------------------------------------------------------------------------------
 * L215.3: the department Home's zone filter
 * ------------------------------------------------------------------------------------------- */

test('the department Home with ?zone: the cards add up the zone\'s listed districts only (L215.3)', function () {
    $admin = $this->makeUser('it_admin');
    $this->putJson('/api/v1/design/forms/youth_q/home-stats', ['stats' => [
        ['field_key' => 'a.a1', 'kind' => 'kpi', 'total' => 'sum', 'label' => ['en' => 'Clubs L215']],
        ['field_key' => 'a.a1', 'kind' => 'bars_district', 'total' => 'sum', 'label' => ['en' => 'Clubs by district L215']],
        ['field_key' => 'a.a1', 'kind' => 'bars_zone', 'total' => 'sum', 'label' => ['en' => 'Clubs by zone L215']],
    ]], p7wAs($admin))->assertOk();

    $makerere = $this->district('Makerere');
    $zone = p7wIn(fn () => Zone::query()->findOrFail($makerere->zone_id));
    $away = p7wIn(fn () => District::query()->where('zone_id', '!=', $zone->id)->whereNull('retired_on')->orderBy('name')->firstOrFail());
    $closed = p7wIn(fn () => District::query()->create(['zone_id' => $zone->id, 'name' => 'Closed L215', 'retired_on' => '2020-01-01']));
    StructureTimeline::forget();
    $q = p7wPeriod('quarterly');
    p7wReport('youth_q', $q, $makerere, ['a.a1' => 3]);
    p7wReport('youth_q', $q, $away, ['a.a1' => 5]);
    p7wReport('youth_q', $q, $closed, ['a.a1' => 7]);

    $youth = p7wDirector();
    $cards = fn (string $query) => collect($this->getJson('/api/v1/dashboard'.$query, p7wAs($youth))->assertOk()->json('home_stats'))->keyBy('label');

    // The whole conference: the listed districts (the closed one is not listed).
    expect($cards('')['Clubs L215']['value'])->toEqual(8.0);

    $inZone = $cards("?zone={$zone->id}");
    $districtNames = collect($inZone['Clubs by district L215']['by'])->pluck('name');
    expect($inZone['Clubs L215']['value'])->toEqual(3.0)
        ->and($districtNames)->toContain('Makerere')->not->toContain($away->name)->not->toContain('Closed L215')
        ->and(collect($inZone['Clubs by district L215']['by'])->firstWhere('name', 'Makerere')['value'])->toEqual(3.0)
        ->and(collect($inZone['Clubs by district L215']['by'])->sum('value'))->toEqual(3.0)
        ->and($inZone['Clubs by zone L215']['by'])->toHaveCount(1)
        ->and($inZone['Clubs by zone L215']['by'][0]['name'])->toBe($zone->name)
        ->and($inZone['Clubs by zone L215']['by'][0]['value'])->toEqual(3.0);
});

/* ---------------------------------------------------------------------------------------------
 * L215.4: the backup reminder per conference
 * ------------------------------------------------------------------------------------------- */

test('the backup reminder tells each conference\'s IT admins under their own conference, once a day each (L215.4)', function () {
    $admin = $this->makeUser('it_admin');
    $old = Backup::create(['conference_id' => $admin->conference_id, 'path' => 'backups/old-l215.sql.gz', 'size' => 1]);
    $old->created_at = now()->subDays(10);
    $old->save();

    $other = Conference::query()->create(['name' => 'Other Conference L215', 'slug' => 'other-l215']);
    DatabaseSeeder::seedRoles($other->id);
    $otherAdmin = User::factory()->create(['conference_id' => $other->id, 'status' => 'approved']);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($other->id);
    $otherAdmin->assignRole('it_admin');
    $registrar->setPermissionsTeamId(null);

    $sent = fn (User $user) => AppNotification::withoutGlobalScope('conference')->where('user_id', $user->id)->where('type', 'backup_reminder')->get();
    $this->artisan('backup:remind')->assertSuccessful();
    expect($sent($admin))->toHaveCount(1)->and($sent($admin)->first()->conference_id)->toBe($this->cuc()->id)
        ->and($sent($otherAdmin))->toHaveCount(1)->and($sent($otherAdmin)->first()->conference_id)->toBe($other->id);

    $this->artisan('backup:remind')->assertSuccessful(); // the same day: once per conference
    expect($sent($admin))->toHaveCount(1)->and($sent($otherAdmin))->toHaveCount(1);
});
