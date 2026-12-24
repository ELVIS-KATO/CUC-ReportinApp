<?php

use App\Forms\Definition;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\ChurchPlacement;
use App\Models\Conference;
use App\Models\District;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\Export\AssembledWomens;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 2B review fixes (L81–L84 and the review of 54611d8): My Forms and the summary after a zone
 * move, renames against pending moves, the scheduler, all-or-nothing church updates, the import's
 * dry run, contact visibility, name checks in previews, data-driven church counts, import
 * performance, no new work on retired structure, and the flows the first round did not cover.
 * Every structure change goes through the endpoints or services the app and the IT admin use.
 */
function p2rH(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p2rIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

/** Pin "now" to the 10th of the current quarter's third month (noon in the conference), so this month starts after the quarter. */
function p2rPin(): void
{
    $quarterStart = CarbonImmutable::parse(ConferenceClock::today(test()->cuc()->id))->firstOfQuarter();
    test()->travelTo(CarbonImmutable::parse($quarterStart->addMonthsNoOverflow(2)->addDays(9)->toDateString().' 09:00:00', 'UTC'));
    StructureTimeline::forget();
}

function p2rToday(): CarbonImmutable
{
    return CarbonImmutable::parse(StructureTimeline::today(test()->cuc()->id));
}

function p2rMonth(int $offset = 0): Period
{
    $start = p2rToday()->startOfMonth()->addMonthsNoOverflow($offset)->toDateString();

    return Period::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)
        ->where('cycle', 'monthly')->whereDate('starts_on', $start)->firstOrFail();
}

function p2rStart(int $offset = 0): string
{
    return p2rMonth($offset)->starts_on->toDateString();
}

function p2rQuarter(): Period
{
    $today = p2rToday()->toDateString();

    return Period::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)->where('cycle', 'quarterly')
        ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->firstOrFail();
}

function p2rForm(string $key): Form
{
    return Form::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)->where('key', $key)->firstOrFail();
}

function p2rChurch(District $district, string $name, string $type = 'organised'): Church
{
    return p2rIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => $type]));
}

function p2rDraft(User $user, string $formKey, Period $period, ?int $churchId = null): Submission
{
    $submission = p2rIn(fn () => SubmissionService::draft($user->fresh(), p2rForm($formKey), $period, $churchId));

    return Submission::withoutGlobalScope('conference')->findOrFail($submission->id);
}

/** Mark a draft sent, as SubmissionService::submit leaves it (status and times). */
function p2rSend(Submission $submission): Submission
{
    Submission::withoutGlobalScope('conference')->whereKey($submission->id)
        ->update(['status' => 'submitted', 'submitted_at' => now(), 'first_submitted_at' => now()]);

    return Submission::withoutGlobalScope('conference')->findOrFail($submission->id);
}

function p2rOtherZone(int $zoneId): Zone
{
    return Zone::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)->whereKeyNot($zoneId)
        ->where('type', 'zone')->whereNull('retired_on')->orderBy('id')->firstOrFail();
}

function p2rAdmin(string $method, string $uri, array $body = []): TestResponse
{
    return test()->json($method, '/api/v1/'.ltrim($uri, '/'), $body, p2rH(test()->admin));
}

/** A new empty district through the console. */
function p2rNewDistrict(int $zoneId, string $name): District
{
    $id = p2rAdmin('POST', 'admin/structure/districts', ['zone_id' => $zoneId, 'name' => $name])->assertCreated()->json('district.id');

    return District::withoutGlobalScope('conference')->findOrFail($id);
}

function p2rNewZone(string $code, string $name): int
{
    return p2rAdmin('POST', 'admin/structure/zones', ['code' => $code, 'name' => $name, 'type' => 'zone'])->assertCreated()->json('zone.id');
}

/** A treasurer posted to the church by the IT admin (PostingService). */
function p2rTreasurer(Church $church): User
{
    $user = User::factory()->create(['conference_id' => test()->cuc()->id]);
    p2rAdmin('POST', 'admin/postings', [
        'user_id' => $user->id, 'post_type' => 'church', 'position' => 'church_treasurer',
        'church_id' => $church->id, 'acknowledge_warnings' => true,
    ])->assertCreated();

    return $user->fresh();
}

/** district_monthly re-levelled to a church-level treasury form (as a new version would). */
function p2rChurchLevelForm(): void
{
    $form = p2rForm('district_monthly');
    $form->forceFill(['subject_level' => 'church', 'filler' => 'treasury'])->save();
    FormVersion::withoutGlobalScope('conference')->where('form_id', $form->id)->update(['subject_level' => 'church']);
}

/** @return array<string, array<string, mixed>> "form key:period id" => My Forms item */
function p2rMyForms(User $user): array
{
    return collect(test()->getJson('/api/v1/my/forms', p2rH($user))->assertOk()->json('data'))
        ->mapWithKeys(fn ($i) => [$i['form']['key'].':'.$i['period']['id'] => $i])->all();
}

function p2rTile(User $user, string $key): mixed
{
    return collect(test()->getJson('/api/v1/me/summary', p2rH($user))->assertOk()->json('tiles'))->firstWhere('key', $key)['value'] ?? null;
}

/** A quarterly district form the pastor fills this quarter (from My Forms). */
function p2rQuarterlyKey(User $pastor, Period $quarter): string
{
    return collect(p2rMyForms($pastor))->first(fn ($i) => $i['form']['cycle'] === 'quarterly' && $i['period']['id'] === $quarter->id)['form']['key'];
}

function p2rCsv(array $rows): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'p2r');
    file_put_contents($tmp, "zone_code,district,church_name,type,active\n".implode("\n", array_map(fn ($r) => implode(',', $r), $rows)));

    return new UploadedFile($tmp, 'churches.csv', 'text/csv', null, true);
}

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->from = $this->district('Makerere');
    $this->to = $this->district('Masaka');
});

afterEach(function () {
    StructureTimeline::forget();
});

// ---- item 1: My Forms and the summary after a zone move -----------------------------------------

