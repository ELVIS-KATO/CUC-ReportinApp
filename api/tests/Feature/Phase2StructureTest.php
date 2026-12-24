<?php

use App\Forms\Definition;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\ChurchPlacement;
use App\Models\Conference;
use App\Models\District;
use App\Models\DistrictPlacement;
use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Posting;
use App\Models\StructureType;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Services\Translations\Terms;
use App\Support\CurrentConference;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Phase 2B: CUC's structure managed by the IT admin (D29, D31, D38, D42, L17–L22, L62–L73).
 * DESIGN section 10 acceptance: dated moves, sent reports untouched, drafts follow, back-dated moves
 * refused, retire and restore, types, audits with before and after, tenant scoping, permissions.
 */
function p2s(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p2sIn(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p2sChurch(District $district, string $name, string $type = 'organised'): Church
{
    return p2sIn(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => $type]));
}

function p2sToday(): CarbonImmutable
{
    return CarbonImmutable::parse(StructureTimeline::today(test()->cuc()->id));
}

/** The monthly period starting on the first of the month $offset months from this one. */
function p2sMonth(int $offset = 0): Period
{
    $start = p2sToday()->startOfMonth()->addMonthsNoOverflow($offset)->toDateString();

    return Period::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)
        ->where('cycle', 'monthly')->whereDate('starts_on', $start)->firstOrFail();
}

function p2sStart(int $offset = 0): string
{
    return p2sMonth($offset)->starts_on->toDateString();
}

function p2sMonthParam(Period $period): string
{
    return sprintf('%04d-%02d', $period->year, $period->number);
}

function p2sMonthlyForm(): Form
{
    return Form::withoutGlobalScope('conference')->where('conference_id', test()->cuc()->id)->where('key', 'church_monthly')->firstOrFail();
}

function p2sGridIds(User $viewer, District $district, Period $period): array
{
    return collect(test()->getJson("/api/v1/districts/{$district->id}/church-grid?month=".p2sMonthParam($period), p2s($viewer))
        ->assertOk()->json('churches'))->pluck('church_id')->all();
}

function p2sSection(Submission $submission): string
{
    $version = FormVersion::withoutGlobalScope('conference')->findOrFail($submission->form_version_id);

    return collect((new Definition($version->definition))->sections())->firstWhere('layout', 'church_table')['key'];
}

/** The district's church_monthly draft for the period (made by its pastor), optionally marked sent. */
function p2sMonthly(User $pastor, Period $period, bool $sent = false): Submission
{
    $submission = p2sIn(fn () => SubmissionService::draft($pastor, p2sMonthlyForm(), $period));
    if ($sent) {
        Submission::withoutGlobalScope('conference')->whereKey($submission->id)
            ->update(['status' => 'submitted', 'submitted_at' => now(), 'first_submitted_at' => now()]);
    }

    return Submission::withoutGlobalScope('conference')->findOrFail($submission->id);
}

function p2sFillRow(Submission $submission, Church $church, array $values): void
{
    $answers = $submission->answers ?? [];
    $answers[p2sSection($submission)]['church_'.$church->id] = $values;
    Submission::withoutGlobalScope('conference')->whereKey($submission->id)->update(['answers' => json_encode($answers)]);
}

function p2sAudits(string $action, int $subjectId): Collection
{
    return AuditLog::query()->where('action', $action)->where('subject_id', (string) $subjectId)->orderBy('id')->get();
}

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->from = $this->district('Makerere');
    $this->to = $this->district('Masaka');
});

// ---- placements and identity when nothing moves (L17) ------------------------------------------

test('every church and district has one open placement in its current parent, and grids are unchanged when nothing moves', function () {
    $church = p2sChurch($this->from, 'P2S Identity Church');
    expect(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->whereNull('to_date')->pluck('district_id')->all())
        ->toBe([$this->from->id]);

    foreach (District::withoutGlobalScope('conference')->get() as $district) {
        expect(DistrictPlacement::withoutGlobalScope('conference')->where('district_id', $district->id)->whereNull('to_date')->pluck('zone_id')->all())
            ->toBe([(int) $district->zone_id]);
    }

    $pastor = $this->makeUser('district_pastor', $this->from);
    $current = Church::withoutGlobalScope('conference')->where('district_id', $this->from->id)->whereNull('retired_on')->pluck('id')->sort()->values()->all();
    foreach ([-1, 0] as $offset) {
        expect(collect(p2sGridIds($pastor, $this->from, p2sMonth($offset)))->sort()->values()->all())->toBe($current);
    }
});

// ---- moves (L18) -------------------------------------------------------------------------------

