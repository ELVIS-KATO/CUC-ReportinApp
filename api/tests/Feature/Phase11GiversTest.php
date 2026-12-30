<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\AuditorAssignment;
use App\Models\Church;
use App\Models\District;
use App\Models\Giver;
use App\Models\Posting;
use App\Models\User;
use App\Services\Treasury\AuditorAssignments;
use App\Support\Access;
use App\Support\CurrentConference;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Auth;

/*
 * Phase 11 (L303, D2, D32, D47, D51, D93): the givers list, merges, rights requests, retention,
 * church local funds, auditor assignments (L310.2) and the treasurer's seat (L301.3).
 */

function p11H(User $user): array
{
    Auth::forgetGuards();

    return test()->tokenHeaders($user);
}

function p11In(callable $fn): mixed
{
    return app(CurrentConference::class)->within(test()->cuc()->id, $fn);
}

function p11Church(District $district, string $name): Church
{
    return p11In(fn () => Church::query()->create(['district_id' => $district->id, 'name' => $name, 'type' => 'organised']));
}

function p11Treasurer(Church $church, string $position = Posting::CHURCH_TREASURER): User
{
    $user = test()->makeUser(Access::CHURCH_TREASURER);
    p11In(fn () => Posting::query()->create([
        'user_id' => $user->id, 'post_type' => Posting::TYPE_CHURCH, 'position' => $position,
        'district_id' => $church->district_id, 'church_id' => $church->id, 'status' => 'active', 'starts_on' => now()->subDay()->toDateString(),
    ]));

    return $user;
}

function p11NewGiver(User $treasurer, Church $church, string $name, string $gender = 'F', array $extra = []): array
{
    $version = test()->getJson('/api/v1/givers/notice', p11H($treasurer))->assertOk()->json('version');

    return test()->postJson("/api/v1/churches/{$church->id}/givers",
        ['name' => $name, 'gender' => $gender, 'notice_version' => $version, 'informed' => true, ...$extra], p11H($treasurer))
        ->assertCreated()->json('giver');
}

function p11Audits(string $action): int
{
    return AuditLog::withoutGlobalScope('conference')->where('action', $action)->count();
}