test('a district that moves zone keeps its current reports in My Forms and the summary; drafts follow from the date', function () {
    p2rPin();
    $district = $this->from;
    $zoneA = (int) $district->zone_id;
    $zoneB = p2rOtherZone($zoneA);
    $pastor = $this->makeUser('district_pastor', $district);
    $quarter = p2rQuarter();
    $month = p2rMonth();

    $quarterlyKey = p2rQuarterlyKey($pastor, $quarter);
    $sent = p2rSend(p2rDraft($pastor, $quarterlyKey, $quarter));
    $draft = p2rDraft($pastor, 'district_monthly', $month);
    $before = p2rMyForms($pastor);
    $dueBefore = p2rTile($pastor, 'reports_due');
    expect($before["{$quarterlyKey}:{$quarter->id}"]['submission_id'])->toBe($sent->id)
        ->and($before["district_monthly:{$month->id}"]['submission_id'])->toBe($draft->id);

    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => p2rStart()])
        ->assertOk()->assertJsonPath('applied', true);

    // The sent report keeps zone A; the month's draft (from the date) takes zone B.
    expect(Submission::withoutGlobalScope('conference')->find($sent->id)->zone_id)->toBe($zoneA)
        ->and(Submission::withoutGlobalScope('conference')->find($draft->id)->zone_id)->toBe($zoneB->id);

    $after = p2rMyForms($pastor);
    expect($after["{$quarterlyKey}:{$quarter->id}"]['submission_id'])->toBe($sent->id)
        ->and($after["{$quarterlyKey}:{$quarter->id}"]['display_status'])->toBe($before["{$quarterlyKey}:{$quarter->id}"]['display_status'])
        ->and($after["district_monthly:{$month->id}"]['submission_id'])->toBe($draft->id)
        ->and(p2rTile($pastor, 'reports_due'))->toBe($dueBefore);

    // Opening them again finds the same rows (by subject, whatever zone they were stored under).
    expect(p2rDraft($pastor, $quarterlyKey, $quarter)->id)->toBe($sent->id)
        ->and(p2rDraft($pastor, 'district_monthly', $month)->id)->toBe($draft->id);
});

test('a district move takes its churches\' own drafts to the new zone and is refused by a sent zone report of either zone', function () {
    p2rPin();
    $district = $this->from;
    $zoneA = (int) $district->zone_id;
    $zoneB = p2rOtherZone($zoneA);
    $quarter = p2rQuarter();
    $church = p2rChurch($district, 'P2R Zone Church');
    p2rChurchLevelForm();
    $treasurer = p2rTreasurer($church);
    $churchDraft = p2rDraft($treasurer, 'district_monthly', p2rMonth());
    expect($churchDraft->subject_type)->toBe('church')->and($churchDraft->zone_id)->toBe($zoneA);

    $leaderA = $this->makeUser('zone_leader');
    $this->postToZone($leaderA, $zoneA);
    $leaderB = $this->makeUser('zone_leader');
    $this->postToZone($leaderB, $zoneB->id);
    $zoneReportA = p2rSend(p2rDraft($leaderA, 'womens_ministries_q', $quarter));
    $zoneReportB = p2rSend(p2rDraft($leaderB, 'womens_ministries_q', $quarter));

    $preview = p2rAdmin('POST', "admin/structure/districts/{$district->id}/move/preview", ['zone_id' => $zoneB->id, 'from_date' => $quarter->starts_on->toDateString()])
        ->assertOk()->json();
    expect($preview['refusal'])->toBe('date_too_early')
        ->and(collect($preview['blocked_by'])->pluck('submission_id')->all())->toContain($zoneReportA->id, $zoneReportB->id);
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => $quarter->starts_on->toDateString()])
        ->assertStatus(422)->assertJsonPath('error.code', 'date_too_early');

    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => p2rStart()])->assertOk();
    expect(Submission::withoutGlobalScope('conference')->find($churchDraft->id)->zone_id)->toBe($zoneB->id)
        ->and(Submission::withoutGlobalScope('conference')->find($zoneReportA->id)->zone_id)->toBe($zoneA);
});

// ---- item 2: renames against pending moves, and the scheduler ----------------------------------

test('a rename is refused when a pending move would put two churches or districts with the same name together', function () {
    $church = p2rChurch($this->from, 'P2R Pending Church');
    p2rChurch($this->to, 'P2R Name In Masaka');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])
        ->assertOk()->assertJsonPath('applied', false);

    p2rAdmin('PUT', "admin/structure/churches/{$church->id}", ['name' => 'P2R Name In Masaka'])
        ->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');
    $secretary = $this->makeUser('executive_secretary');
    $this->putJson("/api/v1/churches/{$church->id}", ['name' => 'P2R Name In Masaka'], p2rH($secretary))
        ->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');
    expect($church->fresh()->name)->toBe('P2R Pending Church');

    $zoneB = p2rOtherZone((int) $this->from->zone_id);
    $taken = District::withoutGlobalScope('conference')->where('zone_id', $zoneB->id)->whereNull('retired_on')->orderBy('id')->firstOrFail();
    $mover = p2rNewDistrict((int) $this->from->zone_id, 'P2R Moving District');
    p2rAdmin('POST', "admin/structure/districts/{$mover->id}/move", ['zone_id' => $zoneB->id, 'from_date' => p2rStart(1)])->assertOk();
    p2rAdmin('PUT', "admin/structure/districts/{$mover->id}", ['name' => $taken->name])
        ->assertStatus(422)->assertJsonPath('error.code', 'district_name_taken');
    $this->putJson("/api/v1/districts/{$mover->id}", ['name' => $taken->name], p2rH($secretary))
        ->assertStatus(422)->assertJsonPath('error.code', 'district_name_taken');

    // Both moves then apply on their date.
    $this->travelTo(CarbonImmutable::parse(p2rStart(1).' 09:00:00', 'UTC'));
    StructureTimeline::forget();
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect($church->fresh()->district_id)->toBe($this->to->id)->and($mover->fresh()->zone_id)->toBe($zoneB->id);
});