test('a church moved from a date is in the new district for periods from that date and in the old one before', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    $church = p2sChurch($this->from, 'P2S Moving Church');
    $pastorFrom = $this->makeUser('district_pastor', $this->from);
    $pastorTo = $this->makeUser('district_pastor', $this->to);
    $last = p2sMonth(-1);
    $current = p2sMonth(0);

    $preview = $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move/preview",
        ['district_id' => $this->to->id, 'from_date' => p2sStart()], p2s($this->admin))
        ->assertOk()->json();
    expect($preview['allowed'])->toBeTrue()->and($preview['refusal'])->toBeNull()
        ->and($preview['applies'])->toBe('now')
        ->and($preview['from']['id'])->toBe($this->from->id)->and($preview['to']['id'])->toBe($this->to->id);
    // A preview changes nothing.
    expect($church->fresh()->district_id)->toBe($this->from->id);

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move",
        ['district_id' => $this->to->id, 'from_date' => p2sStart()], p2s($this->admin))
        ->assertOk()->assertJsonPath('applied', true)->assertJsonPath('church.district_id', $this->to->id);

    expect(p2sGridIds($pastorFrom, $this->from, $last))->toContain($church->id)
        ->and(p2sGridIds($pastorFrom, $this->from, $current))->not->toContain($church->id)
        ->and(p2sGridIds($pastorTo, $this->to, $current))->toContain($church->id)
        ->and(p2sGridIds($pastorTo, $this->to, $last))->not->toContain($church->id);

    $conferenceId = $church->conference_id;
    expect(StructureTimeline::districtOf($church->id, p2sStart(-1), $conferenceId))->toBe($this->from->id)
        ->and(StructureTimeline::districtOf($church->id, p2sStart(), $conferenceId))->toBe($this->to->id);

    $audit = p2sAudits('church.move', $church->id)->last();
    expect($audit->meta['before']['district_id'])->toBe($this->from->id)
        ->and($audit->meta['after']['district_id'])->toBe($this->to->id)
        ->and($audit->meta['from_date'])->toBe(p2sStart());
});

test('sent reports keep their district, drafts follow the church, and back-dated moves are refused', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    $church = p2sChurch($this->from, 'P2S Follower Church');
    $pastorFrom = $this->makeUser('district_pastor', $this->from);
    $last = p2sMonth(-1);
    $current = p2sMonth(0);

    $sent = p2sMonthly($pastorFrom, $last, sent: true);
    p2sFillRow($sent, $church, ['memberships' => 55]);
    $draft = p2sMonthly($pastorFrom, $current);
    p2sFillRow($draft, $church, ['memberships' => 77]);
    $draft->refresh();
    $section = p2sSection($draft);

    // Back-dated into the sent month: refused, with the earliest allowed date and what blocks it.
    $preview = $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move/preview",
        ['district_id' => $this->to->id, 'from_date' => p2sStart(-1)], p2s($this->admin))->assertOk()->json();
    $minDate = $last->starts_on->copy()->addDay()->toDateString();
    expect($preview['allowed'])->toBeFalse()->and($preview['refusal'])->toBe('date_too_early')
        ->and($preview['min_date'])->toBe($minDate)
        ->and(collect($preview['blocked_by'])->pluck('submission_id')->all())->toBe([$sent->id])
        ->and(json_encode($preview))->not->toContain('memberships');

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move",
        ['district_id' => $this->to->id, 'from_date' => p2sStart(-1)], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'date_too_early')
        ->assertJsonPath('error.details.min_date', $minDate)
        ->assertJsonPath('error.details.blocked_by.0.submission_id', $sent->id);
    expect($church->fresh()->district_id)->toBe($this->from->id);

    // This month: the draft moves, the sent report stays.
    $preview = $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move/preview",
        ['district_id' => $this->to->id, 'from_date' => p2sStart()], p2s($this->admin))->assertOk()->json();
    expect($preview['allowed'])->toBeTrue()
        ->and(collect($preview['moves']['drafts']['items'])->pluck('submission_id'))->toContain($draft->id)
        ->and(collect($preview['stays']['sent']['items'])->pluck('submission_id'))->toContain($sent->id);

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move",
        ['district_id' => $this->to->id, 'from_date' => p2sStart()], p2s($this->admin))->assertOk();

    // The sent report is never rewritten.
    $sentAfter = Submission::withoutGlobalScope('conference')->findOrFail($sent->id);
    expect($sentAfter->district_id)->toBe($this->from->id)
        ->and((int) $sentAfter->answers[$section]['church_'.$church->id]['memberships'])->toBe(55)
        ->and($sentAfter->status)->toBe('submitted');

    // The row left the old district's draft and arrived in the new district's, with its values.
    $oldDraft = Submission::withoutGlobalScope('conference')->findOrFail($draft->id);
    expect($oldDraft->answers[$section] ?? [])->not->toHaveKey('church_'.$church->id)
        ->and($oldDraft->answers_version)->toBeGreaterThan($draft->answers_version);
    $newDraft = Submission::withoutGlobalScope('conference')->where('form_id', $draft->form_id)
        ->where('period_id', $current->id)->where('district_id', $this->to->id)->firstOrFail();
    expect($newDraft->status)->toBe('draft')
        ->and((int) $newDraft->answers[$section]['church_'.$church->id]['memberships'])->toBe(77);
});