test('a treasurer adds givers with the notice and consent; similar names are shown first; the list is D2 only and audited (L303)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Givers Church');
    $treasurer = p11Treasurer($church);
    $pastor = $this->makeUser('district_pastor', $district);
    $officer = $this->makeUser('executive_treasurer');
    $director = $this->makeUser('departmental_director');
    $itAdmin = $this->makeUser('it_admin');

    $notice = $this->getJson('/api/v1/givers/notice?locale=lg', p11H($treasurer))->assertOk()->json();
    expect($notice['version'])->toBe(1)->and($notice['placeholder'])->toBeTrue()->and($notice['locale'])->toBe('en');

    $url = "/api/v1/churches/{$church->id}/givers";
    // Consent is required; an old notice version is refused with the current one.
    $this->postJson($url, ['name' => 'Nakato Sarah', 'gender' => 'F', 'notice_version' => 1, 'informed' => false], p11H($treasurer))
        ->assertStatus(422)->assertJsonPath('error.code', 'consent_required');
    $this->postJson($url, ['name' => 'Nakato Sarah', 'gender' => 'F', 'notice_version' => 9, 'informed' => true], p11H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'notice_outdated')->assertJsonPath('error.details.version', 1);

    $sarah = p11NewGiver($treasurer, $church, 'Nakato Sarah');
    expect($sarah['name'])->toBe('Nakato Sarah')->and($sarah['gender'])->toBe('F')->and($sarah['notice_version'])->toBe(1);
    $entry = AuditLog::withoutGlobalScope('conference')->where('action', 'giver.create')->latest('id')->firstOrFail();
    expect(json_encode($entry->meta))->not->toContain('Nakato');

    // A similar name (accents, order, one letter) waits for "similar_seen".
    $this->postJson($url, ['name' => 'Sarah Nakató', 'gender' => 'F', 'notice_version' => 1, 'informed' => true], p11H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'similar_givers')->assertJsonPath('error.details.similar.0.id', $sarah['id']);
    $this->postJson($url, ['name' => 'Nakato Sara', 'gender' => 'F', 'notice_version' => 1, 'informed' => true], p11H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'similar_givers');
    $second = p11NewGiver($treasurer, $church, 'Nakato Sara', 'F', ['similar_seen' => true]);
    p11NewGiver($treasurer, $church, 'Mukasa John', 'M');

    // The type-ahead: normalised, best first, audited once per hour.
    $before = p11Audits('givers.view');
    $found = $this->getJson("{$url}?q=naka", p11H($treasurer))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(array_column($found->json('data'), 'id'))->toContain($sarah['id'], $second['id'])->not->toContain(null);
    $this->getJson("{$url}?q=nakat", p11H($treasurer))->assertOk();
    expect(p11Audits('givers.view'))->toBe($before + 1);

    // The list: D2 roles read it; a director and the IT admin never do.
    expect($this->getJson($url, p11H($pastor))->assertOk()->json('meta.total'))->toBe(3);
    $this->getJson($url, p11H($officer))->assertOk();
    $this->getJson($url, p11H($director))->assertForbidden();
    $this->getJson($url, p11H($itAdmin))->assertForbidden();
    // Only the church's treasurer adds or corrects.
    $this->postJson($url, ['name' => 'Someone Else', 'gender' => 'M', 'notice_version' => 1, 'informed' => true], p11H($pastor))->assertForbidden();
    $this->putJson("/api/v1/givers/{$sarah['id']}", ['name' => 'Nakato Sarah K.'], p11H($treasurer))->assertOk()->assertJsonPath('giver.name', 'Nakato Sarah K.');
    $other = p11Treasurer(p11Church($district, 'Other Church'));
    $this->putJson("/api/v1/givers/{$sarah['id']}", ['name' => 'X Y'], p11H($other))->assertForbidden();
});

test('a merge is proposed by the treasurer and decided by the district pastor; B counts under A (D93, L303.4)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Merge Church');
    $treasurer = p11Treasurer($church);
    $pastor = $this->makeUser('district_pastor', $district);
    $otherPastor = $this->makeUser('district_pastor', $this->district('Masaka'));
    $a = p11NewGiver($treasurer, $church, 'Okello Peter', 'M');
    $b = p11NewGiver($treasurer, $church, 'Okelo Peter', 'M', ['similar_seen' => true]);

    $merge = $this->postJson("/api/v1/churches/{$church->id}/giver-merges", ['keep_id' => $a['id'], 'merge_id' => $b['id']], p11H($treasurer))
        ->assertCreated()->json('merge');
    expect($merge['status'])->toBe('pending');
    expect(AppNotification::withoutGlobalScope('conference')->where('type', 'giver_merge_proposed')->where('user_id', $pastor->id)->exists())->toBeTrue();
    $this->postJson("/api/v1/churches/{$church->id}/giver-merges", ['keep_id' => $b['id'], 'merge_id' => $a['id']], p11H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'merge_pending');

    $this->postJson("/api/v1/giver-merges/{$merge['id']}/confirm", [], p11H($otherPastor))->assertNotFound();
    $this->postJson("/api/v1/giver-merges/{$merge['id']}/confirm", [], p11H($pastor))->assertOk()->assertJsonPath('merge.status', 'confirmed');
    $this->postJson("/api/v1/giver-merges/{$merge['id']}/refuse", ['note' => 'no'], p11H($pastor))->assertStatus(409)->assertJsonPath('error.code', 'merge_decided');

    expect(Giver::withoutGlobalScope('conference')->find($b['id'])->merged_into_id)->toBe($a['id']);
    $list = $this->getJson("/api/v1/churches/{$church->id}/givers", p11H($treasurer))->assertOk()->json('data');
    expect(array_column($list, 'id'))->toBe([$a['id']]);
    $this->putJson("/api/v1/givers/{$b['id']}", ['name' => 'Again'], p11H($treasurer))->assertStatus(409)->assertJsonPath('error.code', 'giver_merged');
});

