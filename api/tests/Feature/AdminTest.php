<?php

use App\Models\Announcement;
use App\Models\Church;
use App\Models\Department;
use App\Models\District;
use App\Models\Posting;
use App\Models\User;
use App\Models\Zone;
use App\Support\CurrentConference;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    $this->admin = $this->makeUser('it_admin');
    $this->officer = $this->makeUser('executive_secretary');
    $this->pastor = $this->makeUser('district_pastor', $this->district('Bunga Central'));
    Auth::forgetGuards();
});

// ---------- users admin ----------

it('lists and searches conference users for users.manage holders only (the IT admin, D19)', function () {
    getJson('/api/v1/admin/users', $this->tokenHeaders($this->admin))->assertOk()->assertJsonStructure(['data']);
    Auth::forgetGuards();
    getJson('/api/v1/admin/users?search=bunga', $this->tokenHeaders($this->admin))->assertOk();
    Auth::forgetGuards();
    getJson('/api/v1/admin/users', $this->tokenHeaders($this->officer))->assertForbidden();
    Auth::forgetGuards();
    getJson('/api/v1/admin/users', $this->tokenHeaders($this->pastor))->assertForbidden();
});

it('creates a departmental account with a temporary password shown once', function () {
    $department = Department::withoutGlobalScope('conference')->where('key', 'health_ministries')->firstOrFail();
    $res = postJson('/api/v1/admin/users', [
        'name' => 'Dept Director', 'email' => 'dept@example.test',
        'role' => 'departmental_director', 'department_id' => $department->id,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $user = User::where('email', 'dept@example.test')->firstOrFail();
    expect($user->must_change_password)->toBeTrue()
        ->and($user->hasRole('departmental_director'))->toBeTrue()
        ->and($res->json('temporary_password'))->toBeString()
        ->and(DB::table('postings')->where('user_id', $user->id)->where('post_type', 'unit')->where('department_id', $department->id)->exists())->toBeTrue();
});

it('lets the admin choose the initial password for a new officer account', function () {
    $res = postJson('/api/v1/admin/users', [
        'name' => 'Exec Secretary', 'email' => 'execsec@example.test',
        'role' => 'executive_secretary', 'password' => 'Chosen-Passw0rd',
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $user = User::where('email', 'execsec@example.test')->firstOrFail();
    expect($user->must_change_password)->toBeTrue()
        ->and($user->hasRole('executive_secretary'))->toBeTrue()
        ->and(Hash::check('Chosen-Passw0rd', $user->password))->toBeTrue()
        ->and($res->json('temporary_password'))->toBe('Chosen-Passw0rd');
});

it('rejects a weak admin-chosen password', function () {
    postJson('/api/v1/admin/users', [
        'name' => 'Weak Pass', 'email' => 'weak@example.test',
        'role' => 'executive_treasurer', 'password' => 'short',
    ], $this->tokenHeaders($this->admin))->assertUnprocessable();
});

it('changes a posting keeping history; a second pastor is a warning, not a block (D31)', function () {
    $other = $this->district('Makerere');
    $res = postJson("/api/v1/admin/users/{$this->pastor->id}/posting", [
        'district_id' => $other->id, 'position' => 'district_pastor',
    ], $this->tokenHeaders($this->admin))->assertOk();

    $old = $this->pastor->postings()->where('district_id', $this->district('Bunga Central')->id)->first();
    expect($old->status)->toBe('ended')->and($old->ends_on)->not->toBeNull();
    expect($this->pastor->postings()->where('district_id', $other->id)->where('status', 'active')->exists())->toBeTrue();

    // A second pastor may overlap during a handover; the post shows on the to-fix list.
    $rival = $this->makeUser('district_pastor');
    postJson("/api/v1/admin/users/{$rival->id}/posting", [
        'district_id' => $other->id, 'position' => 'district_pastor',
    ], $this->tokenHeaders($this->admin))->assertOk();
    expect(collect(getJson('/api/v1/admin/postings/to-fix', $this->tokenHeaders($this->admin))->json('data'))->pluck('code'))->toContain('post_over_filled');
});

it('deactivates an account, revoking its tokens, and reactivates it', function () {
    $token = $this->pastor->createToken('x')->plainTextToken;
    postJson("/api/v1/admin/users/{$this->pastor->id}/deactivate", [], $this->tokenHeaders($this->admin))->assertOk();
    expect($this->pastor->fresh()->status)->toBe('deactivated')
        ->and($this->pastor->tokens()->count())->toBe(0);
    postJson("/api/v1/admin/users/{$this->pastor->id}/reactivate", [], $this->tokenHeaders($this->admin))->assertOk();
    expect($this->pastor->fresh()->status)->toBe('approved');
});

it('resets a password to a temporary one and forces a change', function () {
    $res = postJson("/api/v1/admin/users/{$this->pastor->id}/reset-password", [], $this->tokenHeaders($this->admin));
    $res->assertOk();
    $temporary = $res->json('temporary_password');
    expect($this->pastor->fresh()->must_change_password)->toBeTrue();

    // Sign in with the temporary password → every protected route demands the change.
    $login = postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => $temporary])->assertOk();
    $headers = ['Authorization' => 'Bearer '.$login->json('token'), 'Accept' => 'application/json'];
    Auth::forgetGuards(); // guard cache still holds the admin from the reset call
    getJson('/api/v1/my/forms', $headers)->assertForbidden();
    postJson('/api/v1/auth/password', [
        'current_password' => $temporary, 'password' => 'New-Password1', 'password_confirmation' => 'New-Password1',
    ], $headers)->assertOk();
    expect($this->pastor->fresh()->must_change_password)->toBeFalse();
});

// ---------- departments, zone leaders, assistants, delegations ----------

it('manages departments and members', function () {
    postJson('/api/v1/admin/departments', ['key' => 'literature', 'name' => 'Literature Ministry'], $this->tokenHeaders($this->admin))->assertCreated();
    $department = Department::withoutGlobalScope('conference')->where('key', 'literature')->firstOrFail();
    postJson("/api/v1/admin/departments/{$department->id}/members", ['user_id' => $this->pastor->id], $this->tokenHeaders($this->admin))->assertCreated();
    expect($this->pastor->fresh()->hasRole('departmental_director'))->toBeTrue();
    deleteJson("/api/v1/admin/departments/{$department->id}/members/{$this->pastor->id}", [], $this->tokenHeaders($this->admin))->assertOk();

    Auth::forgetGuards();
    postJson('/api/v1/admin/departments', ['key' => 'x2', 'name' => 'X'], $this->tokenHeaders($this->pastor))->assertForbidden();
});

it('narrows an officer assistant by the permissions JSON, role grant as ceiling', function () {
    $res = postJson('/api/v1/admin/assistants', [
        'user_id' => $this->pastor->id, 'officer_user_id' => $this->officer->id, 'permissions' => ['reports.export', 'users.manage'],
    ], $this->tokenHeaders($this->admin))->assertCreated();
    // users.manage is outside the assistant ceiling → intersected out
    expect($res->json('assistant.permissions'))->toBe(['reports.export']);

    $assistant = $this->pastor->fresh();
    expect($assistant->hasPermissionTo('reports.export'))->toBeTrue()
        ->and($assistant->hasPermissionTo('reports.view.all'))->toBeFalse();

    // /me reports the narrowed set so the app hides what the officer did not grant
    Auth::forgetGuards();
    $me = getJson('/api/v1/me', $this->tokenHeaders($assistant))->json('user');
    expect($me['permissions'])->toContain('reports.export')->not->toContain('reports.view.all');
});

it('creates and revokes delegations with the delegated_user role granted', function () {
    $res = postJson('/api/v1/admin/delegations', [
        'user_id' => $this->pastor->id, 'requested_by' => $this->officer->id, 'scope_type' => 'district',
        'scope_id' => $this->district('Makerere')->id, 'expires_on' => now()->addDays(10)->toDateString(),
    ], $this->tokenHeaders($this->admin))->assertCreated()
        ->assertJsonPath('delegation.requested_by', $this->officer->id);
    expect($this->pastor->fresh()->hasRole('delegated_user'))->toBeTrue();

    postJson("/api/v1/admin/delegations/{$res->json('delegation.id')}/revoke", [], $this->tokenHeaders($this->admin))->assertOk();
    expect(DB::table('delegations')->where('id', $res->json('delegation.id'))->value('revoked_at'))->not->toBeNull();
});

// ---------- currencies, settings, targets ----------

it('keeps one default currency and deactivates instead of deleting', function () {
    postJson('/api/v1/admin/currencies', ['code' => 'KES', 'name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'is_default' => true],
        $this->tokenHeaders($this->admin))->assertCreated();
    expect(DB::table('currencies')->where('code', 'UGX')->value('is_default'))->toBe(0)
        ->and(DB::table('currencies')->where('code', 'KES')->value('is_default'))->toBe(1);
    $kes = DB::table('currencies')->where('code', 'KES')->first();
    putJson("/api/v1/admin/currencies/{$kes->id}", ['active' => false], $this->tokenHeaders($this->admin))->assertOk();
    expect(DB::table('currencies')->where('id', $kes->id)->value('active'))->toBe(0);
});

it('updates settings and the due-date offset for new periods only', function () {
    putJson('/api/v1/admin/settings', ['name' => 'Renamed Conference', 'due_offset_days' => 9], $this->tokenHeaders($this->admin))->assertOk();
    expect($this->cuc()->fresh()->name)->toBe('Renamed Conference');
    // F2: the offset is written as cycle due_rule policies, not as a Setting row.
    $rule = DB::table('reporting_policies')->where('scope', 'cycle')->where('cycle', 'monthly')
        ->where('key', 'due_rule')->orderByDesc('effective_from')->value('value');
    expect(json_decode($rule, true)['days'])->toBe(9);

    Auth::forgetGuards();
    putJson('/api/v1/admin/settings', ['name' => 'Nope'], $this->tokenHeaders($this->officer))->assertForbidden();
});

it('cruds targets', function () {
    $res = postJson('/api/v1/admin/targets', [
        'form_key' => 'church_tithe_q', 'field_key' => 'tithe.total', 'scope_type' => 'conference',
        'year' => now()->year, 'value' => 1000000,
    ], $this->tokenHeaders($this->officer))->assertCreated();
    putJson('/api/v1/admin/targets/'.$res->json('target.id'), ['value' => 2000000], $this->tokenHeaders($this->officer))->assertOk();
    deleteJson('/api/v1/admin/targets/'.$res->json('target.id'), [], $this->tokenHeaders($this->officer))->assertOk();
});

// ---------- announcements, reminders, audit, purge, support ----------

it('publishes an announcement to the role audience with read tracking', function () {
    $res = postJson('/api/v1/admin/announcements', [
        'title' => 'Quarter close', 'body' => 'Submit by Friday.',
        'audience' => ['roles' => ['district_pastor']], 'publish' => true,
    ], $this->tokenHeaders($this->officer))->assertCreated();
    expect(Announcement::query()->find($res->json('announcement.id'))->audience_kind)->toBe('legacy');

    expect(DB::table('app_notifications')->where('type', 'announcement')->where('user_id', $this->pastor->id)->exists())->toBeTrue();

    Auth::forgetGuards();
    getJson('/api/v1/announcements', $this->tokenHeaders($this->pastor))->assertOk()->assertJsonFragment(['title' => 'Quarter close']);
    postJson("/api/v1/announcements/{$res->json('announcement.id')}/read", [], $this->tokenHeaders($this->pastor))->assertOk();
    expect(DB::table('announcement_reads')->where('announcement_id', $res->json('announcement.id'))->exists())->toBeTrue();
});

it('lets a departmental director notify all pastors, but not pastors themselves', function () {
    $dept = $this->makeUser('departmental_director');
    postJson('/api/v1/admin/announcements', [
        'title' => 'Health week', 'body' => 'All districts join the health emphasis.',
        'audience' => ['roles' => ['district_pastor', 'associate_pastor']], 'publish' => true,
    ], $this->tokenHeaders($dept))->assertCreated();
    expect(DB::table('app_notifications')->where('type', 'announcement')->where('user_id', $this->pastor->id)->exists())->toBeTrue();

    Auth::forgetGuards();
    postJson('/api/v1/admin/announcements', [
        'title' => 'Nope', 'body' => 'Pastors cannot send.',
        'audience' => ['roles' => ['district_pastor']], 'publish' => true,
    ], $this->tokenHeaders($this->pastor))->assertForbidden();
});

it('sends reminders to districts that have not submitted, deduped per day', function () {
    $period = DB::table('periods')->where('cycle', 'monthly')->first();
    $payload = ['form_key' => 'district_monthly', 'period_id' => $period->id];
    $first = postJson('/api/v1/admin/reminders', $payload, $this->tokenHeaders($this->officer))->assertOk();
    expect($first->json('recipients'))->toBeGreaterThan(0);
    $second = postJson('/api/v1/admin/reminders', $payload, $this->tokenHeaders($this->officer))->assertOk();
    expect($second->json('recipients'))->toBe(0);
});

it('lists audit logs for audit.view and purges soft-deleted rows only with the phrase', function () {
    $victim = $this->makeUser('district_pastor');
    $victim->delete();

    postJson('/api/v1/admin/purge', ['type' => 'users', 'id' => $victim->id, 'confirm' => 'WRONG'], $this->tokenHeaders($this->admin))->assertStatus(422);
    postJson('/api/v1/admin/purge', ['type' => 'users', 'id' => $victim->id, 'confirm' => 'PERMANENTLY DELETE'], $this->tokenHeaders($this->admin))->assertOk();
    expect(User::withTrashed()->find($victim->id))->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'data.purge')->exists())->toBeTrue();

    getJson('/api/v1/admin/audit-logs?action=data', $this->tokenHeaders($this->admin))->assertOk();
    Auth::forgetGuards();
    getJson('/api/v1/admin/audit-logs', $this->tokenHeaders($this->pastor))->assertForbidden();
    Auth::forgetGuards();
    postJson('/api/v1/admin/purge', ['type' => 'users', 'id' => 1, 'confirm' => 'PERMANENTLY DELETE'], $this->tokenHeaders($this->officer))->assertForbidden();
});

it('no longer serves the platform-owner support window (D62 interventions replace it)', function () {
    getJson('/api/v1/admin/support-access', $this->tokenHeaders($this->admin))->assertNotFound();
});

it('serves the zones+districts picker directory', function () {
    getJson('/api/v1/directory/org', $this->tokenHeaders($this->admin))->assertOk()
        ->assertJsonStructure(['zones' => [['id', 'code', 'districts' => [['id', 'name']]]]]);
});

// ---------- associate church attachment + zone leader dual posting ----------

it('posts an associate to a specific church inside their district', function () {
    $district = $this->district('Kampala A', 'KMZ');
    $church = Church::withoutGlobalScope('conference')->where('district_id', $district->id)->first()
        ?? app(CurrentConference::class)->within($district->conference_id,
            fn () => Church::query()->create(['district_id' => $district->id, 'name' => 'Attach Test Church', 'type' => 'organised']));

    $res = postJson('/api/v1/admin/users', [
        'name' => 'Associate One', 'email' => 'assoc1@example.test',
        'role' => 'associate_pastor', 'district_id' => $district->id,
        'position' => 'associate_pastor', 'church_id' => $church->id,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $posting = Posting::withoutGlobalScope('conference')->where('user_id', $res->json('user.id'))->firstOrFail();
    expect($posting->church_id)->toBe($church->id)
        ->and($res->json('user.postings.0.church'))->toBe($church->name);
});

it('rejects an associate church attachment outside the posting district', function () {
    $district = $this->district('Kampala A', 'KMZ');
    $other = $this->district('Kira Central', 'KMZ');
    $foreign = app(CurrentConference::class)->within($other->conference_id,
        fn () => Church::query()->create(['district_id' => $other->id, 'name' => 'Foreign Church X', 'type' => 'organised']));

    postJson('/api/v1/admin/users', [
        'name' => 'Associate Two', 'email' => 'assoc2@example.test',
        'role' => 'associate_pastor', 'district_id' => $district->id,
        'position' => 'associate_pastor', 'church_id' => $foreign->id,
    ], $this->tokenHeaders($this->admin))->assertUnprocessable();
});

it('allows multiple active associates in one district', function () {
    $district = $this->district('Kira Central', 'KMZ');
    foreach (['a1', 'a2'] as $n) {
        postJson('/api/v1/admin/users', [
            'name' => "Assoc {$n}", 'email' => "{$n}@example.test",
            'role' => 'associate_pastor', 'district_id' => $district->id,
        ], $this->tokenHeaders($this->admin))->assertCreated();
        Auth::forgetGuards();
    }
    expect(Posting::withoutGlobalScope('conference')
        ->where('district_id', $district->id)->where('position', 'associate_pastor')->where('status', 'active')->count())
        ->toBeGreaterThanOrEqual(2);
});

it('assigns a zone leader without any district — leaders need not pastor one', function () {
    $zone = Zone::withoutGlobalScope('conference')->where('code', 'SBS')->firstOrFail();
    $user = $this->makeUser('district_pastor', $this->district('Makerere', 'CKZ'));

    // A station director who also pastors a district is unusual (D38): a warning to acknowledge.
    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $user->id,
    ], $this->tokenHeaders($this->admin))->assertStatus(409)->assertJsonPath('error.details.warnings.0', 'station_director_has_district');
    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $user->id, 'acknowledge_warnings' => true,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    // leadership exists, but no pastoral posting was opened inside the zone
    expect(Posting::withoutGlobalScope('conference')->where('post_type', 'zone')->where('status', 'active')->where('zone_id', $zone->id)->where('user_id', $user->id)->exists())->toBeTrue();
    $zoneDistricts = District::withoutGlobalScope('conference')->where('zone_id', $zone->id)->pluck('id');
    expect(Posting::withoutGlobalScope('conference')->where('user_id', $user->id)
        ->whereIn('district_id', $zoneDistricts)->where('status', 'active')->exists())->toBeFalse();

    // a district outside the zone is still rejected
    Auth::forgetGuards();
    $other = $this->makeUser('district_pastor');
    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $other->id,
        'district_id' => $this->district('Makerere', 'CKZ')->id,
    ], $this->tokenHeaders($this->admin))->assertUnprocessable();
});