test('a future-dated move waits for its date and the scheduled command applies it', function () {
    $church = p2sChurch($this->from, 'P2S Future Church');
    $next = p2sMonth(1);

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move",
        ['district_id' => $this->to->id, 'from_date' => p2sStart(1)], p2s($this->admin))
        ->assertOk()->assertJsonPath('applied', false)
        ->assertJsonPath('church.district_id', $this->from->id)
        ->assertJsonPath('church.pending_move.district_id', $this->to->id)
        ->assertJsonPath('church.pending_move.from_date', p2sStart(1));

    // Not due yet: nothing changes.
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect($church->fresh()->district_id)->toBe($this->from->id);

    $this->travelTo($next->starts_on->copy()->setTime(12, 0));
    StructureTimeline::forget();
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect($church->fresh()->district_id)->toBe($this->to->id)
        ->and(p2sAudits('church.move_applied', $church->id))->toHaveCount(1);

    // Idempotent.
    StructureTimeline::forget();
    $this->artisan('structure:apply-moves')->assertSuccessful();
    expect(p2sAudits('church.move_applied', $church->id))->toHaveCount(1);
});

test('the apply-moves command is in the scheduler', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
    expect($commands)->toContain('structure:apply-moves');
});

test('a district moves to another zone from a date, with its churches', function () {
    $district = $this->from;
    $oldZone = (int) $district->zone_id;
    $toZone = Zone::withoutGlobalScope('conference')->where('conference_id', $district->conference_id)->whereKeyNot($oldZone)
        ->where('type', 'zone')->orderBy('id')->firstOrFail();

    $preview = $this->postJson("/api/v1/admin/structure/districts/{$district->id}/move/preview",
        ['zone_id' => $toZone->id, 'from_date' => p2sStart()], p2s($this->admin))->assertOk()->json();
    expect($preview['allowed'])->toBeTrue()->and($preview['children'])->toHaveKey('churches');

    $this->postJson("/api/v1/admin/structure/districts/{$district->id}/move",
        ['zone_id' => $toZone->id, 'from_date' => p2sStart()], p2s($this->admin))
        ->assertOk()->assertJsonPath('district.zone_id', $toZone->id);

    $conferenceId = $district->conference_id;
    expect(StructureTimeline::zoneOf($district->id, p2sStart(), $conferenceId))->toBe($toZone->id)
        ->and(StructureTimeline::zoneOf($district->id, p2sStart(-1), $conferenceId))->toBe($oldZone)
        ->and(StructureTimeline::districtIds($toZone->id, p2sStart(), $conferenceId))->toContain($district->id)
        ->and(StructureTimeline::districtIds($oldZone, p2sStart(), $conferenceId))->not->toContain($district->id);

    $this->postJson("/api/v1/admin/structure/districts/{$district->id}/move",
        ['zone_id' => $toZone->id, 'from_date' => p2sStart()], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'same_parent');

    // History shows the zone names beside the ids.
    $history = $this->getJson("/api/v1/admin/structure/districts/{$district->id}/history", p2s($this->admin))->assertOk()->json();
    $row = collect($history['data'])->firstWhere('action', 'district.move');
    expect($row['before']['zone_id'])->toBe($oldZone)->and($row['before']['zone'])->not->toBeNull()
        ->and($row['after']['zone'])->toBe($toZone->name)
        ->and(collect($history['placements'])->pluck('parent.id')->all())->toBe([$oldZone, $toZone->id]);
});

// ---- retire and restore (L19) ------------------------------------------------------------------

test('retiring a church hides it from new periods and keeps past reports readable; restore brings it back', function () {
    $this->onDate(TestCase::BEFORE_2027); // the monthly church grid: church_monthly is monthly until 2026
    $church = p2sChurch($this->from, 'P2S Retiring Church');
    $pastor = $this->makeUser('district_pastor', $this->from);
    $last = p2sMonth(-1);
    $current = p2sMonth(0);
    $sent = p2sMonthly($pastor, $last, sent: true);
    p2sFillRow($sent, $church, ['memberships' => 12]);

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/retire/preview", ['retired_on' => p2sStart(-1)], p2s($this->admin))
        ->assertOk()->assertJsonPath('allowed', false)->assertJsonPath('refusal', 'date_too_early');
    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/retire", ['retired_on' => p2sStart()], p2s($this->admin))
        ->assertOk()->assertJsonPath('church.active', false)->assertJsonPath('church.retired_on', p2sStart());

    expect(p2sGridIds($pastor, $this->from, $current))->not->toContain($church->id)
        ->and(p2sGridIds($pastor, $this->from, $last))->toContain($church->id);
    // The sent report still reads with the church's row.
    $this->getJson("/api/v1/districts/{$this->from->id}/churches/{$church->id}/monthly?month=".p2sMonthParam($last), p2s($pastor))->assertOk();
    expect((int) Submission::withoutGlobalScope('conference')->findOrFail($sent->id)->answers[p2sSection($sent)]['church_'.$church->id]['memberships'])->toBe(12);

    // Registration lists only what is listed today.
    $directory = $this->getJson('/api/v1/directory/registration')->assertOk()->json('conferences');
    $names = collect($directory)->flatMap(fn ($c) => collect($c['zones'])->flatMap(fn ($z) => collect($z['districts'])->flatMap(fn ($d) => collect($d['churches'])->pluck('name'))));
    expect($names)->not->toContain('P2S Retiring Church');

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/retire", ['retired_on' => p2sStart()], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'already_retired');

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/restore", [], p2s($this->admin))
        ->assertOk()->assertJsonPath('church.active', true)->assertJsonPath('church.retired_on', null);
    expect(p2sGridIds($pastor, $this->from, $current))->toContain($church->id);
    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/restore", [], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'not_retired');

    $retire = p2sAudits('church.retire', $church->id)->last();
    $restore = p2sAudits('church.restore', $church->id)->last();
    expect($retire->meta['before'])->toBe(['retired_on' => null])->and($retire->meta['after'])->toBe(['retired_on' => p2sStart()])
        ->and($restore->meta['before'])->toBe(['retired_on' => p2sStart()])->and($restore->meta['after'])->toBe(['retired_on' => null]);
});