test('apply-moves applies each move on its own, keeps going after one fails, and audits the placement\'s start', function () {
    $a = p2rChurch($this->from, 'P2R Apply A');
    $b = p2rChurch($this->from, 'P2R Apply B');
    foreach ([$a, $b] as $church) {
        p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])->assertOk();
    }
    $moveDate = p2rStart(1);
    // One save fails (a database error the run cannot foresee).
    $fail = true;
    Church::saving(function (Church $church) use ($a, &$fail) {
        if ($fail && $church->id === $a->id && $church->isDirty('district_id')) {
            throw new RuntimeException('simulated failure');
        }
    });

    // Three days after the date (missed runs): the audit says when the placement started.
    $this->travelTo(CarbonImmutable::parse($moveDate.' 09:00:00', 'UTC')->addDays(3));
    StructureTimeline::forget();
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect($a->fresh()->district_id)->toBe($this->from->id)
        ->and($b->fresh()->district_id)->toBe($this->to->id);
    $audit = AuditLog::query()->where('action', 'church.move_applied')->where('subject_id', (string) $b->id)->sole();
    expect($audit->meta['from_date'])->toBe($moveDate)
        ->and($audit->meta['before']['district_id'])->toBe($this->from->id)
        ->and($audit->meta['after']['district'])->toBe($this->to->name);

    // The next run applies the one that failed.
    $fail = false;
    StructureTimeline::forget();
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect($a->fresh()->district_id)->toBe($this->to->id)
        ->and(AuditLog::query()->where('action', 'church.move_applied')->where('subject_id', (string) $a->id)->count())->toBe(1);
});

test('the apply-moves command runs hourly (L84)', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'structure:apply-moves'));
    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 * * * *');
});

// ---- item 3: PUT /churches is all or nothing ---------------------------------------------------

test('PUT /churches saves nothing when the move it asks for is refused', function () {
    $church = p2rChurch($this->from, 'P2R Atomic Church');
    p2rChurch($this->to, 'P2R Atomic New Name');

    $this->putJson("/api/v1/churches/{$church->id}", ['name' => 'P2R Atomic New Name', 'district_id' => $this->to->id], p2rH($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');
    $fresh = $church->fresh();
    expect($fresh->name)->toBe('P2R Atomic Church')->and($fresh->district_id)->toBe($this->from->id)
        ->and(AuditLog::query()->where('action', 'church.update')->where('subject_id', (string) $church->id)->count())->toBe(0);
});

// ---- item 4: the import's dry run refuses what the commit refuses ------------------------------

test('the import dry run reports the rows the commit refuses, with their lines, and the commit skips them', function () {
    $zone = Zone::withoutGlobalScope('conference')->findOrFail($this->from->zone_id);
    $closing = p2rNewDistrict($zone->id, 'P2R Closing District');
    $old = p2rChurch($closing, 'P2R Closed Church');
    p2rAdmin('POST', "admin/structure/churches/{$old->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$closing->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    $rows = [
        [$zone->code, $this->from->name, 'P2R Import Fine', 'organised', '1'],
        [$zone->code, $closing->name, 'P2R Import New', 'organised', '1'],
        [$zone->code, $closing->name, 'P2R Closed Church', 'organised', '1'],
    ];

    $dry = $this->postJson('/api/v1/admin/churches/import', ['file' => p2rCsv($rows)], p2rH($this->admin))->assertOk()->json('rows');
    expect(collect($dry)->pluck('ok', 'line')->all())->toBe([2 => true, 3 => false, 4 => false])
        ->and($dry[1]['error_codes'])->toBe(['parent_retired'])->and($dry[2]['error_codes'])->toBe(['parent_retired'])
        ->and($dry[1]['errors'])->not->toBeEmpty();
    // A dry run changes nothing.
    expect(Church::withoutGlobalScope('conference')->where('name', 'P2R Import Fine')->exists())->toBeFalse();

    $commit = $this->postJson('/api/v1/admin/churches/import', ['file' => p2rCsv($rows), 'dry_run' => false], p2rH($this->admin))->assertOk()->json();
    expect($commit['stats'])->toBe(['created' => 1, 'updated' => 0, 'skipped' => 2])
        ->and(collect($commit['rows'])->pluck('ok', 'line')->all())->toBe([2 => true, 3 => false, 4 => false])
        ->and(Church::withoutGlobalScope('conference')->where('name', 'P2R Import New')->exists())->toBeFalse()
        ->and($old->fresh()->retired_on)->not->toBeNull();
});

// ---- L81: church contacts only for those who maintain or oversee the church --------------------

test('church contacts go to the IT admin, officers, the district\'s pastors and the church\'s treasurers only', function () {
    $church = p2rChurch($this->from, 'P2R Contact Church');
    p2rAdmin('PUT', "admin/structure/churches/{$church->id}", ['contact_name' => 'Elder P2R', 'contact_phone' => '0772 555111', 'contact_email' => 'elder@example.test', 'location' => 'Hill'])
        ->assertOk()->assertJsonPath('church.contact_name', 'Elder P2R');
    $elsewhere = p2rChurch($this->to, 'P2R Other Church');

    $row = fn (User $user) => collect($this->getJson("/api/v1/churches?district={$this->from->id}", p2rH($user))->assertOk()->json('data'))->firstWhere('id', $church->id);
    $sees = [
        $this->makeUser('executive_secretary'),
        $this->makeUser('district_pastor', $this->from),
        $this->makeUser('associate_pastor', $this->from, 'associate_pastor'),
        p2rTreasurer($church),
    ];
    foreach ($sees as $user) {
        expect($row($user))->toMatchArray(['contact_name' => 'Elder P2R', 'contact_phone' => '+256772555111', 'contact_email' => 'elder@example.test']);
    }
    $hidden = [p2rTreasurer($elsewhere), $this->makeUser('departmental_director'), $this->makeUser('district_pastor', $this->to)];
    foreach ($hidden as $user) {
        expect($row($user))->toMatchArray(['contact_name' => null, 'contact_phone' => null, 'contact_email' => null, 'location' => 'Hill']);
    }
});

// ---- item 6: previews check names like the moves -----------------------------------------------

test('move previews refuse a name taken in the target (church_name_taken, district_name_taken)', function () {
    $church = p2rChurch($this->from, 'P2R Same Name');
    p2rChurch($this->to, 'P2R Same Name');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move/preview", ['district_id' => $this->to->id, 'from_date' => p2rStart()])
        ->assertOk()->assertJsonPath('allowed', false)->assertJsonPath('refusal', 'church_name_taken');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart()])
        ->assertStatus(422)->assertJsonPath('error.code', 'church_name_taken');

    $zoneB = p2rOtherZone((int) $this->from->zone_id);
    $taken = District::withoutGlobalScope('conference')->where('zone_id', $zoneB->id)->whereNull('retired_on')->orderBy('id')->firstOrFail();
    $twin = p2rNewDistrict((int) $this->from->zone_id, $taken->name);
    p2rAdmin('POST', "admin/structure/districts/{$twin->id}/move/preview", ['zone_id' => $zoneB->id, 'from_date' => p2rStart()])
        ->assertOk()->assertJsonPath('allowed', false)->assertJsonPath('refusal', 'district_name_taken');
});