test('a rights request is logged by the IT admin and carried out by the pastor, never read by the IT admin (D47, B1)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Rights Church');
    $treasurer = p11Treasurer($church);
    $pastor = $this->makeUser('district_pastor', $district);
    $itAdmin = $this->makeUser('it_admin');
    $giver = p11NewGiver($treasurer, $church, 'Achieng Ruth');

    $logged = $this->postJson('/api/v1/admin/giver-rights-requests', ['type' => 'access', 'church_id' => $church->id, 'giver_name' => 'Ruth Achieng'], p11H($itAdmin))
        ->assertCreated()->json('request');
    expect($logged['giver_id'])->toBeNull()->and($logged['status'])->toBe('open');
    $this->getJson('/api/v1/giver-rights-requests', p11H($itAdmin))->assertForbidden();
    $this->getJson('/api/v1/admin/giver-rights-requests', p11H($pastor))->assertForbidden();

    $this->postJson("/api/v1/giver-rights-requests/{$logged['id']}/match", ['giver_id' => $giver['id']], p11H($pastor))
        ->assertOk()->assertJsonPath('request.giver_id', $giver['id']);
    $views = p11Audits('giving.view');
    $this->get("/api/v1/giver-rights-requests/{$logged['id']}/export.pdf", p11H($pastor))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/api/v1/giver-rights-requests/{$logged['id']}/export.xlsx", p11H($pastor))->assertOk();
    expect(p11Audits('giving.view'))->toBe($views + 2)->and(p11Audits('giver_rights.export'))->toBeGreaterThanOrEqual(2);

    $this->postJson("/api/v1/giver-rights-requests/{$logged['id']}/close", ['outcome' => 'done', 'note' => 'Copy handed over'], p11H($pastor))
        ->assertOk()->assertJsonPath('request.status', 'done');
    $this->postJson("/api/v1/giver-rights-requests/{$logged['id']}/close", ['outcome' => 'done', 'note' => 'again'], p11H($pastor))
        ->assertStatus(409)->assertJsonPath('error.code', 'rights_request_closed');
    $admin = collect($this->getJson('/api/v1/admin/giver-rights-requests', p11H($itAdmin))->assertOk()->json('data'))->firstWhere('id', $logged['id']);
    expect($admin['status'])->toBe('done')->and($admin['giver_id'])->toBeNull()->and($admin['outcome_note'])->toBe('Copy handed over');

    // A correction request corrects the list entry.
    $fix = $this->postJson('/api/v1/admin/giver-rights-requests', ['type' => 'correction', 'church_id' => $church->id, 'giver_name' => 'Achieng Ruth', 'details' => 'Spelling'], p11H($itAdmin))
        ->assertCreated()->json('request');
    $this->postJson("/api/v1/giver-rights-requests/{$fix['id']}/match", ['giver_id' => $giver['id']], p11H($pastor))->assertOk();
    $this->postJson("/api/v1/giver-rights-requests/{$fix['id']}/correct", ['name' => 'Achieng Ruth N.'], p11H($pastor))
        ->assertOk()->assertJsonPath('giver.name', 'Achieng Ruth N.');
});

test('the givers list and its search answer 120 a minute per person, then 429 (L303.2, L340.8)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Limit Church');
    $treasurer = p11Treasurer($church);
    $headers = p11H($treasurer);
    $url = "/api/v1/churches/{$church->id}/givers";
    foreach (range(1, 120) as $i) {
        Auth::forgetGuards();
        $this->getJson($i % 2 === 0 ? $url.'?q=Na' : $url.'?per_page=1', $headers)->assertOk();
    }
    Auth::forgetGuards();
    $this->getJson($url, $headers)->assertStatus(429);
    // The limit is the person's: the district pastor still reads the list.
    $this->getJson($url, p11H($this->makeUser('district_pastor', $district)))->assertOk();
    // A minute later the treasurer reads again.
    $this->travel(61)->seconds();
    Auth::forgetGuards();
    $this->getJson($url, $headers)->assertOk();
});