test('a district or zone with active children cannot be retired; an empty one can, and is restored', function () {
    p2sChurch($this->from, 'P2S Child Church');
    $this->postJson("/api/v1/admin/structure/districts/{$this->from->id}/retire", ['retired_on' => p2sStart(1)], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'has_active_children')
        ->assertJsonPath('error.details.items.0.kind', 'church');
    $this->postJson("/api/v1/admin/structure/zones/{$this->from->zone_id}/retire", ['retired_on' => p2sStart(1)], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'has_active_children');

    $zone = $this->postJson('/api/v1/admin/structure/zones', ['code' => 'p2s', 'name' => 'P2S Zone', 'type' => 'zone'], p2s($this->admin))
        ->assertCreated()->assertJsonPath('zone.code', 'P2S')->json('zone');
    $district = $this->postJson('/api/v1/admin/structure/districts', ['zone_id' => $zone['id'], 'name' => 'P2S District'], p2s($this->admin))
        ->assertCreated()->json('district');
    $next = p2sStart(1);

    $this->postJson("/api/v1/admin/structure/zones/{$zone['id']}/retire/preview", ['retired_on' => $next], p2s($this->admin))
        ->assertOk()->assertJsonPath('allowed', false)->assertJsonPath('refusal', 'has_active_children')
        ->assertJsonPath('active_children.items.0.id', $district['id']);
    $this->postJson("/api/v1/admin/structure/districts/{$district['id']}/retire", ['retired_on' => $next], p2s($this->admin))
        ->assertOk()->assertJsonPath('district.retired_on', $next);
    $this->postJson("/api/v1/admin/structure/zones/{$zone['id']}/retire", ['retired_on' => $next], p2s($this->admin))
        ->assertOk()->assertJsonPath('zone.retired_on', $next);

    // Once retired, nothing new goes into it.
    $this->travelTo(p2sMonth(1)->starts_on->copy()->setTime(12, 0));
    StructureTimeline::forget();
    $this->postJson('/api/v1/admin/structure/churches', ['district_id' => $district['id'], 'name' => 'P2S Late Church', 'type' => 'organised'], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'parent_retired');
    $this->travelBack();
    StructureTimeline::forget();

    $this->postJson("/api/v1/admin/structure/zones/{$zone['id']}/restore", [], p2s($this->admin))->assertOk()->assertJsonPath('zone.retired_on', null);
    $this->postJson("/api/v1/admin/structure/districts/{$district['id']}/restore", [], p2s($this->admin))->assertOk()->assertJsonPath('district.retired_on', null);
});

// ---- types (L20) -------------------------------------------------------------------------------