// ---- L82: church counts by type are data ---------------------------------------------------------

test('church counts exist for every church type and congregations counts every listed church', function () {
    p2rAdmin('POST', 'admin/structure/types', ['level' => 'church', 'key' => 'mission', 'name' => 'Mission post'])->assertCreated();
    p2rAdmin('POST', 'admin/structure/types', ['level' => 'church', 'key' => 'congregations', 'name' => 'Clash'])->assertStatus(422);
    p2rAdmin('POST', 'admin/structure/churches', ['district_id' => $this->from->id, 'name' => 'P2R Mission Church', 'type' => 'mission'])->assertCreated();
    $pastor = $this->makeUser('district_pastor', $this->from);
    $month = p2rMonth();

    $draft = p2rDraft($pastor, 'district_monthly', $month);
    $listed = StructureTimeline::churchIds($this->from->id, $month->starts_on->toDateString(), $this->cuc()->id);
    $types = Church::withoutGlobalScope('conference')->whereIn('id', $listed)->pluck('type')->countBy();
    $counts = p2rIn(fn () => SubmissionService::contextData($draft->load('period'))[1]);
    expect($counts['mission'])->toBe(1)
        ->and($counts['congregations'])->toBe(count($listed))
        ->and($counts['organised'])->toBe((int) ($types['organised'] ?? 0))
        ->and($counts['company'])->toBe((int) ($types['company'] ?? 0))
        ->and($counts['branch'])->toBe((int) ($types['branch'] ?? 0));
    // The form's prefills still resolve from the same counts.
    expect($draft->answers['a']['a_congregations'] ?? null)->toBe(count($listed))
        ->and($draft->answers['a']['a_organised_churches'] ?? null)->toBe((int) ($types['organised'] ?? 0))
        ->and($draft->answers['a']['a_companies'] ?? null)->toBe((int) ($types['company'] ?? 0));
});

// ---- item 8: import performance -----------------------------------------------------------------

test('importing 200 churches stays within a query budget and reads the structure timeline a bounded number of times', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    $zone = Zone::withoutGlobalScope('conference')->findOrFail($this->from->zone_id);
    // An open district draft, so the new churches' rows are really added (once, at the end).
    $pastor = $this->makeUser('district_pastor', $this->from);
    $draft = p2rDraft($pastor, 'church_monthly', p2rMonth());
    $rows = array_map(fn ($i) => [$zone->code, $this->from->name, "P2R Bulk {$i}", 'organised', '1'], range(1, 200));
    $headers = p2rH($this->admin);
    app()->forgetInstance(StructureTimeline::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->postJson('/api/v1/admin/churches/import', ['file' => p2rCsv($rows), 'dry_run' => false], $headers)
        ->assertOk()->assertJsonPath('stats.created', 200);
    $log = DB::getQueryLog();
    DB::disableQueryLog();

    $timelineLoads = collect($log)->filter(fn ($q) => str_contains($q['query'], 'church_placements') && str_contains($q['query'], 'union all'))->count();
    expect(count($log))->toBeLessThan(200 * 10 + 100)
        ->and($timelineLoads)->toBeLessThanOrEqual(5);

    $definition = new Definition(FormVersion::withoutGlobalScope('conference')->findOrFail($draft->form_version_id)->definition);
    $section = collect($definition->sections())->firstWhere('layout', 'church_table')['key'];
    $bulk = Church::withoutGlobalScope('conference')->where('name', 'P2R Bulk 200')->firstOrFail();
    expect(Submission::withoutGlobalScope('conference')->findOrFail($draft->id)->answers[$section])->toHaveKey('church_'.$bulk->id)
        ->and(AuditLog::query()->where('action', 'churches.import')->latest('id')->first()->meta['drafts'])->toContain($draft->id);
});

// ---- L83: no new work on retired structure -------------------------------------------------------

test('no new draft for a retired district; existing drafts and earlier periods still work; postings are refused and flagged', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    p2rPin();
    $district = p2rNewDistrict((int) $this->from->zone_id, 'P2R Retiring District');
    $pastor = $this->makeUser('district_pastor', $district);
    $month = p2rMonth();
    $existing = p2rDraft($pastor, 'church_monthly', $month);
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    StructureTimeline::forget();

    $this->postJson("/api/v1/forms/district_monthly/periods/{$month->id}/draft", [], p2rH($pastor))
        ->assertStatus(422)->assertJsonPath('error.code', 'subject_retired');
    $this->postJson("/api/v1/forms/church_monthly/periods/{$month->id}/draft", [], p2rH($pastor))
        ->assertOk()->assertJsonPath('submission.id', $existing->id);
    $this->postJson('/api/v1/forms/district_monthly/periods/'.p2rMonth(-1)->id.'/draft', [], p2rH($pastor))->assertOk();
    // My Forms offers nothing new for the retired district this month, but keeps the open draft.
    $items = p2rMyForms($pastor);
    expect($items)->not->toHaveKey("district_monthly:{$month->id}")
        ->and($items["church_monthly:{$month->id}"]['submission_id'])->toBe($existing->id);

    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    p2rAdmin('POST', 'admin/postings', ['user_id' => $user->id, 'post_type' => 'district', 'position' => 'district_pastor', 'district_id' => $district->id, 'acknowledge_warnings' => true])
        ->assertStatus(422)->assertJsonPath('error.code', 'item_retired');
    $fix = collect(p2rAdmin('GET', 'admin/postings/to-fix')->assertOk()->json('data'))->where('code', 'post_retired');
    expect($fix->pluck('target.id'))->toContain($district->id);
});

