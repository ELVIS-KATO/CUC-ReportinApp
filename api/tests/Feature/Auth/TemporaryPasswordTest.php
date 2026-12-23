<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use App\Support\Access;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

// D76: passwords the IT admin sets are temporary.

const D76_OWN_PASSWORD = 'My-own-pass9';
const D76_CHOSEN_TEMPORARY = 'Chosen-Tmp-4';

beforeEach(function () {
    RateLimiter::clear('login:ip:127.0.0.1');
    Notification::fake();
    $this->admin = $this->makeUser(Access::IT_ADMIN);
    $this->pastor = $this->makeUser(Access::DISTRICT_PASTOR, $this->district('Bunga Central'), attributes: [
        'email' => 'temp.pastor@example.test', 'password' => 'Old-passphrase-1',
    ]);
    // A user who holds a temporary password; with $expires false, one flagged before D76 (no expiry).
    $this->temporaryUser = fn (string $role = Access::DISTRICT_PASTOR, bool $expires = true): User => $this->makeUser($role, attributes: [
        'password' => D76_CHOSEN_TEMPORARY, 'must_change_password' => true, 'password_temporary_until' => $expires ? now()->addHours(72) : null,
    ]);
    $this->adminHeaders = fn (): array => $this->tokenHeaders($this->admin);
});

/** Bearer headers for a token string. */
function d76Bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
}

/** The IT admin resets the user's password; returns the temporary password. */
function d76Reset(array $adminHeaders, User $user, ?string $password = null): string
{
    $temporary = test()->postJson("/api/v1/admin/users/{$user->id}/reset-password", array_filter(['password' => $password]), $adminHeaders)
        ->assertOk()->json('temporary_password');
    app('auth')->forgetGuards();

    return $temporary;
}

/** Signs in and returns the plain token. */
function d76SignIn(string $identifier, string $password): string
{
    $token = test()->postJson('/api/v1/auth/login', ['identifier' => $identifier, 'password' => $password])->assertOk()->json('token');
    app('auth')->forgetGuards();

    return $token;
}

it('makes the password set on a new account temporary for 72 hours, audited and emailed without the password', function () {
    $this->freezeSecond();
    $res = $this->postJson('/api/v1/admin/users', [
        'name' => 'New Secretary', 'email' => 'new.secretary@example.test', 'role' => Access::EXECUTIVE_SECRETARY, 'password' => D76_CHOSEN_TEMPORARY,
    ], $this->tokenHeaders($this->admin))->assertCreated();

    $user = User::query()->where('email', 'new.secretary@example.test')->firstOrFail();
    expect($user->must_change_password)->toBeTrue()
        ->and($user->password_temporary_until->equalTo(now()->addHours(72)))->toBeTrue()
        ->and($res->json('temporary_password'))->toBe(D76_CHOSEN_TEMPORARY)
        ->and($res->json('temporary_password_expires_at'))->toBe(now()->addHours(72)->toIso8601String())
        ->and($res->json('user.password_temporary_until'))->toBe(now()->addHours(72)->toIso8601String());

    $log = AuditLog::query()->where('action', 'auth.temporary_password_set')->where('subject_id', (string) $user->id)->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->meta)->toMatchArray(['reason' => 'create', 'emailed' => true, 'expires_at' => now()->addHours(72)->toIso8601String()])
        ->and(json_encode($log->meta))->not->toContain(D76_CHOSEN_TEMPORARY);

    Notification::assertSentTo($user, TemporaryPasswordNotification::class, function (TemporaryPasswordNotification $notification) use ($user) {
        $mail = $notification->toMail($user);
        $text = implode(' ', [$mail->subject, ...$mail->introLines, ...$mail->outroLines, $mail->actionUrl]);

        return $notification instanceof ShouldQueue
            && $notification->afterCommit === true
            && ! str_contains($text, D76_CHOSEN_TEMPORARY)
            && str_contains($text, now()->addHours(72)->setTimezone('Africa/Kampala')->format('j M Y, H:i'));
    });
});