test('types are a list: seeded church types, new types, retired types stay on records but cannot be chosen', function () {
    $types = $this->getJson('/api/v1/admin/structure/types?level=church', p2s($this->admin))->assertOk()->json('data');
    expect(collect($types)->pluck('name', 'key')->all())->toMatchArray([
        'organised' => 'Organized church', 'company' => 'Company', 'branch' => 'Sabbath School branch',
    ]);

    $type = $this->postJson('/api/v1/admin/structure/types', ['level' => 'church', 'key' => 'mission', 'name' => 'Mission post'], p2s($this->admin))
        ->assertCreated()->json('type');
    $this->postJson('/api/v1/admin/structure/types', ['level' => 'church', 'key' => 'mission', 'name' => 'Again'], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'type_key_taken');

    $church = $this->postJson('/api/v1/admin/structure/churches', ['district_id' => $this->from->id, 'name' => 'P2S Mission', 'type' => 'mission'], p2s($this->admin))
        ->assertCreated()->assertJsonPath('church.type_name', 'Mission post')->json('church');

    $this->postJson("/api/v1/admin/structure/types/{$type['id']}/retire", [], p2s($this->admin))->assertOk();
    // The record keeps its type; edits that leave it alone pass; choosing it again does not.
    expect(Church::withoutGlobalScope('conference')->findOrFail($church['id'])->type)->toBe('mission');
    $this->putJson("/api/v1/admin/structure/churches/{$church['id']}", ['name' => 'P2S Mission Renamed', 'type' => 'mission'], p2s($this->admin))->assertOk();
    $this->postJson('/api/v1/admin/structure/churches', ['district_id' => $this->from->id, 'name' => 'P2S Mission 2', 'type' => 'mission'], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'type_retired');
    $this->postJson('/api/v1/admin/structure/churches', ['district_id' => $this->from->id, 'name' => 'P2S Unknown', 'type' => 'nope'], p2s($this->admin))
        ->assertStatus(422);
    expect(collect($this->getJson('/api/v1/admin/structure/types?level=church', p2s($this->admin))->json('data'))->pluck('key'))->not->toContain('mission')
        ->and(collect($this->getJson('/api/v1/admin/structure/types?level=church&include_retired=1', p2s($this->admin))->json('data'))->pluck('key'))->toContain('mission');

    // English names reach the app's terms (retired types too); Luganda is a translation.
    $terms = $this->getJson('/api/v1/i18n/en')->assertOk()->json('term');
    expect($terms['church_type.organised'])->toBe('Organized church')->and($terms['church_type.mission'])->toBe('Mission post');

    // Districts may have an optional type from the list.
    $this->postJson('/api/v1/admin/structure/types', ['level' => 'district', 'key' => 'urban', 'name' => 'Urban district'], p2s($this->admin))->assertCreated();
    $this->putJson("/api/v1/admin/structure/districts/{$this->from->id}", ['type' => 'urban'], p2s($this->admin))->assertOk()->assertJsonPath('district.type', 'urban');
    $this->putJson("/api/v1/admin/structure/districts/{$this->from->id}", ['type' => 'organised'], p2s($this->admin))->assertStatus(422);
    $this->putJson("/api/v1/admin/structure/districts/{$this->from->id}", ['type' => null], p2s($this->admin))->assertOk()->assertJsonPath('district.type', null);

    // Pickers outside the console read the lists from GET /churches (pastors, officers).
    $pastor = $this->makeUser('district_pastor', $this->from);
    $meta = $this->getJson('/api/v1/churches', p2s($pastor))->assertOk()->json('meta.types');
    expect(collect($meta['church'])->pluck('key'))->toContain('organised', 'mission')
        ->and(collect($meta['church'])->firstWhere('key', 'mission')['retired_on'])->not->toBeNull()
        ->and(collect($meta['district'])->pluck('key')->all())->toBe(['urban']);

    $audit = p2sAudits('structure_type.retire', $type['id'])->last();
    expect($audit->meta['before']['retired_on'])->toBeNull()->and($audit->meta['after']['retired_on'])->not->toBeNull();

    // A church's type change shows type names in its history.
    $this->putJson("/api/v1/admin/structure/churches/{$church['id']}", ['type' => 'company'], p2s($this->admin))->assertOk();
    $row = collect($this->getJson("/api/v1/admin/structure/churches/{$church['id']}/history", p2s($this->admin))->json('data'))->first();
    expect($row['before'])->toMatchArray(['type' => 'mission', 'type_name' => 'Mission post'])
        ->and($row['after'])->toMatchArray(['type' => 'company', 'type_name' => 'Company']);
});

test('English type names are not saved as term overrides; Luganda ones are', function () {
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'en', 'entries' => [['key' => 'church_type.company', 'value' => 'X']]], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.details.0.message', 'English type names are changed on the structure screen.');
    $this->putJson('/api/v1/admin/translations', ['namespace' => 'term', 'locale' => 'lg', 'entries' => [['key' => 'church_type.company', 'value' => 'Kampuni']]], p2s($this->admin))
        ->assertOk();
    app()->forgetInstance(Terms::class);
    expect($this->getJson('/api/v1/i18n/lg')->assertOk()->json('term')['church_type.company'])->toBe('Kampuni');
});

// ---- zones and the station (L22) ---------------------------------------------------------------

test('a second station is allowed after the warning is acknowledged', function () {
    $this->postJson('/api/v1/admin/structure/zones', ['code' => 'ST2', 'name' => 'Second Station', 'type' => 'station'], p2s($this->admin))
        ->assertStatus(409)->assertJsonPath('error.code', 'structure_warnings')->assertJsonPath('error.details.warnings.0', 'multiple_stations');
    expect(Zone::withoutGlobalScope('conference')->where('code', 'ST2')->exists())->toBeFalse();

    $this->postJson('/api/v1/admin/structure/zones', ['code' => 'ST2', 'name' => 'Second Station', 'type' => 'station', 'acknowledge_warnings' => true], p2s($this->admin))
        ->assertCreated()->assertJsonPath('warnings', ['multiple_stations']);
    $this->getJson('/api/v1/admin/structure/tree', p2s($this->admin))->assertOk()->assertJsonPath('warnings', ['multiple_stations']);

    $existing = Zone::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)->where('code', '<>', 'ST2')->firstOrFail();
    $this->postJson('/api/v1/admin/structure/zones', ['code' => $existing->code, 'name' => 'Clash', 'type' => 'zone'], p2s($this->admin))
        ->assertStatus(422)->assertJsonPath('error.code', 'zone_code_taken');
    $this->putJson("/api/v1/admin/structure/zones/{$existing->id}", ['name' => $existing->name.' (renamed)'], p2s($this->admin))->assertOk();
    $audit = p2sAudits('zone.update', $existing->id)->last();
    expect($audit->meta['before'])->toBe(['name' => $existing->name])->and($audit->meta['after'])->toBe(['name' => $existing->name.' (renamed)']);
});