test('a treasurer starts no new report for a retired church, and nobody is posted to a retired church or zone', function () {
    p2rPin();
    $church = p2rChurch($this->from, 'P2R Retiring Church');
    p2rChurchLevelForm();
    $treasurer = p2rTreasurer($church);
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    StructureTimeline::forget();

    $this->postJson('/api/v1/forms/district_monthly/periods/'.p2rMonth()->id.'/draft', [], p2rH($treasurer))
        ->assertStatus(422)->assertJsonPath('error.code', 'subject_retired');
    $this->postJson('/api/v1/forms/district_monthly/periods/'.p2rMonth(-1)->id.'/draft', [], p2rH($treasurer))
        ->assertOk()->assertJsonPath('submission.church_id', $church->id);

    $user = User::factory()->create(['conference_id' => $this->cuc()->id]);
    p2rAdmin('POST', 'admin/postings', ['user_id' => $user->id, 'post_type' => 'church', 'position' => 'church_treasurer', 'church_id' => $church->id, 'acknowledge_warnings' => true])
        ->assertStatus(422)->assertJsonPath('error.code', 'item_retired');
    $zoneId = p2rNewZone('P2RZ', 'P2R Closed Zone');
    p2rAdmin('POST', "admin/structure/zones/{$zoneId}/retire", ['retired_on' => p2rStart()])->assertOk();
    p2rAdmin('POST', 'admin/postings', ['user_id' => $user->id, 'post_type' => 'zone', 'position' => 'zone_leader', 'zone_id' => $zoneId, 'acknowledge_warnings' => true])
        ->assertStatus(422)->assertJsonPath('error.code', 'item_retired');
    expect(collect(p2rAdmin('GET', 'admin/postings/to-fix')->json('data'))->where('code', 'post_retired')->pluck('target.id'))->toContain($church->id);
});

// ---- retire, restore and moves: the refusals ---------------------------------------------------

test('restore leaves a gap (L68) and is refused into a retired parent or one that retires later', function () {
    $district = p2rNewDistrict((int) $this->from->zone_id, 'P2R Gap District');
    $church = p2rChurch($district, 'P2R Gap Church');
    // Retired from this month (already in force), restored from two months on.
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/restore", ['from_date' => p2rStart(2)])->assertOk();
    $listedOn = fn (int $offset) => in_array($church->id, StructureTimeline::churchIds($district->id, p2rStart($offset), $this->cuc()->id), true);
    expect($listedOn(-1))->toBeTrue()->and($listedOn(0))->toBeFalse()->and($listedOn(1))->toBeFalse()->and($listedOn(2))->toBeTrue();
    expect(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->orderBy('from_date')->get()
        ->map(fn ($p) => [$p->from_date->toDateString(), $p->to_date?->toDateString()])->all())
        ->toBe([[StructureTimeline::epoch($this->cuc()->id), p2rStart()], [p2rStart(2), null]]);

    // Retired again; then the district retires later: the church may not come back under it.
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/retire", ['retired_on' => p2rStart(4)])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/retire", ['retired_on' => p2rStart(6)])->assertOk();
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/restore", [])->assertStatus(422)->assertJsonPath('error.code', 'parent_retired');
    // Nor may a new church or a move go into it.
    p2rAdmin('POST', 'admin/structure/churches', ['district_id' => $district->id, 'name' => 'P2R Late', 'type' => 'organised'])
        ->assertStatus(422)->assertJsonPath('error.code', 'parent_retired');
    $mover = p2rChurch($this->from, 'P2R Mover');
    p2rAdmin('POST', "admin/structure/churches/{$mover->id}/move/preview", ['district_id' => $district->id, 'from_date' => p2rStart(1)])
        ->assertOk()->assertJsonPath('refusal', 'parent_retired');

    // Districts in zones the same way.
    $zoneId = p2rNewZone('P2RG', 'P2R Gap Zone');
    $inner = p2rNewDistrict($zoneId, 'P2R Inner District');
    p2rAdmin('POST', "admin/structure/districts/{$inner->id}/retire", ['retired_on' => p2rStart(1)])->assertOk();
    p2rAdmin('POST', "admin/structure/zones/{$zoneId}/retire", ['retired_on' => p2rStart(2)])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$inner->id}/restore", [])->assertStatus(422)->assertJsonPath('error.code', 'parent_retired');
});

test('moves are refused for a retired item and into a retired parent; a district with a pending move in keeps an active child', function () {
    $church = p2rChurch($this->from, 'P2R Refused Church');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/retire", ['retired_on' => p2rStart(1)])->assertOk();
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move/preview", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])
        ->assertOk()->assertJsonPath('refusal', 'item_retired');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(2)])
        ->assertStatus(422)->assertJsonPath('error.code', 'item_retired');

    $closed = p2rNewDistrict((int) $this->from->zone_id, 'P2R Closed Target');
    p2rAdmin('POST', "admin/structure/districts/{$closed->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    $other = p2rChurch($this->from, 'P2R Other Mover');
    p2rAdmin('POST', "admin/structure/churches/{$other->id}/move", ['district_id' => $closed->id, 'from_date' => p2rStart()])
        ->assertStatus(422)->assertJsonPath('error.code', 'parent_retired');

    $empty = p2rNewDistrict((int) $this->from->zone_id, 'P2R Receiving District');
    p2rAdmin('POST', "admin/structure/churches/{$other->id}/move", ['district_id' => $empty->id, 'from_date' => p2rStart(1)])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$empty->id}/retire", ['retired_on' => p2rStart(2)])
        ->assertStatus(422)->assertJsonPath('error.code', 'has_active_children')
        ->assertJsonPath('error.details.items.0.id', $other->id);
});

