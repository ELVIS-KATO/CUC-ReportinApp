<?php

use App\Models\AppNotification;
use App\Models\Posting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

function registration(array $overrides = []): array
{
    $district = test()->district('Makerere');

    return [
        'name' => 'Test Pastor',
        'phone' => '0772 123456',
        'email' => 'Test.Pastor@Example.test',
        'password' => 'Secret-pass1',
        'zone_id' => $district->zone_id,
        'district_id' => $district->id,
        'position' => 'district_pastor',
        'accept_policy' => true,
        ...$overrides,
    ];
}

it('lists every zone and district for the registration screen, including both Bungas', function () {
    $zones = $this->getJson('/api/v1/directory/registration')->assertOk()->json('conferences.0.zones');

    expect($zones)->toHaveCount(5)
        ->and(collect($zones)->sum(fn ($z) => count($z['districts'])))->toBe(41);
    $names = collect($zones)->flatMap(fn ($z) => collect($z['districts'])->pluck('name'));
    expect($names)->toContain('Bunga Central')->toContain('Bunga');
});

it('creates a pending account with a pending claim and normalised phone and email', function () {
    $this->postJson('/api/v1/auth/register', registration())->assertCreated()->assertJson(['status' => 'pending']);

    $user = User::query()->where('email', 'test.pastor@example.test')->firstOrFail();
    expect($user->status)->toBe('pending')
        ->and($user->phone)->toBe('+256772123456')
        ->and($user->policy_accepted_at)->not->toBeNull()
        ->and(Posting::withoutGlobalScopes()->where('user_id', $user->id)->value('status'))->toBe('pending');
});

it('notifies every approver of a new registration', function () {
    $secretary = $this->makeUser(Access::IT_ADMIN);
    $this->postJson('/api/v1/auth/register', registration())->assertCreated();

    expect(AppNotification::query()->where('user_id', $secretary->id)->value('type'))->toBe('registration_pending');
});

it('flags a District Pastor claim on a district that already has one', function () {
    $secretary = $this->makeUser(Access::IT_ADMIN);
    $this->makeUser(Access::DISTRICT_PASTOR, $this->district('Makerere'));

    $this->postJson('/api/v1/auth/register', registration())->assertCreated();

    expect(AppNotification::query()->where('user_id', $secretary->id)->value('type'))->toBe('posting_conflict');
});

it('refuses a district from another zone', function () {
    $other = $this->district('Entebbe');
    $this->postJson('/api/v1/auth/register', registration(['district_id' => $other->id]))
        ->assertStatus(422)->assertJsonPath('error.code', 'district_not_in_zone');
});

it('refuses a duplicate email or phone in the same conference', function () {
    $this->postJson('/api/v1/auth/register', registration())->assertCreated();
    $this->postJson('/api/v1/auth/register', registration(['email' => 'other@example.test']))
        ->assertStatus(409)->assertJsonPath('error.code', 'account_exists');
    $this->postJson('/api/v1/auth/register', registration(['phone' => '0700 999888', 'email' => 'TEST.pastor@example.test']))
        ->assertStatus(409);
});