// ---- tree and history (L21) --------------------------------------------------------------------

test('the tree lists zones, districts and churches, retired items on request, and each item has a history', function () {
    $church = p2sChurch($this->from, 'P2S Tree Church');
    $tree = $this->getJson('/api/v1/admin/structure/tree', p2s($this->admin))->assertOk()->json();
    $district = collect($tree['zones'])->flatMap(fn ($z) => $z['districts'])->firstWhere('id', $this->from->id);
    expect(collect($district['churches'])->pluck('id'))->toContain($church->id)
        ->and($tree['counts']['churches'])->toBe(Church::withoutGlobalScope('conference')->where('conference_id', $this->cuc()->id)->whereNull('retired_on')->count());

    $ids = fn ($zones) => collect($zones)->flatMap(fn ($z) => collect($z['districts'])->flatMap(fn ($d) => $d['churches']))->pluck('id')->all();
    expect($ids($this->getJson('/api/v1/admin/structure/tree?search=P2S%20Tree', p2s($this->admin))->assertOk()->json('zones')))->toBe([$church->id]);

    $this->putJson("/api/v1/admin/structure/churches/{$church->id}", ['name' => 'P2S Tree Church Renamed', 'contact_phone' => '0772 123456'], p2s($this->admin))
        ->assertOk()->assertJsonPath('church.contact_phone', '+256772123456');
    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/retire", ['retired_on' => p2sStart(1)], p2s($this->admin))->assertOk();

    $later = p2sStart(1);
    expect($ids($this->getJson("/api/v1/admin/structure/tree?include_retired=1&on={$later}", p2s($this->admin))->json('zones')))->toContain($church->id)
        ->and($ids($this->getJson("/api/v1/admin/structure/tree?on={$later}", p2s($this->admin))->json('zones')))->not->toContain($church->id);

    $history = $this->getJson("/api/v1/admin/structure/churches/{$church->id}/history", p2s($this->admin))->assertOk()->json();
    expect(collect($history['data'])->pluck('action')->all())->toBe(['church.retire', 'church.update'])
        ->and($history['data'][0]['retired_on'])->toBe($later)
        ->and($history['data'][1]['before']['name'])->toBe('P2S Tree Church')
        ->and($history['data'][1]['after']['name'])->toBe('P2S Tree Church Renamed')
        ->and($history['data'][1]['by']['id'])->toBe($this->admin->id)
        ->and($history['placements'][0]['parent'])->toBe(['id' => $this->from->id, 'name' => $this->from->name]);
});

// ---- permissions (L21) -------------------------------------------------------------------------

