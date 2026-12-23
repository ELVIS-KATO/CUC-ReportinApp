<?php

use App\Models\User;
use App\Services\TemporaryPasswordService;
use App\Support\Access;
use App\Support\Rules\PasswordRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

// D79: a password being set is 8 to 12 characters with at least one letter and one number.

const D79_SHORT = 'The password is too short. Use 8 to 12 characters, with at least one letter and one number.';
const D79_LONG = 'The password is too long. Use 8 to 12 characters, with at least one letter and one number.';
const D79_MIX = 'The password needs at least one letter and one number. Use 8 to 12 characters.';
/** 16 characters: a password set before D79, which must keep working at sign-in. */
const D79_EXISTING = 'Old-passphrase-1';

beforeEach(function () {
    Notification::fake();
    RateLimiter::clear('login:ip:127.0.0.1');
    $this->admin = $this->makeUser(Access::IT_ADMIN);
    $this->pastor = $this->makeUser(Access::DISTRICT_PASTOR, $this->district('Bunga Central'), attributes: [
        'email' => 'rule.pastor@example.test', 'password' => D79_EXISTING,
    ]);

    // Sends a new password to one of the endpoints that set one.
    $this->setPassword = function (string $endpoint, string $password) {
        app('auth')->forgetGuards();
        $confirmed = ['password' => $password, 'password_confirmation' => $password];

        return match ($endpoint) {
            'register' => $this->postJson('/api/v1/auth/register', [
                'name' => 'Rule Pastor', 'phone' => '0772 555111', 'email' => 'rule.new@example.test', 'password' => $password,
                'zone_id' => $this->district('Makerere')->zone_id, 'district_id' => $this->district('Makerere')->id,
                'position' => 'district_pastor', 'accept_policy' => true,
            ]),
            'self-service reset' => $this->postJson('/api/v1/auth/reset-password', [
                'email' => $this->pastor->email, 'token' => Password::broker()->createToken($this->pastor), ...$confirmed,
            ]),
            'change' => $this->postJson('/api/v1/auth/password', ['current_password' => D79_EXISTING, ...$confirmed], $this->tokenHeaders($this->pastor)),
            'admin create' => $this->postJson('/api/v1/admin/users', [
                'name' => 'Rule Secretary', 'email' => 'rule.secretary@example.test', 'role' => Access::EXECUTIVE_SECRETARY, 'password' => $password,
            ], $this->tokenHeaders($this->admin)),
            'admin reset' => $this->postJson("/api/v1/admin/users/{$this->pastor->id}/reset-password", ['password' => $password], $this->tokenHeaders($this->admin)),
        };
    };
});

dataset('d79 endpoints', ['register', 'self-service reset', 'change', 'admin create', 'admin reset']);

it('refuses a password outside the rule wherever one is set, and the message states the rule', function (string $endpoint, string $password, string $message) {
    ($this->setPassword)($endpoint, $password)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonPath('error.message', $message)
        ->assertJsonPath('error.details', [['field' => 'password', 'message' => $message]]);

    expect(Hash::check(D79_EXISTING, $this->pastor->fresh()->password))->toBeTrue()
        ->and(User::query()->whereIn('email', ['rule.new@example.test', 'rule.secretary@example.test'])->exists())->toBeFalse();
})->with('d79 endpoints')->with([
    '7 characters' => ['Abcdef1', D79_SHORT],
    '13 characters' => ['Abcdefgh1234X', D79_LONG],
    'no number' => ['Abcdefghij', D79_MIX],
    'no letter' => ['1234567890', D79_MIX],
]);

it('accepts 8 and 12 characters with a letter and a number wherever one is set', function (string $endpoint, string $password) {
    ($this->setPassword)($endpoint, $password)->assertSuccessful();
})->with('d79 endpoints')->with(['8 characters' => 'Abcdef12', '12 characters' => 'Abcdefgh1234']);

it('applies no rule at sign-in: passwords set before D79 keep working whatever their length', function (string $existing) {
    $user = $this->makeUser(Access::DISTRICT_PASTOR, attributes: ['email' => 'legacy@example.test', 'password' => $existing]);

    $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => $existing])->assertOk();
})->with(['16 characters' => D79_EXISTING, '40 characters' => str_repeat('Long-pass-', 4), 'shorter than 8' => 'Ab1']);

it('counts characters, not bytes, and checks the 72-byte bcrypt ceiling', function () {
    $passes = fn (string $password): bool => Validator::make(['password' => $password], ['password' => [new PasswordRule]])->passes();

    expect($passes('Ëkyalo-2026é'))->toBeTrue() // 12 characters, 14 bytes
        ->and($passes('Ëkyalo-2026éé'))->toBeFalse();

    config(['auth.password_max_length' => 40]);
    expect($passes(str_repeat('é', 37).'1'))->toBeFalse() // 38 characters but 75 bytes
        ->and($passes(str_repeat('e', 37).'1'))->toBeTrue();
});

it('takes the limits from config and states them in the messages', function () {
    config(['auth.password_min_length' => 10, 'auth.password_max_length' => 16]);
    $message = fn (string $password): ?string => Validator::make(['password' => $password], ['password' => [new PasswordRule]])->errors()->first('password') ?: null;

    expect($message('Abcdefgh1'))->toBe('The password is too short. Use 10 to 16 characters, with at least one letter and one number.')
        ->and($message('Abcdefghijklmn12'))->toBeNull()
        ->and($message('Abcdefghijklmno12'))->toBe('The password is too long. Use 10 to 16 characters, with at least one letter and one number.')
        ->and($message('Abcdefghijklmn'))->toBe('The password needs at least one letter and one number. Use 10 to 16 characters.');

    ($this->setPassword)('change', 'Abcdefghijkl1234')->assertOk();
});

it('generates temporary passwords of 12 letters and digits that satisfy the rule, without look-alike characters', function () {
    $generated = collect(range(1, 300))->map(fn () => TemporaryPasswordService::generate());

    $generated->each(function (string $password) {
        expect($password)->toMatch('/^[A-HJ-NP-Za-km-np-z2-9]{12}$/')
            ->toMatch('/[A-Za-z]/')
            ->toMatch('/\d/')
            ->and(Validator::make(['password' => $password], ['password' => [new PasswordRule]])->passes())->toBeTrue();
    });
    expect($generated->unique())->toHaveCount(300)
        ->and(implode('', $generated->all()))->not->toMatch('/[0Oo1lI]/');

    // A lower configured maximum still gives a password that fits.
    config(['auth.password_max_length' => 10]);
    expect(strlen(TemporaryPasswordService::generate()))->toBe(10);
});

it('signs in with a generated temporary password', function () {
    $temporary = ($this->setPassword)('admin reset', '')->assertOk()->json('temporary_password');
    app('auth')->forgetGuards();

    expect($temporary)->toHaveLength(12);
    $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => $temporary])->assertOk();
});