it('resets a password to a temporary one, chosen or generated, signs every device out, audits and emails', function () {
    $this->freezeSecond();
    $this->pastor->createToken('phone');

    expect(d76Reset(($this->adminHeaders)(), $this->pastor, D76_CHOSEN_TEMPORARY))->toBe(D76_CHOSEN_TEMPORARY);
    $this->pastor->refresh();
    expect($this->pastor->must_change_password)->toBeTrue()
        ->and($this->pastor->password_temporary_until->equalTo(now()->addHours(72)))->toBeTrue()
        ->and(Hash::check(D76_CHOSEN_TEMPORARY, $this->pastor->password))->toBeTrue()
        ->and($this->pastor->tokens()->count())->toBe(0);

    $log = AuditLog::query()->where('action', 'auth.temporary_password_set')->where('subject_id', (string) $this->pastor->id)->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->meta['reason'])->toBe('reset')
        ->and(json_encode($log->meta))->not->toContain(D76_CHOSEN_TEMPORARY);
    expect(AuditLog::query()->where('action', 'user.reset_password')->where('subject_id', (string) $this->pastor->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->pastor, TemporaryPasswordNotification::class);

    $generated = d76Reset(($this->adminHeaders)(), $this->pastor);
    expect($generated)->toMatch('/^[A-HJ-NP-Za-km-np-z2-9]{12}$/') // D79: 12 letters and digits, no look-alikes
        ->and(Hash::check($generated, $this->pastor->fresh()->password))->toBeTrue();
    Notification::assertSentToTimes($this->pastor, TemporaryPasswordNotification::class, 2);

    $this->postJson("/api/v1/admin/users/{$this->pastor->id}/reset-password", ['password' => 'short'], $this->tokenHeaders($this->admin))
        ->assertUnprocessable();
});

it('signs in with an unexpired temporary password, audits it and shows only a minimal profile', function () {
    $temporary = d76Reset(($this->adminHeaders)(), $this->pastor);

    $login = $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => $temporary])->assertOk();
    expect($login->json('user.must_change_password'))->toBeTrue()
        ->and($login->json('user.password_temporary_until'))->not->toBeNull()
        ->and($login->json('user.roles'))->toBe([])
        ->and($login->json('user.permissions'))->toBe([])
        ->and($login->json('user.postings'))->toBe([])
        ->and($login->json('user.all_postings'))->toBe([])
        ->and($login->json('user.recipient_forms'))->toBe([]);

    $log = AuditLog::query()->where('action', 'auth.login')->where('user_id', $this->pastor->id)->sole();
    expect($log->meta)->toBe(['temporary_password' => true]);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', d76Bearer($login->json('token')))->assertOk()
        ->assertJsonPath('user.must_change_password', true)
        ->assertJsonPath('user.permissions', []);
});

it('refuses every other route while a temporary password is in force', function (string $method, string $uri) {
    $user = ($this->temporaryUser)();
    $this->json($method, $uri, [], $this->tokenHeaders($user))
        ->assertForbidden()->assertJsonPath('error.code', 'password_change_required');
})->with([
    ['GET', '/api/v1/me/summary'],
    ['PATCH', '/api/v1/me/preferences'],
    ['GET', '/api/v1/my/forms'],
    ['GET', '/api/v1/forms'],
    ['GET', '/api/v1/submissions'],
    ['GET', '/api/v1/submissions/999999'],
    ['GET', '/api/v1/dashboard'],
    ['GET', '/api/v1/notifications'],
    ['GET', '/api/v1/churches'],
    ['GET', '/api/v1/search?q=bunga'],
    ['POST', '/api/v1/devices'],
    ['GET', '/api/v1/admin/overview'],
]);

it('refuses admin routes to an IT admin with a temporary password before any permission check', function (string $uri) {
    $admin = ($this->temporaryUser)(Access::IT_ADMIN);
    $this->getJson($uri, $this->tokenHeaders($admin))
        ->assertForbidden()->assertJsonPath('error.code', 'password_change_required');
})->with(['/api/v1/admin/users', '/api/v1/admin/audit-logs', '/api/v1/registrations', '/api/v1/admin/settings']);

it('still answers me and sign-out while a temporary password is in force', function () {
    $user = ($this->temporaryUser)();
    $token = $user->createToken('app')->plainTextToken;

    $this->getJson('/api/v1/me', d76Bearer($token))->assertOk()->assertJsonPath('user.must_change_password', true);
    $this->postJson('/api/v1/auth/logout', [], d76Bearer($token))->assertOk();
    expect($user->tokens()->count())->toBe(0);
});

it('expires an unused temporary password after 72 hours', function () {
    $this->freezeSecond();
    d76Reset(($this->adminHeaders)(), $this->pastor, D76_CHOSEN_TEMPORARY);

    $this->travel(71)->hours();
    d76SignIn($this->pastor->email, D76_CHOSEN_TEMPORARY);

    $this->travel(2)->hours();
    $tokensBefore = $this->pastor->tokens()->count();
    $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => D76_CHOSEN_TEMPORARY])
        ->assertUnauthorized()->assertJsonPath('error.code', 'temporary_password_expired')->assertJsonMissingPath('token');
    // A wrong password still gets the generic answer: the expiry is shown only to the right password.
    $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => 'Wrong-passphrase-2'])
        ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_credentials');

    expect($this->pastor->tokens()->count())->toBe($tokensBefore)
        ->and(AuditLog::query()->where('action', 'auth.temporary_password_expired')->where('user_id', $this->pastor->id)->count())->toBe(1);
});