test('retention only counts until a system owner confirms it (L303.6)', function () {
    $owner = $this->makeUser('system_owner');
    $itAdmin = $this->makeUser('it_admin');
    $conference = $this->cuc();
    // A conference that removes names after its period (D101: the default keeps everything, FinalFinishTest).
    Settings::instance()->write($conference->id, 'privacy.retention', ['giving_rows' => ['years' => 7, 'action' => 'anonymise']]);
    $this->postJson('/api/v1/admin/privacy/retention-confirmed', ['conference_id' => $conference->id, 'confirmed' => true, 'note' => 'Owner approved'], p11H($itAdmin))
        ->assertForbidden();
    $this->artisan('privacy:retention', ['--conference' => $conference->id])->expectsOutputToContain('Would anonymise (not confirmed)')->assertSuccessful();
    $this->postJson('/api/v1/admin/privacy/retention-confirmed', ['conference_id' => $conference->id, 'confirmed' => true, 'note' => 'Owner approved'], p11H($owner))
        ->assertOk()->assertJsonPath('confirmed', true);
    Settings::instance()->forget();
    expect(Settings::instance()->get('privacy.retention_confirmed', $conference->id))->toBeTrue();
    $this->artisan('privacy:retention', ['--conference' => $conference->id])->expectsOutputToContain('Anonymised 0 row(s)')->assertSuccessful();
    expect(p11Audits('privacy.retention.confirm'))->toBe(1);
});

test('local funds take the lowest free slot up to the maximum and wait for the pastor (L304.2)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Local Fund Church');
    $treasurer = p11Treasurer($church);
    $pastor = $this->makeUser('district_pastor', $district);

    $first = $this->postJson("/api/v1/churches/{$church->id}/local-funds", ['label' => 'Building fund'], p11H($treasurer))->assertCreated()->json('local_fund');
    expect($first['slot'])->toBe(1)->and($first['status'])->toBe('pending');
    // D97 (P49): up to five church-named columns.
    foreach (['Choir', 'Youth', 'Welfare', 'Women'] as $label) {
        $this->postJson("/api/v1/churches/{$church->id}/local-funds", ['label' => $label], p11H($treasurer))->assertCreated();
    }
    $this->postJson("/api/v1/churches/{$church->id}/local-funds", ['label' => 'Sixth'], p11H($treasurer))
        ->assertStatus(409)->assertJsonPath('error.code', 'local_columns_full');
    $this->postJson("/api/v1/local-funds/{$first['id']}/approve", [], p11H($pastor))->assertOk()->assertJsonPath('local_fund.status', 'approved');
    $this->postJson("/api/v1/local-funds/{$first['id']}/approve", [], p11H($pastor))->assertStatus(409)->assertJsonPath('error.code', 'local_fund_decided');
    $renamed = $this->putJson("/api/v1/local-funds/{$first['id']}", ['label' => 'New building'], p11H($treasurer))->assertOk()->json('local_fund');
    expect($renamed['status'])->toBe('pending')->and($renamed['slot'])->toBe(1)->and($renamed['id'])->not->toBe($first['id']);
    $list = $this->getJson("/api/v1/churches/{$church->id}/local-funds", p11H($pastor))->assertOk();
    expect($list->json('max'))->toBe(5)->and(count($list->json('data')))->toBe(6);
});

