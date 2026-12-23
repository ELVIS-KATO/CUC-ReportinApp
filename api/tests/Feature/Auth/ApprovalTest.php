<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Conference;
use App\Models\Posting;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentConference;
use Spatie\Permission\PermissionRegistrar;

function pendingPastor(string $district, string $position = 'district_pastor'): User
{
    $d = test()->district($district);
    $user = User::factory()->pending()->create(['conference_id' => $d->conference_id]);
    app(CurrentConference::class)->within($d->conference_id, fn () => Posting::query()->create([
        'user_id' => $user->id, 'district_id' => $d->id, 'position' => $position, 'status' => 'pending',
    ]));

    return $user;
}

it('lets the IT admin list pending registrations, and nobody else (D19)', function (string $role, int $status) {
    pendingPastor('Wakiso');
    $this->getJson('/api/v1/registrations', $this->tokenHeaders($this->makeUser($role)))->assertStatus($status);
})->with([
    [Access::PRESIDENT, 403], [Access::EXECUTIVE_SECRETARY, 403], [Access::EXECUTIVE_TREASURER, 403], [Access::IT_ADMIN, 200],
    [Access::DISTRICT_PASTOR, 403], [Access::ASSOCIATE_PASTOR, 403], [Access::ZONE_LEADER, 403],
    [Access::DEPARTMENTAL_DIRECTOR, 403], [Access::OFFICER_ASSISTANT, 403], [Access::DELEGATED_USER, 403],
]);

it('approves: activates the posting, grants the matching role and notifies the pastor', function (string $position, string $role) {
    $pastor = pendingPastor('Wakiso', $position);
    $this->postJson("/api/v1/registrations/{$pastor->id}/approve", [], $this->tokenHeaders($this->makeUser(Access::IT_ADMIN)))->assertOk();

    $pastor->refresh();
    app(PermissionRegistrar::class)->setPermissionsTeamId($pastor->conference_id);
    expect($pastor->status)->toBe('approved')
        ->and($pastor->hasRole($role))->toBeTrue()
        ->and(Posting::withoutGlobalScopes()->where('user_id', $pastor->id)->value('status'))->toBe('active')
        ->and(AppNotification::query()->where('user_id', $pastor->id)->value('type'))->toBe('account_approved');
})->with([['district_pastor', Access::DISTRICT_PASTOR], ['associate_pastor', Access::ASSOCIATE_PASTOR]]);

it('approves a second District Pastor with a warning (D31: overlap is allowed, listed to fix)', function () {
    $this->makeUser(Access::DISTRICT_PASTOR, $this->district('Wakiso'));
    $headers = $this->tokenHeaders($this->makeUser(Access::IT_ADMIN));

    $second = pendingPastor('Wakiso');
    $this->getJson('/api/v1/registrations', $headers)->assertJsonPath('data.0.conflict', true);
    $this->postJson("/api/v1/registrations/{$second->id}/approve", [], $headers)->assertOk();
    expect(AuditLog::withoutGlobalScope('conference')->where('action', 'user.approve')->where('subject_id', (string) $second->id)
        ->first()->meta['warnings'] ?? [])->toContain('post_over_filled');

    $associate = pendingPastor('Wakiso', 'associate_pastor');
    $this->postJson("/api/v1/registrations/{$associate->id}/approve", [], $headers)->assertOk();
});

it('no longer blocks a second active District Pastor in the database (D31)', function () {
    $first = $this->makeUser(Access::DISTRICT_PASTOR, $this->district('Kawempe'));
    $second = $this->makeUser(Access::DISTRICT_PASTOR);

    app(CurrentConference::class)->within($first->conference_id, fn () => Posting::query()->create([
        'user_id' => $second->id, 'district_id' => $this->district('Kawempe')->id, 'position' => 'district_pastor', 'status' => 'active',
    ]));
    expect(Posting::withoutGlobalScopes()->where('district_id', $this->district('Kawempe')->id)->where('status', 'active')->count())->toBe(2);
});

it('rejects with a reason and refuses to decide twice', function () {
    $pastor = pendingPastor('Matugga');
    $headers = $this->tokenHeaders($this->makeUser(Access::IT_ADMIN));

    $this->postJson("/api/v1/registrations/{$pastor->id}/reject", ['reason' => 'Unknown to the office'], $headers)->assertOk();
    expect($pastor->refresh()->status)->toBe('rejected')
        ->and(AppNotification::query()->where('user_id', $pastor->id)->value('body'))->toBe('Unknown to the office');

    $this->postJson("/api/v1/registrations/{$pastor->id}/approve", [], $headers)
        ->assertStatus(409)->assertJsonPath('error.code', 'already_decided');
});

it('never lets approvers act on another conference or on themselves', function () {
    $secretary = $this->makeUser(Access::IT_ADMIN, attributes: ['status' => 'approved']);
    $other = Conference::query()->create(['name' => 'Other Conference', 'slug' => 'other']);
    $foreign = User::factory()->pending()->create(['conference_id' => $other->id]);

    $headers = $this->tokenHeaders($secretary);
    $this->postJson("/api/v1/registrations/{$foreign->id}/approve", [], $headers)->assertStatus(404);
    $this->postJson("/api/v1/registrations/{$secretary->id}/approve", [], $headers)
        ->assertStatus(403)->assertJsonPath('error.code', 'own_registration');
});