test('only the IT admin manages structure; officers rename; pastors keep their own district register; others are refused', function () {
    $church = p2sChurch($this->from, 'P2S Perm Church');
    $secretary = $this->makeUser('executive_secretary');
    $pastor = $this->makeUser('district_pastor', $this->from);
    $director = $this->makeUser('departmental_director');
    $treasurer = $this->makeUser('church_treasurer');

    foreach ([$secretary, $pastor, $director, $treasurer] as $user) {
        $this->getJson('/api/v1/admin/structure/tree', p2s($user))->assertForbidden();
        $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => p2sStart()], p2s($user))->assertForbidden();
        $this->postJson('/api/v1/admin/structure/zones', ['code' => 'NOPE', 'name' => 'Nope', 'type' => 'zone'], p2s($user))->assertForbidden();
        $this->getJson("/api/v1/admin/structure/churches/{$church->id}/history", p2s($user))->assertForbidden();
    }

    // Officers rename churches and districts anywhere, audited with before and after.
    $this->putJson("/api/v1/churches/{$church->id}", ['name' => 'P2S Perm Church (sec)'], p2s($secretary))->assertOk();
    $audit = p2sAudits('church.update', $church->id)->last();
    expect($audit->meta['before']['name'])->toBe('P2S Perm Church')->and($audit->meta['after']['name'])->toBe('P2S Perm Church (sec)')
        ->and($audit->user_id)->toBe($secretary->id);
    $this->putJson("/api/v1/districts/{$this->to->id}", ['name' => 'Masaka Renamed'], p2s($secretary))->assertOk()->assertJsonPath('district.name', 'Masaka Renamed');
    $audit = p2sAudits('district.update', $this->to->id)->last();
    expect($audit->meta['before']['name'])->toBe('Masaka')->and($audit->meta['after']['name'])->toBe('Masaka Renamed');
    // ... but never move or retire.
    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $this->to->id], p2s($secretary))->assertForbidden();
    $this->putJson("/api/v1/churches/{$church->id}", ['active' => false], p2s($secretary))->assertForbidden();

    // Pastors maintain their own district's churches, audited; not districts, not other districts.
    $this->postJson('/api/v1/churches', ['district_id' => $this->from->id, 'name' => 'P2S Pastor Church', 'type' => 'company'], p2s($pastor))->assertCreated();
    $created = Church::withoutGlobalScope('conference')->where('name', 'P2S Pastor Church')->firstOrFail();
    expect(p2sAudits('church.create', $created->id)->last()->meta['after']['name'])->toBe('P2S Pastor Church');
    $this->putJson("/api/v1/churches/{$church->id}", ['type' => 'branch'], p2s($pastor))->assertOk();
    expect(p2sAudits('church.update', $church->id)->last()->meta['after']['type'])->toBe('branch');
    $this->putJson("/api/v1/districts/{$this->from->id}", ['name' => 'Nope'], p2s($pastor))->assertForbidden();
    $this->postJson('/api/v1/churches', ['district_id' => $this->to->id, 'name' => 'P2S Elsewhere', 'type' => 'company'], p2s($pastor))->assertForbidden();
    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $this->to->id], p2s($pastor))->assertForbidden();

    // Directors do not edit the register.
    $this->putJson("/api/v1/churches/{$church->id}", ['name' => 'Nope'], p2s($director))->assertForbidden();
    $this->putJson("/api/v1/districts/{$this->from->id}", ['name' => 'Nope'], p2s($director))->assertForbidden();

    // Phase 1's PUT /churches move by the IT admin still works, from the suggested date, audited as before.
    $this->putJson("/api/v1/churches/{$church->id}", ['district_id' => $this->to->id], p2s($this->admin))
        ->assertOk()->assertJsonPath('church.district_id', $this->to->id);
    $audit = p2sAudits('church.update', $church->id)->last();
    expect($audit->meta['from_district_id'])->toBe($this->from->id)->and($audit->meta['to_district_id'])->toBe($this->to->id)
        ->and($audit->meta['from_date'])->toBe(p2sStart());
});

// ---- registration (D24, D25, D39) --------------------------------------------------------------