it('counts the 72 hours from when the IT admin sets the password, not from the first sign-in (D78)', function () {
    $this->freezeSecond();
    $setAt = now()->toImmutable();
    d76Reset(($this->adminHeaders)(), $this->pastor, D76_CHOSEN_TEMPORARY);

    // First used 70 hours later: the expiry does not move.
    $this->travel(70)->hours();
    d76SignIn($this->pastor->email, D76_CHOSEN_TEMPORARY);
    expect($this->pastor->fresh()->password_temporary_until->equalTo($setAt->addHours(72)))->toBeTrue();

    // 72 hours and one second after it was set, 2 hours after the first sign-in: expired.
    $this->travel(2)->hours();
    $this->travel(1)->seconds();
    $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => D76_CHOSEN_TEMPORARY])
        ->assertUnauthorized()->assertJsonPath('error.code', 'temporary_password_expired');
});

it('changing the temporary password clears it, signs out the other devices, keeps this one and audits it', function () {
    $temporary = d76Reset(($this->adminHeaders)(), $this->pastor);
    $here = d76SignIn($this->pastor->email, $temporary);
    $other = d76SignIn($this->pastor->email, $temporary);

    $this->postJson('/api/v1/auth/password', [
        'current_password' => $temporary, 'password' => D76_OWN_PASSWORD, 'password_confirmation' => D76_OWN_PASSWORD,
    ], d76Bearer($here))->assertOk();

    $this->pastor->refresh();
    expect($this->pastor->must_change_password)->toBeFalse()
        ->and($this->pastor->password_temporary_until)->toBeNull()
        ->and(Hash::check(D76_OWN_PASSWORD, $this->pastor->password))->toBeTrue()
        ->and($this->pastor->tokens()->count())->toBe(1);

    $log = AuditLog::query()->where('action', 'auth.password_changed')->where('user_id', $this->pastor->id)->sole();
    expect($log->meta)->toBe(['was_temporary' => true, 'tokens_revoked' => true])
        ->and(json_encode($log->meta))->not->toContain(D76_OWN_PASSWORD)->not->toContain($temporary);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/my/forms', d76Bearer($here))->assertOk();
    $this->getJson('/api/v1/me', d76Bearer($here))->assertOk()->assertJsonPath('user.must_change_password', false)
        ->assertJsonPath('user.password_temporary_until', null);
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/me', d76Bearer($other))->assertUnauthorized();

    $this->postJson('/api/v1/auth/login', ['identifier' => $this->pastor->email, 'password' => $temporary])
        ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_credentials');
    d76SignIn($this->pastor->email, D76_OWN_PASSWORD);
});