test('an IT admin assignment waits for the Executive Treasurer and lapses after 7 days; hers applies at once (L310.2)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Audited Church');
    $treasurer = p11Treasurer($church);
    $itAdmin = $this->makeUser('it_admin');
    $et = $this->makeUser('executive_treasurer');
    $president = $this->makeUser('president');
    $auditor = $this->makeUser(Access::CHURCH_AUDITOR);
    $giversUrl = "/api/v1/churches/{$church->id}/givers";

    $pending = $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => now()->subDay()->toDateString()], p11H($itAdmin))
        ->assertCreated()->json('assignment');
    expect($pending['status'])->toBe('pending')->and($pending['lapses_at'])->not->toBeNull();
    expect(AppNotification::withoutGlobalScope('conference')->where('type', 'auditor_assignment_waiting')->where('user_id', $et->id)->exists())->toBeTrue();
    // Pending grants nothing.
    $this->getJson($giversUrl, p11H($auditor))->assertForbidden();
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/confirm", [], p11H($itAdmin))->assertForbidden();
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/confirm", [], p11H($president))->assertForbidden();

    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/confirm", [], p11H($et))->assertOk()->assertJsonPath('assignment.status', 'confirmed');
    $this->postJson("/api/v1/auditor-assignments/{$pending['id']}/decline", [], p11H($et))->assertStatus(409)->assertJsonPath('error.code', 'not_pending');
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'account.changed_by_admin')->where('subject_id', (string) $auditor->id)
        ->get()->contains(fn ($e) => ($e->meta['change'] ?? null) === 'auditor_assigned'))->toBeTrue();
    p11NewGiver($treasurer, $church, 'Kato Moses', 'M');
    $this->getJson($giversUrl, p11H($auditor))->assertOk()->assertJsonPath('meta.total', 1);
    $this->postJson($giversUrl, ['name' => 'X Y', 'gender' => 'M', 'notice_version' => 1, 'informed' => true], p11H($auditor))->assertForbidden();

    // An overlapping assignment is refused; another church's pending one lapses after 7 days.
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $church->id, 'starts_on' => now()->toDateString()], p11H($et))
        ->assertStatus(409)->assertJsonPath('error.code', 'assignment_overlaps');
    $second = p11Church($district, 'Second Audited');
    $late = $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $second->id, 'starts_on' => now()->toDateString()], p11H($itAdmin))
        ->assertCreated()->json('assignment');
    $this->travel(8)->days();
    $this->artisan('confirmations:lapse')->assertSuccessful();
    expect(AuditorAssignment::withoutGlobalScope('conference')->find($late['id'])->confirmation())->toBe(AuditorAssignment::LAPSED);
    $this->postJson("/api/v1/auditor-assignments/{$late['id']}/confirm", [], p11H($et))->assertStatus(409)->assertJsonPath('error.code', 'not_pending');

    // The Executive Treasurer's own assignment applies at once.
    $direct = $this->postJson('/api/v1/auditor-assignments', ['user_id' => $auditor->id, 'church_id' => $second->id, 'starts_on' => now()->subDay()->toDateString()], p11H($et))
        ->assertCreated()->json('assignment');
    expect($direct['status'])->toBe('confirmed')->and($direct['lapses_at'])->toBeNull();
    expect(AuditorAssignments::lapse())->toBe(0);
    // Not an auditor: refused.
    $this->postJson('/api/v1/auditor-assignments', ['user_id' => $president->id, 'church_id' => $second->id, 'starts_on' => now()->toDateString()], p11H($et))
        ->assertStatus(422)->assertJsonPath('error.code', 'not_an_auditor');
});

test('approving a treasurer is refused while the seat has a live holder (D63, L301.3)', function () {
    $district = $this->district('Makerere');
    $church = p11Church($district, 'Seat Church');
    $holder = p11Treasurer($church);
    $pastor = $this->makeUser('district_pastor', $district);
    $pending = User::factory()->create(['conference_id' => $this->cuc()->id, 'status' => 'pending']);
    p11In(fn () => Posting::query()->create([
        'user_id' => $pending->id, 'post_type' => Posting::TYPE_CHURCH, 'church_id' => $church->id, 'district_id' => $district->id,
        'position' => Posting::CHURCH_TREASURER, 'status' => 'pending', 'starts_on' => now()->toDateString(),
    ]));
    $this->postJson("/api/v1/treasurer-registrations/{$pending->id}/approve", [], p11H($pastor))
        ->assertStatus(409)->assertJsonPath('error.code', 'treasurer_seat_taken')->assertJsonPath('error.details.holder.id', $holder->id);
});