test('moving back with the pending date cancels a pending move and merges the placements (L67)', function () {
    $church = p2rChurch($this->from, 'P2R Cancel Church');
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])
        ->assertOk()->assertJsonPath('church.pending_move.district_id', $this->to->id);
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->from->id, 'from_date' => p2rStart(1)])
        ->assertOk()->assertJsonPath('church.pending_move', null);
    expect(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->get()
        ->map(fn ($p) => [$p->district_id, $p->to_date])->all())->toBe([[$this->from->id, null]]);

    // A move dated earlier replaces the pending one (the timeline is cut at the new date).
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(2)])->assertOk();
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])->assertOk()
        ->assertJsonPath('church.pending_move.from_date', p2rStart(1));
    expect(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->orderBy('from_date')->get()
        ->map(fn ($p) => [$p->district_id, $p->from_date->toDateString()])->all())
        ->toBe([[$this->from->id, StructureTimeline::epoch($this->cuc()->id)], [$this->to->id, p2rStart(1)]]);
});

// ---- L63: phase 1 routes take the earliest allowed date ------------------------------------------

test('phase 1 active:false retires from the suggested date, later when this month was sent; active:true restores from min_date', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    $church = p2rChurch($this->from, 'P2R Phase1 Church');
    $pastor = $this->makeUser('district_pastor', $this->from);
    $this->putJson("/api/v1/churches/{$church->id}", ['active' => false], p2rH($pastor))->assertOk()
        ->assertJsonPath('church.active', false)->assertJsonPath('church.retired_on', p2rStart());
    $this->putJson("/api/v1/churches/{$church->id}", ['active' => true], p2rH($pastor))->assertOk()
        ->assertJsonPath('church.active', true)->assertJsonPath('church.retired_on', null);
    expect(StructureTimeline::churchListed($church->id, p2rStart(), $this->cuc()->id))->toBeTrue();

    // This month already sent: the church stays on it and leaves from min_date.
    $sent = p2rSend(p2rDraft($pastor, 'church_monthly', p2rMonth()));
    $minDate = p2rMonth()->starts_on->copy()->addDay()->toDateString();
    $this->putJson("/api/v1/churches/{$church->id}", ['active' => false], p2rH($pastor))->assertOk()->assertJsonPath('church.retired_on', $minDate);
    expect(Submission::withoutGlobalScope('conference')->find($sent->id)->status)->toBe('submitted');

    // Retired from a later date: active:false brings the date forward to suggested_date.
    $later = p2rChurch($this->from, 'P2R Later Church');
    p2rAdmin('POST', "admin/structure/churches/{$later->id}/retire", ['retired_on' => p2rStart(3)])->assertOk()->assertJsonPath('church.active', true);
    $this->putJson("/api/v1/churches/{$later->id}", ['active' => false], p2rH($pastor))->assertOk()
        ->assertJsonPath('church.active', false)->assertJsonPath('church.retired_on', $minDate);
    $audit = AuditLog::query()->where('action', 'church.retire')->where('subject_id', (string) $later->id)->latest('id')->first();
    expect($audit->meta['before'])->toBe(['retired_on' => p2rStart(3)])->and($audit->meta['after'])->toBe(['retired_on' => $minDate]);

    // The import's active column does the same.
    $zone = Zone::withoutGlobalScope('conference')->findOrFail($this->from->zone_id);
    $imported = p2rChurch($this->from, 'P2R Import Toggle');
    $this->postJson('/api/v1/admin/churches/import', ['file' => p2rCsv([[$zone->code, $this->from->name, 'P2R Import Toggle', 'organised', '0']]), 'dry_run' => false], p2rH($this->admin))
        ->assertOk()->assertJsonPath('stats.updated', 1);
    expect($imported->fresh()->retired_on->toDateString())->toBe($minDate);
    $this->postJson('/api/v1/admin/churches/import', ['file' => p2rCsv([[$zone->code, $this->from->name, 'P2R Import Toggle', 'organised', '1']]), 'dry_run' => false], p2rH($this->admin))
        ->assertOk();
    expect($imported->fresh()->retired_on)->toBeNull();
});

// ---- postings and zone leaders after a move ------------------------------------------------------

test('after a church move, its associate pastor\'s posting is listed to fix as church_outside_district', function () {
    $church = p2rChurch($this->from, 'P2R Associate Church');
    $associate = User::factory()->create(['conference_id' => $this->cuc()->id]);
    $posting = p2rAdmin('POST', 'admin/postings', ['user_id' => $associate->id, 'post_type' => 'district', 'position' => 'associate_pastor',
        'district_id' => $this->from->id, 'church_id' => $church->id, 'acknowledge_warnings' => true])->assertCreated()->json('posting.id');
    expect($posting)->not->toBeNull();
    $outside = fn () => collect(p2rAdmin('GET', 'admin/postings/to-fix')->assertOk()->json('data'))->where('code', 'church_outside_district')->pluck('posting_id')->all();
    expect($outside())->not->toContain($posting);

    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart()])->assertOk();
    expect($outside())->toContain($posting);
});