it('enforces the password rule and the data policy', function (array $bad) {
    $this->postJson('/api/v1/auth/register', registration($bad))->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with([
    'too short' => [['password' => 'abc123']],
    'no number' => [['password' => 'onlyletters']],
    'no letter' => [['password' => '1234567890']],
    'over 12 characters (D79)' => [['password' => 'abcdefgh1234X']],
    'over 72 bytes' => [['password' => str_repeat('a1', 37)]],
    'policy not accepted' => [['accept_policy' => false]],
    'bad position' => [['position' => 'bishop']],
]);

it('carries a zone-leadership claim through approval, creating the leadership and both roles', function () {
    $this->postJson('/api/v1/auth/register', registration(['claims_zone_leadership' => true]))->assertCreated();

    $user = User::query()->where('email', 'test.pastor@example.test')->firstOrFail();
    $claim = Posting::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
    expect((bool) $claim->claims_zone_leadership)->toBeTrue();

    // the approver sees the claim in the pending list
    $secretary = $this->makeUser(Access::IT_ADMIN);
    $row = collect($this->getJson('/api/v1/registrations', $this->tokenHeaders($secretary))->json('data'))->firstWhere('id', $user->id);
    expect($row['claims_zone_leadership'])->toBeTrue()->and($row['zone_leadership_conflict'])->toBeFalse();

    Auth::forgetGuards();
    $this->postJson("/api/v1/registrations/{$user->id}/approve", [], $this->tokenHeaders($secretary))->assertOk();

    $district = test()->district('Makerere');
    expect(Posting::withoutGlobalScopes()->where('post_type', 'zone')->where('status', 'active')->where('zone_id', $district->zone_id)->where('user_id', $user->id)->exists())->toBeTrue();

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($user->conference_id);
    $fresh = $user->fresh();
    expect($fresh->hasRole('district_pastor'))->toBeTrue()->and($fresh->hasRole('zone_leader'))->toBeTrue();
    $registrar->setPermissionsTeamId(null);
});

it('ignores the leadership claim for associates; a taken seat is a warning, not a block (D31)', function () {
    // associate claims are dropped at registration
    $this->postJson('/api/v1/auth/register', registration(['position' => 'associate', 'claims_zone_leadership' => true]))->assertCreated();
    $associate = User::query()->where('email', 'test.pastor@example.test')->firstOrFail();
    expect((bool) Posting::withoutGlobalScopes()->where('user_id', $associate->id)->value('claims_zone_leadership'))->toBeFalse();

    // a district pastor claiming leadership of a zone that already has a leader is flagged, and approving adds a second holder
    $district = test()->district('Makerere');
    $incumbent = $this->makeUser(Access::ZONE_LEADER);
    $this->postToZone($incumbent, $district->zone_id);

    $this->postJson('/api/v1/auth/register', registration(['email' => 'second@example.test', 'phone' => '0773 654321', 'claims_zone_leadership' => true]))->assertCreated();
    $claimant = User::query()->where('email', 'second@example.test')->firstOrFail();

    $secretary = $this->makeUser(Access::IT_ADMIN);
    $row = collect($this->getJson('/api/v1/registrations', $this->tokenHeaders($secretary))->json('data'))->firstWhere('id', $claimant->id);
    expect($row['zone_leadership_conflict'])->toBeTrue();

    Auth::forgetGuards();
    $this->postJson("/api/v1/registrations/{$claimant->id}/approve", [], $this->tokenHeaders($secretary))->assertOk();
    expect(Posting::withoutGlobalScopes()->where('post_type', 'zone')->where('zone_id', $district->zone_id)->where('status', 'active')->count())->toBe(2);
});

it('creates a dual pastor+leader account in one step from the admin screen', function () {
    $district = test()->district('Makerere', 'CKZ');
    $res = $this->postJson('/api/v1/admin/users', [
        'name' => 'Dual Pastor', 'email' => 'dual@example.test',
        'role' => 'district_pastor', 'district_id' => $district->id, 'zone_leader' => true,
    ], $this->tokenHeaders($this->makeUser(Access::IT_ADMIN)))->assertCreated();

    $user = User::query()->where('email', 'dual@example.test')->firstOrFail();
    expect(Posting::withoutGlobalScopes()->where('post_type', 'zone')->where('status', 'active')->where('zone_id', $district->zone_id)->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(Posting::withoutGlobalScopes()->where('user_id', $user->id)->where('position', 'district_pastor')->where('status', 'active')->exists())->toBeTrue();
});

it('stores an associate as associate_pastor, also from the legacy input, and gives the district view once approved (D25, D61)', function (string $input) {
    $this->postJson('/api/v1/auth/register', registration(['position' => $input]))->assertCreated();
    $associate = User::query()->where('email', 'test.pastor@example.test')->firstOrFail();
    expect(Posting::withoutGlobalScopes()->where('user_id', $associate->id)->value('position'))->toBe('associate_pastor');

    $this->postJson("/api/v1/registrations/{$associate->id}/approve", [], $this->tokenHeaders($this->makeUser(Access::IT_ADMIN)))->assertOk();

    expect(Posting::withoutGlobalScopes()->where('user_id', $associate->id)->value('status'))->toBe('active');
    $this->app['auth']->forgetGuards(); // the next request signs in as the associate, not the approver
    $this->getJson('/api/v1/dashboard', $this->tokenHeaders($associate->fresh()))
        ->assertOk()->assertJsonPath('role_view', 'district');
})->with(['associate_pastor', 'associate']);

it('refuses an unknown position at registration', function () {
    $this->postJson('/api/v1/auth/register', registration(['position' => 'zone_leader']))
        ->assertStatus(422);
});