it('refuses a wrong current password and a new password equal to the current one', function () {
    $user = ($this->temporaryUser)();
    $headers = $this->tokenHeaders($user);

    $this->postJson('/api/v1/auth/password', [
        'current_password' => 'Not-the-password-1', 'password' => D76_OWN_PASSWORD, 'password_confirmation' => D76_OWN_PASSWORD,
    ], $headers)->assertUnprocessable()->assertJsonPath('error.code', 'current_password_wrong');
    $this->postJson('/api/v1/auth/password', [
        'current_password' => D76_CHOSEN_TEMPORARY, 'password' => D76_CHOSEN_TEMPORARY, 'password_confirmation' => D76_CHOSEN_TEMPORARY,
    ], $headers)->assertUnprocessable()->assertJsonPath('error.code', 'password_unchanged');
    $this->postJson('/api/v1/auth/password', [
        'current_password' => D76_CHOSEN_TEMPORARY, 'password' => 'short', 'password_confirmation' => 'short',
    ], $headers)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('throttles password change attempts per account', function () {
    $user = ($this->temporaryUser)();
    $headers = $this->tokenHeaders($user);
    $body = ['current_password' => 'Not-the-password-1', 'password' => D76_OWN_PASSWORD, 'password_confirmation' => D76_OWN_PASSWORD];

    foreach (range(1, 6) as $_) {
        $this->postJson('/api/v1/auth/password', $body, $headers)->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/password', $body, $headers)->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});

it('records a voluntary change as not temporary', function () {
    $headers = $this->tokenHeaders($this->pastor);
    $this->postJson('/api/v1/auth/password', [
        'current_password' => 'Old-passphrase-1', 'password' => D76_OWN_PASSWORD, 'password_confirmation' => D76_OWN_PASSWORD,
    ], $headers)->assertOk();

    expect(AuditLog::query()->where('action', 'auth.password_changed')->where('user_id', $this->pastor->id)->sole()->meta['was_temporary'])->toBeFalse();
    Notification::assertNotSentTo($this->pastor, TemporaryPasswordNotification::class);
});

it('leaves the self-service reset unaffected: it never sets a temporary password and clears one', function () {
    $user = ($this->temporaryUser)();
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => $user->email, 'token' => $token, 'password' => D76_OWN_PASSWORD, 'password_confirmation' => D76_OWN_PASSWORD,
    ])->assertOk();

    $user->refresh();
    expect($user->must_change_password)->toBeFalse()
        ->and($user->password_temporary_until)->toBeNull();
    Notification::assertNotSentTo($user, TemporaryPasswordNotification::class);

    $login = $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => D76_OWN_PASSWORD])->assertOk();
    expect($login->json('user.must_change_password'))->toBeFalse()
        ->and($login->json('user.permissions'))->not->toBeEmpty();
});

it('does not expire a flagged account with no expiry recorded (only before the D77 migration)', function () {
    $user = ($this->temporaryUser)(Access::DISTRICT_PASTOR, false);
    $this->travel(30)->days();

    $this->postJson('/api/v1/auth/login', ['identifier' => $user->email, 'password' => D76_CHOSEN_TEMPORARY])
        ->assertOk()->assertJsonPath('user.must_change_password', true);
});

it('guards every signed-in API route but me, logout and the password change', function () {
    $open = ['GET api/v1/me', 'POST api/v1/auth/logout', 'POST api/v1/auth/password'];
    $signedIn = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && in_array('auth:sanctum', $route->gatherMiddleware(), true));

    $unguarded = $signedIn
        ->reject(fn ($route) => in_array('password.changed', $route->gatherMiddleware(), true))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => "{$m} {$route->uri()}"))
        ->values()->all();

    expect($signedIn->count())->toBeGreaterThan(50)
        ->and($unguarded)->toEqualCanonicalizing($open);
});

it('gives accounts flagged before D76 the configured 72 hours from the moment the D77 migration runs', function () {
    $this->freezeSecond();
    $flagged = ($this->temporaryUser)(Access::DISTRICT_PASTOR, false);
    $flaggedDeleted = ($this->temporaryUser)(Access::DISTRICT_PASTOR, false);
    $flaggedDeleted->delete();
    $alreadyDated = ($this->temporaryUser)();
    $datedUntil = $alreadyDated->password_temporary_until;
    $updatedAt = DB::table('users')->where('id', $flagged->id)->value('updated_at');

    $this->travel(5)->hours();
    $migration = require database_path('migrations/2026_12_23_100002_expire_pre_d76_temporary_passwords.php');
    $migration->up();

    $until = fn (User $user) => User::withTrashed()->findOrFail($user->id)->password_temporary_until;
    expect($until($flagged)->equalTo(now()->addHours(72)))->toBeTrue()
        ->and($until($flaggedDeleted)->equalTo(now()->addHours(72)))->toBeTrue()
        ->and($until($alreadyDated)->equalTo($datedUntil))->toBeTrue()
        ->and($until($this->pastor))->toBeNull() // not flagged: untouched
        ->and(DB::table('users')->where('id', $flagged->id)->value('updated_at'))->toBe($updatedAt);

    // The account can still sign in to change its password until then, and not after.
    $this->travel(72)->hours();
    d76SignIn($flagged->email, D76_CHOSEN_TEMPORARY);
    $this->travel(1)->seconds();
    $this->postJson('/api/v1/auth/login', ['identifier' => $flagged->email, 'password' => D76_CHOSEN_TEMPORARY])
        ->assertUnauthorized()->assertJsonPath('error.code', 'temporary_password_expired');

    // down() leaves the expiries in place.
    $migration->down();
    expect($until($flagged))->not->toBeNull();
});

it('uses the configured hours in the D77 migration', function () {
    $this->freezeSecond();
    config(['auth.temporary_password_hours' => 24]);
    $flagged = ($this->temporaryUser)(Access::DISTRICT_PASTOR, false);

    (require database_path('migrations/2026_12_23_100002_expire_pre_d76_temporary_passwords.php'))->up();

    expect($flagged->fresh()->password_temporary_until->equalTo(now()->addHours(24)))->toBeTrue();
});
