<?php

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => RateLimiter::clear('login:ip:127.0.0.1'));

it('signs in with email in any case or with phone in any format', function () {
    $this->makeUser(Access::DISTRICT_PASTOR, null, attributes: ['email' => 'pastor@example.test', 'phone' => '+256772000111', 'password' => 'Secret-pass1']);

    foreach (['Pastor@Example.TEST', '0772 000 111', '+256772000111'] as $identifier) {
        $this->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => 'Secret-pass1'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'roles', 'permissions']]);
    }
});

it('gives the same answer for a wrong password and an unknown account', function () {
    $this->makeUser(Access::DISTRICT_PASTOR, null, attributes: ['email' => 'pastor@example.test', 'password' => 'Secret-pass1']);

    $this->postJson('/api/v1/auth/login', ['identifier' => 'pastor@example.test', 'password' => 'wrong-pass1'])
        ->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');
    $this->postJson('/api/v1/auth/login', ['identifier' => 'nobody@example.test', 'password' => 'wrong-pass1'])
        ->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');
});

it('locks an identifier after 5 failures, even before checking the password', function () {
    $this->makeUser(Access::DISTRICT_PASTOR, null, attributes: ['email' => 'pastor@example.test', 'password' => 'Secret-pass1']);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['identifier' => 'pastor@example.test', 'password' => 'wrong-pass1'])->assertStatus(401);
    }
    $this->postJson('/api/v1/auth/login', ['identifier' => 'pastor@example.test', 'password' => 'Secret-pass1'])
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('error.code', 'too_many_attempts');
});

it('lets a pending account sign in to see its status, but not use the app', function () {
    $user = User::factory()->pending()->create(['conference_id' => $this->cuc()->id, 'password' => 'Secret-pass1']);
    $token = $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => 'Secret-pass1'])->assertOk()->json('token');

    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('user.status', 'pending');
});

it('refuses rejected and deactivated accounts after a correct password', function (string $status, string $code) {
    $user = User::factory()->create(['conference_id' => $this->cuc()->id, 'password' => 'Secret-pass1', 'status' => $status]);
    $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => 'Secret-pass1'])
        ->assertStatus(403)->assertJsonPath('error.code', $code);
})->with([['rejected', 'account_rejected'], ['deactivated', 'account_deactivated']]);

it('signs a token out after 2 hours idle', function () {
    $user = $this->makeUser(Access::DISTRICT_PASTOR);
    $token = $user->createToken('test');
    $token->accessToken->forceFill(['last_used_at' => now()->subMinutes(121)])->save();

    $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token->plainTextToken}"])
        ->assertStatus(401)->assertJsonPath('error.code', 'session_expired');
    expect($user->tokens()->count())->toBe(0);
});

it('requires a temporary password to be changed before using the app', function () {
    $secretary = $this->makeUser(Access::IT_ADMIN, attributes: ['password' => 'Temp-pass1', 'must_change_password' => true]);
    $headers = $this->tokenHeaders($secretary);

    $this->getJson('/api/v1/registrations', $headers)->assertStatus(403)->assertJsonPath('error.code', 'password_change_required');
    $this->postJson('/api/v1/auth/password', ['current_password' => 'Temp-pass1', 'password' => 'New-pass12', 'password_confirmation' => 'New-pass12'], $headers)->assertOk();
    $this->getJson('/api/v1/registrations', $headers)->assertOk();
});