test('zone leaders keep reading the reports stored under their zone after a district move, and rosters follow the period (L72)', function () {
    p2rPin();
    $district = $this->from;
    $zoneA = (int) $district->zone_id;
    $zoneB = p2rOtherZone($zoneA);
    $pastor = $this->makeUser('district_pastor', $district);
    $quarter = p2rQuarter();
    $formKey = p2rQuarterlyKey($pastor, $quarter);
    $sent = p2rSend(p2rDraft($pastor, $formKey, $quarter));
    $leaderA = $this->makeUser('zone_leader');
    $this->postToZone($leaderA, $zoneA);
    $leaderB = $this->makeUser('zone_leader');
    $this->postToZone($leaderB, $zoneB->id);

    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => p2rStart()])->assertOk();

    // Access: the stored zone (A) and today's districts of the zone (B) both read it.
    $this->getJson("/api/v1/submissions/{$sent->id}", p2rH($leaderA))->assertOk();
    $this->getJson("/api/v1/submissions/{$sent->id}", p2rH($leaderB))->assertOk();
    // The quarter's roster: the district was in zone A on its start.
    $roster = fn (User $u) => collect($this->getJson("/api/v1/submissions?grouped=1&form={$formKey}&period={$quarter->id}", p2rH($u))->assertOk()->json('groups'))
        ->flatMap(fn ($zone) => collect($zone['children'] ?? []))->pluck('key')->all();
    expect($roster($leaderA))->toContain('district:'.$district->id);
    // Zone B's leader may read the report (today's districts), but the quarter's roster does not count it for zone B.
    $expected = $this->getJson("/api/v1/submissions?grouped=1&form={$formKey}&period={$quarter->id}", p2rH($leaderB))->assertOk()->json('roster.expected');
    expect($expected)->toBe(count(StructureTimeline::districtIds($zoneB->id, $quarter->starts_on->toDateString(), $this->cuc()->id)))
        ->and(StructureTimeline::districtIds($zoneB->id, $quarter->starts_on->toDateString(), $this->cuc()->id))->not->toContain($district->id);
});

// ---- period readers on a moved and a retired structure -------------------------------------------

test('the dashboard counts districts in the zone they had on the quarter\'s start and leaves retired ones out', function () {
    p2rPin();
    $quarter = p2rQuarter();
    $district = $this->from;
    $zoneA = (int) $district->zone_id;
    $zoneB = p2rOtherZone($zoneA);
    $gone = p2rNewDistrict($zoneA, 'P2R Gone District');
    p2rAdmin('POST', "admin/structure/districts/{$gone->id}/retire", ['retired_on' => $quarter->starts_on->toDateString()])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => p2rStart()])->assertOk();
    $president = $this->makeUser('president');

    $ids = fn (int $zone) => collect($this->getJson("/api/v1/dashboard?period={$quarter->id}&zone={$zone}", p2rH($president))->assertOk()->json('districts'))->pluck('id')->all();
    expect($ids($zoneA))->toContain($district->id)->not->toContain($gone->id)
        ->and($ids($zoneB->id))->not->toContain($district->id);
    expect($district->fresh()->zone_id)->toBe($zoneB->id);
});

test('reminders, the overdue sweep and POST /admin/reminders follow the period\'s structure', function () {
    $district = $this->from;
    $zoneA = (int) $district->zone_id;
    $zoneB = p2rOtherZone($zoneA);
    $pastor = $this->makeUser('district_pastor', $district);
    $leaderA = $this->makeUser('zone_leader');
    $this->postToZone($leaderA, $zoneA);
    $leaderB = $this->makeUser('zone_leader');
    $this->postToZone($leaderB, $zoneB->id);
    $gone = p2rNewDistrict($zoneA, 'P2R Silent District');
    $gonePastor = $this->makeUser('district_pastor', $gone);

    // A monthly period due 5 days ago (overdue) and one due in 7 days (reminder), both started weeks ago.
    $today = CarbonImmutable::parse(ConferenceClock::today($this->cuc()->id));
    $make = fn (int $dueIn, int $n) => p2rIn(fn () => Period::query()->create([
        'cycle' => 'monthly', 'year' => 2090 + $n, 'number' => $n,
        'starts_on' => $today->addDays($dueIn - 40)->toDateString(), 'ends_on' => $today->addDays($dueIn - 5)->toDateString(),
        'due_on' => $today->addDays($dueIn)->toDateString(), 'label' => "P2R {$n}",
    ]));
    $overdue = $make(-5, 1);
    $soon = $make(7, 2);
    StructureTimeline::forget();
    p2rAdmin('POST', "admin/structure/districts/{$gone->id}/retire", ['retired_on' => $overdue->starts_on->toDateString()])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/move", ['zone_id' => $zoneB->id, 'from_date' => $today->subDays(2)->toDateString()])->assertOk();
    StructureTimeline::forget();

    $this->artisan('reports:notify-reminders')->assertSuccessful();
    $this->artisan('reports:notify-overdue')->assertSuccessful();
    $notes = fn (User $u, string $type, Period $p) => AppNotification::query()->where('user_id', $u->id)->where('type', $type)
        ->where('data->form', 'district_monthly')->where('data->period_id', $p->id)->count();
    $overdueKey = "overdue:district_monthly:{$overdue->id}:district:{$district->id}";
    $chased = fn (User $u) => AppNotification::query()->where('user_id', $u->id)->where('type', 'report_overdue')->where('data->key', $overdueKey)->count();
    expect($notes($pastor, 'report_reminder', $soon))->toBe(1)
        ->and($notes($gonePastor, 'report_reminder', $soon))->toBe(0)
        ->and($notes($gonePastor, 'report_overdue', $overdue))->toBe(0)
        // The district was in zone A on the overdue period's start: zone A's leader chases it.
        ->and($chased($leaderA))->toBe(1)
        ->and($chased($leaderB))->toBe(0);

    $secretary = $this->makeUser('executive_secretary');
    $this->postJson('/api/v1/admin/reminders', ['form_key' => 'district_monthly', 'period_id' => $soon->id], p2rH($secretary))->assertOk();
    $manual = fn (User $u) => AppNotification::query()->where('user_id', $u->id)->where('type', 'report_reminder')
        ->where('data->key', 'like', "reminder:district_monthly:{$soon->id}:%")->count();
    expect($manual($pastor))->toBe(1)->and($manual($gonePastor))->toBe(0);
});