it('assigning a zone leader creates their district pastor posting and both roles', function () {
    $zone = Zone::withoutGlobalScope('conference')->where('code', 'SKZ')->firstOrFail();
    $district = $this->district('Najjanankumbi', 'SKZ');
    $user = $this->makeUser('district_pastor', $this->district('Makerere', 'CKZ'));

    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $user->id, 'district_id' => $district->id,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    expect(Posting::withoutGlobalScope('conference')->where('post_type', 'zone')->where('status', 'active')->where('zone_id', $zone->id)->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(Posting::withoutGlobalScope('conference')->where('user_id', $user->id)->where('district_id', $district->id)->where('position', 'district_pastor')->where('status', 'active')->exists())->toBeTrue();

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($user->conference_id);
    $fresh = $user->fresh();
    expect($fresh->hasRole('zone_leader'))->toBeTrue()->and($fresh->hasRole('district_pastor'))->toBeTrue();
    $registrar->setPermissionsTeamId(null);
});

it('a zone leader posting into a district that already has a pastor needs the warning acknowledged (D31)', function () {
    $zone = Zone::withoutGlobalScope('conference')->where('code', 'KMZ')->firstOrFail();
    $occupied = $this->district('Bunga Central', 'KMZ'); // $this->pastor already pastors it
    $user = $this->makeUser('district_pastor', $this->district('Makerere', 'CKZ'));

    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $user->id, 'district_id' => $occupied->id,
    ], $this->tokenHeaders($this->admin))->assertStatus(409)->assertJsonPath('error.code', 'posting_warnings');
    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $user->id, 'district_id' => $occupied->id, 'acknowledge_warnings' => true,
    ], $this->tokenHeaders($this->admin))->assertCreated();
});