test('registration accepts an associate pastor\'s church in the chosen district and refuses others', function () {
    $church = p2sChurch($this->from, 'P2S Associate Church');
    $elsewhere = p2sChurch($this->to, 'P2S Elsewhere Church');
    $base = [
        'name' => 'P2S Associate', 'password' => 'Secret-pass1', 'zone_id' => $this->from->zone_id,
        'district_id' => $this->from->id, 'position' => 'associate_pastor', 'accept_policy' => true,
    ];

    $this->postJson('/api/v1/auth/register', [...$base, 'phone' => '0772000101', 'email' => 'p2s.a1@example.test', 'church_id' => $elsewhere->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'church_not_in_district');
    $this->postJson('/api/v1/auth/register', [...$base, 'phone' => '0772000102', 'email' => 'p2s.a2@example.test', 'church_id' => $church->id])
        ->assertCreated();
    $user = User::query()->where('email', 'p2s.a2@example.test')->firstOrFail();
    expect(Posting::withoutGlobalScopes()->where('user_id', $user->id)->value('church_id'))->toBe($church->id);
    // Still optional, as on the IT admin's account form.
    $this->postJson('/api/v1/auth/register', [...$base, 'phone' => '0772000103', 'email' => 'p2s.a3@example.test'])->assertCreated();

    // A retired church cannot be chosen.
    p2sIn(fn () => $church->update(['retired_on' => p2sToday()->subDay()->toDateString()]));
    $this->postJson('/api/v1/auth/register', [...$base, 'phone' => '0772000104', 'email' => 'p2s.a4@example.test', 'church_id' => $church->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'church_not_in_district');
    $this->postJson('/api/v1/auth/register', [...$base, 'position' => 'church_treasurer', 'phone' => '0772000105', 'email' => 'p2s.a5@example.test', 'church_id' => $church->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'church_required');
});

// ---- the app's calls, end to end ---------------------------------------------------------------

test('the structure console calls the app makes answer in the documented shapes', function () {
    $headers = p2s($this->admin);
    $church = p2sChurch($this->from, 'P2S Smoke Church');

    $tree = $this->getJson('/api/v1/admin/structure/tree', $headers)->assertOk()
        ->assertJsonStructure(['on', 'zones' => [['id', 'code', 'name', 'type', 'retired_on', 'districts']], 'unplaced' => ['districts', 'churches'], 'warnings', 'counts' => ['zones', 'stations', 'districts', 'churches']])
        ->json();
    $row = collect($tree['zones'])->flatMap(fn ($z) => $z['districts'])->flatMap(fn ($d) => $d['churches'])->firstWhere('id', $church->id);
    expect(array_keys($row))->toContain('id', 'district_id', 'district', 'zone', 'name', 'type', 'active', 'sort', 'zone_id', 'type_name', 'retired_on', 'location', 'contact_name', 'contact_phone', 'contact_email', 'pending_move');

    $this->getJson('/api/v1/admin/structure/types', $headers)->assertOk()->assertJsonStructure(['data' => [['id', 'level', 'key', 'name', 'sort', 'retired_on', 'in_use']]]);
    $this->putJson("/api/v1/admin/structure/churches/{$church->id}", ['location' => 'Plot 1'], $headers)->assertOk()->assertJsonPath('church.location', 'Plot 1');

    $preview = $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move/preview", ['district_id' => $this->to->id, 'from_date' => p2sStart()], $headers)
        ->assertOk()->assertJsonStructure(['item' => ['kind', 'id', 'name'], 'from', 'to', 'from_date', 'min_date', 'suggested_date', 'allowed', 'refusal', 'applies',
            'moves' => ['drafts' => ['count', 'items']], 'stays' => ['sent' => ['count', 'items'], 'earlier_drafts' => ['count', 'items']], 'blocked_by', 'postings'])->json();
    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move", ['district_id' => $this->to->id, 'from_date' => $preview['suggested_date']], $headers)
        ->assertOk()->assertJsonStructure(['church', 'applied', 'preview']);

    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/retire/preview", ['retired_on' => p2sStart(1)], $headers)
        ->assertOk()->assertJsonStructure(['item', 'retired_on', 'min_date', 'suggested_date', 'allowed', 'refusal', 'blocked_by', 'active_children' => ['count', 'items'], 'drafts' => ['count', 'items']]);

    $history = $this->getJson("/api/v1/admin/structure/churches/{$church->id}/history", $headers)->assertOk()
        ->assertJsonStructure(['item' => ['kind', 'id', 'name'], 'placements' => [['parent' => ['id', 'name'], 'from_date', 'to_date']], 'data' => [['id', 'action', 'at', 'by', 'before', 'after', 'from_date', 'retired_on']]])
        ->json();
    $move = collect($history['data'])->firstWhere('action', 'church.move');
    expect($move['before'])->toMatchArray(['district_id' => $this->from->id, 'district' => $this->from->name])
        ->and($move['after'])->toMatchArray(['district_id' => $this->to->id, 'district' => $this->to->name]);
});

// ---- tenant scoping ----------------------------------------------------------------------------

test('structure management is scoped to the admin\'s conference', function () {
    $other = Conference::query()->create(['name' => 'Other Conference P2S', 'slug' => 'other-p2s']);
    [$otherZone, $otherDistrict, $otherChurch] = app(CurrentConference::class)->within($other->id, function () {
        $zone = Zone::query()->create(['code' => 'OZ', 'name' => 'Other Zone', 'type' => 'zone', 'sort' => 1]);
        $district = District::query()->create(['zone_id' => $zone->id, 'name' => 'Other District']);
        $church = Church::query()->create(['district_id' => $district->id, 'name' => 'Other Church', 'type' => 'organised']);

        return [$zone, $district, $church];
    });
    StructureType::withoutGlobalScope('conference')->create(['conference_id' => $other->id, 'level' => 'church', 'key' => 'othertype', 'name' => 'Other type', 'sort' => 1]);
    $church = p2sChurch($this->from, 'P2S Tenant Church');
    $headers = p2s($this->admin);

    $tree = $this->getJson('/api/v1/admin/structure/tree?include_retired=1', $headers)->assertOk()->json();
    expect(collect($tree['zones'])->pluck('id'))->not->toContain($otherZone->id)
        ->and(json_encode($tree))->not->toContain('Other Church');
    expect(collect($this->getJson('/api/v1/admin/structure/types?include_retired=1', $headers)->json('data'))->pluck('key'))->not->toContain('othertype');

    $this->getJson("/api/v1/admin/structure/churches/{$otherChurch->id}/history", $headers)->assertNotFound();
    $this->putJson("/api/v1/admin/structure/churches/{$otherChurch->id}", ['name' => 'Hijack'], $headers)->assertNotFound();
    $this->postJson("/api/v1/admin/structure/districts/{$otherDistrict->id}/retire", ['retired_on' => p2sStart(1)], $headers)->assertNotFound();
    $this->postJson("/api/v1/admin/structure/churches/{$church->id}/move", ['district_id' => $otherDistrict->id, 'from_date' => p2sStart()], $headers)
        ->assertStatus(422);
    $this->postJson('/api/v1/admin/structure/districts', ['zone_id' => $otherZone->id, 'name' => 'Sneaky'], $headers)->assertStatus(422);
    $this->postJson('/api/v1/admin/structure/churches', ['district_id' => $this->from->id, 'name' => 'Sneaky', 'type' => 'othertype'], $headers)->assertStatus(422);

    expect($church->fresh()->district_id)->toBe($this->from->id)
        ->and(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $otherChurch->id)->value('conference_id'))->toBe($other->id)
        ->and(StructureTimeline::churchIds($otherDistrict->id, StructureTimeline::today($other->id), $other->id))->toBe([$otherChurch->id]);
});