test('the assembled zone export lists the zones listed on the period\'s start', function () {
    $quarter = p2rQuarter();
    $zoneId = p2rNewZone('P2RX', 'P2R Export Zone');
    $names = fn () => collect(p2rIn(fn () => AssembledWomens::build(p2rForm('womens_ministries_q'), $quarter))['sections'][0]['tables'][0]['rows'])
        ->map(fn ($row) => str_replace(' (not submitted)', '', $row[0]))->all();
    expect($names())->toContain('P2R Export Zone');

    p2rAdmin('POST', "admin/structure/zones/{$zoneId}/retire", ['retired_on' => $quarter->starts_on->toDateString()])->assertOk();
    StructureTimeline::forget();
    expect($names())->not->toContain('P2R Export Zone');
});

// ---- smaller items -------------------------------------------------------------------------------

test('PUT /districts/{id} of another conference is not found', function () {
    $other = Conference::query()->create(['name' => 'Other Conference P2R', 'slug' => 'other-p2r']);
    $district = app(CurrentConference::class)->within($other->id, function () {
        $zone = Zone::query()->create(['code' => 'OZR', 'name' => 'Other Zone R', 'type' => 'zone', 'sort' => 1]);

        return District::query()->create(['zone_id' => $zone->id, 'name' => 'Other District R']);
    });
    $this->putJson("/api/v1/districts/{$district->id}", ['name' => 'Hijack'], p2rH($this->makeUser('executive_secretary')))->assertNotFound();
    $this->putJson("/api/v1/districts/{$district->id}", ['name' => 'Hijack'], p2rH($this->admin))->assertNotFound();
    expect(District::withoutGlobalScope('conference')->find($district->id)->name)->toBe('Other District R');
});

test('a retired district is left out of the registration directory', function () {
    $district = p2rNewDistrict((int) $this->from->zone_id, 'P2R Registration District');
    $listed = fn () => collect($this->getJson('/api/v1/directory/registration')->assertOk()->json('conferences'))
        ->flatMap(fn ($c) => collect($c['zones'])->flatMap(fn ($z) => collect($z['districts'])->pluck('id')))->all();
    expect($listed())->toContain($district->id);
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/retire", ['retired_on' => p2rStart()])->assertOk();
    StructureTimeline::forget();
    expect($listed())->not->toContain($district->id);
});

test('an item\'s history reads its names in a fixed number of queries', function () {
    $church = p2rChurch($this->from, 'P2R History Church');
    $count = function () use ($church) {
        $headers = p2rH($this->admin);
        app()->forgetInstance(StructureTimeline::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/admin/structure/churches/{$church->id}/history", $headers)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2rStart(1)])->assertOk();
    $one = $count();
    foreach (range(2, 5) as $i) {
        $target = $i % 2 === 0 ? $this->from : $this->to;
        p2rAdmin('POST', "admin/structure/churches/{$church->id}/move", ['district_id' => $target->id, 'from_date' => p2rStart($i)])->assertOk();
    }
    expect($count())->toBe($one);
});

test('restoring an item whose retirement is still to come cancels it, with its draft rows back (L86)', function () {
    $church = p2rChurch($this->from, 'P2R Cancelled Retirement');
    $pastor = $this->makeUser('district_pastor', $this->from);
    // The form's next period (whatever its cycle then), starting after today.
    $form = p2rForm('church_monthly');
    $next = Period::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)
        ->whereDate('starts_on', '>', p2rToday()->toDateString())->orderBy('starts_on')->get()
        ->first(fn (Period $p) => p2rIn(fn () => $form->appliesToPeriod($p)));
    $retireOn = $next->starts_on->toDateString();
    $draft = p2rDraft($pastor, 'church_monthly', $next);
    $definition = new Definition(FormVersion::withoutGlobalScope('conference')->findOrFail($draft->form_version_id)->definition);
    $section = collect($definition->sections())->firstWhere('layout', 'church_table')['key'];
    $rows = fn () => Submission::withoutGlobalScope('conference')->findOrFail($draft->id)->answers[$section] ?? [];
    expect($rows())->toHaveKey('church_'.$church->id);

    p2rAdmin('POST', "admin/structure/churches/{$church->id}/retire", ['retired_on' => $retireOn])->assertOk()->assertJsonPath('church.retired_on', $retireOn);
    expect($rows())->not->toHaveKey('church_'.$church->id);

    p2rAdmin('POST', "admin/structure/churches/{$church->id}/restore", [])->assertOk()->assertJsonPath('church.retired_on', null);
    expect($rows())->toHaveKey('church_'.$church->id)
        ->and(StructureTimeline::churchListed($church->id, $retireOn, $this->cuc()->id))->toBeTrue();
    $audit = AuditLog::query()->where('action', 'church.retire_cancelled')->where('subject_id', (string) $church->id)->sole();
    expect($audit->meta['before'])->toBe(['retired_on' => $retireOn])->and($audit->meta['after'])->toBe(['retired_on' => null])
        ->and($audit->meta['drafts'])->toContain($draft->id)
        ->and(collect(p2rAdmin('GET', "admin/structure/churches/{$church->id}/history")->json('data'))->pluck('action'))->toContain('church.retire_cancelled');
    expect(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->whereNull('to_date')->count())->toBe(1);

    // Zones and districts the same way; no retirement at all is still not_retired.
    $zoneId = p2rNewZone('P2RC', 'P2R Cancel Zone');
    p2rAdmin('POST', "admin/structure/zones/{$zoneId}/retire", ['retired_on' => p2rStart(2)])->assertOk();
    p2rAdmin('POST', "admin/structure/zones/{$zoneId}/restore", [])->assertOk()->assertJsonPath('zone.retired_on', null);
    expect(AuditLog::query()->where('action', 'zone.retire_cancelled')->where('subject_id', (string) $zoneId)->count())->toBe(1);
    $district = p2rNewDistrict($zoneId, 'P2R Cancel District');
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/retire", ['retired_on' => p2rStart(2)])->assertOk();
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/restore", [])->assertOk()->assertJsonPath('district.retired_on', null);
    p2rAdmin('POST', "admin/structure/districts/{$district->id}/restore", [])->assertStatus(422)->assertJsonPath('error.code', 'not_retired');
});