it('skips the district requirement when the zone leader already pastors inside the zone', function () {
    $zone = Zone::withoutGlobalScope('conference')->where('code', 'KMZ')->firstOrFail();
    // $this->pastor already holds Bunga Central (KMZ)
    postJson('/api/v1/admin/zone-leaders', [
        'zone_id' => $zone->id, 'user_id' => $this->pastor->id,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    // no extra posting is opened: still exactly one active district_pastor posting for them
    expect(Posting::withoutGlobalScope('conference')->where('user_id', $this->pastor->id)
        ->where('position', 'district_pastor')->where('status', 'active')->count())->toBe(1);
});

it('creating a zone leader account can open the district posting in one step', function () {
    $zone = Zone::withoutGlobalScope('conference')->where('code', 'EKZ')->firstOrFail();
    $district = $this->district('Kireka', 'EKZ');

    $res = postJson('/api/v1/admin/users', [
        'name' => 'Zone Leader', 'email' => 'zleader@example.test',
        'role' => 'zone_leader', 'zone_id' => $zone->id, 'district_id' => $district->id,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $user = User::where('email', 'zleader@example.test')->firstOrFail();
    expect(Posting::withoutGlobalScope('conference')->where('post_type', 'zone')->where('status', 'active')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(Posting::withoutGlobalScope('conference')->where('user_id', $user->id)->where('district_id', $district->id)->where('position', 'district_pastor')->where('status', 'active')->exists())->toBeTrue();

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($user->conference_id);
    expect($user->fresh()->hasRole('district_pastor'))->toBeTrue();
    $registrar->setPermissionsTeamId(null);

    // a district outside the zone is rejected
    Auth::forgetGuards();
    postJson('/api/v1/admin/users', [
        'name' => 'Zone Leader Bad', 'email' => 'zleader2@example.test',
        'role' => 'zone_leader', 'zone_id' => $zone->id,
        'district_id' => $this->district('Makerere', 'CKZ')->id,
    ], $this->tokenHeaders($this->admin))->assertUnprocessable();
});
