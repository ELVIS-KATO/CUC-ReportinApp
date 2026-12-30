<?php

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\LoginChallenge;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\SecurityNotification;
use App\Notifications\SignInCodeNotification;
use App\Services\Auth\SecondStep;
use App\Support\Access;
use App\Support\Security\Base32;
use App\Support\Security\Totp;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
 * Phase 9, part 2 (L238, docs/p9/DESIGN.md, API_CONTRACT.md "Sign-in"): the second step at sign-in,
 * the enrolment-only session, recovery codes, the email fallback and its 72-hour block, and the
 * order with D76's temporary password.
 */

const P9S_PASSWORD = 'Second-step-9';

const P9S_CODES = ['ABCDE-FGHJK', 'BCDEF-GHJKM'];

beforeEach(function () {
    // An account of the role, signing in with P9S_PASSWORD; system owners are global (team 0).
    $this->account = function (string $role, array $attributes = []): User {
        if ($role === Access::SYSTEM_OWNER) {
            $user = User::factory()->create(['conference_id' => null, 'password' => P9S_PASSWORD, ...$attributes]);
            $registrar = app(PermissionRegistrar::class);
            $registrar->setPermissionsTeamId(0);
            $user->assignRole(Access::SYSTEM_OWNER);
            $registrar->setPermissionsTeamId(null);

            return $user;
        }

        return $this->makeUser($role, attributes: ['password' => P9S_PASSWORD, ...$attributes]);
    };
    $this->login = function (User $user, array $extra = []) {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['identifier' => $user->email ?: $user->phone, 'password' => P9S_PASSWORD, ...$extra]);
    };
    $this->step = function (string $challenge, string $method, string $code) {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/auth/second-step', ['challenge' => $challenge, 'method' => $method, 'code' => $code]);
    };
    $this->bearer = function (string $token): array {
        Auth::forgetGuards();

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    };
    $this->admin = $this->makeUser(Access::IT_ADMIN);
});

/** Every audit entry of the account, as one JSON string (to prove no secret is in it). */
function p9sAuditText(User $user): string
{
    return AuditLog::query()->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('subject_id', (string) $user->id))->get()
        ->map(fn (AuditLog $l) => $l->action.' '.json_encode($l->meta))->implode("\n");
}

dataset('p9 required roles', [
    Access::SYSTEM_OWNER, Access::IT_ADMIN, Access::PRESIDENT, Access::EXECUTIVE_SECRETARY, Access::EXECUTIVE_TREASURER,
    Access::DISTRICT_PASTOR, Access::ASSOCIATE_PASTOR, Access::CHURCH_TREASURER,
]);

// ---------------------------------------------------------------- who must use it (L238.2)

test('the second step is required for the always roles and every giving.view role, and for nobody else by default', function () {
    // Phase 11 (L310): the church auditor reads giving, so it needs the second step too.
    expect(SecondStep::requiredRoles())->toEqualCanonicalizing([
        Access::SYSTEM_OWNER, Access::IT_ADMIN, Access::PRESIDENT, Access::EXECUTIVE_SECRETARY, Access::EXECUTIVE_TREASURER,
        Access::DISTRICT_PASTOR, Access::ASSOCIATE_PASTOR, Access::CHURCH_TREASURER, Access::CHURCH_AUDITOR,
    ]);
    foreach (SecondStep::EXTRA_ROLE_OPTIONS as $role) {
        expect(SecondStep::requiredFor(($this->account)($role)))->toBeFalse("{$role} is not required by default");
    }
});

test('for every required role the password alone gives no token, only a challenge; the code then signs in', function (string $role) {
    $user = ($this->account)($role);
    $this->enrolSecondStep($user);
    $tokens = DB::table('personal_access_tokens')->count();

    $login = ($this->login)($user)->assertOk()
        ->assertJsonMissingPath('token')->assertJsonMissingPath('user')
        ->assertJsonPath('second_step.methods', ['totp', 'recovery', 'email'])
        ->assertJsonPath('second_step.attempts_left', 5)
        ->assertHeader('Cache-Control', 'no-store, private');
    $challenge = $login->json('second_step.challenge');
    expect(strlen($challenge))->toBe(64)
        ->and($login->json('second_step.email_hint'))->toBe(SecondStep::emailHint($user->email))
        ->and($login->json('second_step.email_hint'))->not->toBe($user->email)
        ->and($login->json('second_step.expires_at'))->toBe(now()->addMinutes(10)->toIso8601String())
        ->and(DB::table('personal_access_tokens')->count())->toBe($tokens)
        ->and(AuditLog::query()->where('action', 'auth.login')->where('user_id', $user->id)->exists())->toBeFalse()
        // Only the challenge's hash is kept.
        ->and(LoginChallenge::query()->where('user_id', $user->id)->sole()->token_hash)->toBe(hash('sha256', $challenge));

    $done = ($this->step)($challenge, 'totp', $this->totpCode($user))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('user.second_step', ['required' => true, 'enabled' => true, 'enrolment_required' => false]);
    expect($done->json('token'))->toBeString()
        ->and($done->json('user.roles'))->toContain($role)
        ->and(AuditLog::query()->where('action', 'auth.second_step.success')->where('user_id', $user->id)->sole()->meta)->toBe(['method' => 'totp'])
        ->and(AuditLog::query()->where('action', 'auth.login')->where('user_id', $user->id)->sole()->meta)->toMatchArray(['method' => 'totp', 'client' => 'web']);
    $this->getJson('/api/v1/me', ($this->bearer)($done->json('token')))->assertOk()->assertJsonPath('user.second_step.enabled', true);
})->with('p9 required roles');

test('a pending account is never asked to enrol: it keeps the pending answer until approved', function () {
    $pending = User::factory()->pending()->create(['conference_id' => $this->cuc()->id, 'password' => P9S_PASSWORD]);
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($this->cuc()->id);
    $pending->assignRole(Access::DISTRICT_PASTOR);
    $registrar->setPermissionsTeamId(null);

    $login = ($this->login)($pending)->assertOk()->assertJsonPath('user.status', 'pending')
        ->assertJsonPath('user.second_step', ['required' => true, 'enabled' => false, 'enrolment_required' => false]);
    $headers = ($this->bearer)($login->json('token'));
    $this->getJson('/api/v1/my/forms', $headers)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    Auth::forgetGuards();
    $this->getJson('/api/v1/me/summary', $headers)->assertOk();

    // Approved, the next sign-in starts the enrolment.
    $pending->forceFill(['status' => 'approved'])->save();
    ($this->login)($pending)->assertOk()->assertJsonPath('user.second_step.enrolment_required', true);
    $this->getJson('/api/v1/my/forms', $headers)->assertForbidden()->assertJsonPath('error.code', 'second_step_enrolment_required');
});

test('an optional role signs in with the password alone and may use everything', function () {
    $director = ($this->account)(Access::DEPARTMENTAL_DIRECTOR);

    $login = ($this->login)($director)->assertOk()
        ->assertJsonPath('user.second_step', ['required' => false, 'enabled' => false, 'enrolment_required' => false]);
    expect($login->json('user.permissions'))->not->toBeEmpty();
    $this->getJson('/api/v1/my/forms', ($this->bearer)($login->json('token')))->assertOk();
});

test('an optional role that turned the second step on gets a challenge too', function () {
    $leader = ($this->account)(Access::ZONE_LEADER);
    $this->enrolSecondStep($leader);

    ($this->login)($leader)->assertOk()->assertJsonMissingPath('token')->assertJsonPath('second_step.attempts_left', 5);
});

test('the extra-roles setting makes more roles required, at once for those already signed in', function () {
    $director = ($this->account)(Access::DEPARTMENTAL_DIRECTOR);
    $headers = $this->tokenHeaders($director);
    $this->getJson('/api/v1/my/forms', $headers)->assertOk();

    // Only the optional roles may be listed.
    $put = fn (array $roles) => $this->putJson('/api/v1/admin/settings', ['values' => ['security.second_step_extra_roles' => $roles]], $this->tokenHeaders($this->admin));
    Auth::forgetGuards();
    $put([Access::PRESIDENT])->assertStatus(422);
    Auth::forgetGuards();
    $put(['nobody'])->assertStatus(422);
    Auth::forgetGuards();
    $put([Access::DEPARTMENTAL_DIRECTOR])->assertOk();
    Settings::instance()->forget();
    expect(Settings::instance()->get('security.second_step_extra_roles', $this->cuc()->id))->toBe([Access::DEPARTMENTAL_DIRECTOR]);

    Auth::forgetGuards();
    $this->getJson('/api/v1/my/forms', $headers)->assertForbidden()->assertJsonPath('error.code', 'second_step_enrolment_required');
    ($this->login)($director)->assertOk()->assertJsonPath('user.second_step.enrolment_required', true)
        ->assertJsonPath('user.permissions', []);
    expect(SecondStep::requiredFor(($this->account)(Access::ZONE_LEADER)))->toBeFalse();
});

// ---------------------------------------------------------------- the enrolment-only session (L238.4)

test('a required account not yet enrolled gets a restricted session that can only enrol, change the password and sign out', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $login = ($this->login)($pastor)->assertOk()
        ->assertJsonPath('user.second_step', ['required' => true, 'enabled' => false, 'enrolment_required' => true])
        ->assertJsonPath('user.roles', [])->assertJsonPath('user.permissions', [])->assertJsonPath('user.postings', [])
        ->assertJsonPath('user.must_change_password', false)
        ->assertJsonPath('user.session.client', 'web');
    $headers = ($this->bearer)($login->json('token'));

    foreach (['/api/v1/my/forms', '/api/v1/dashboard', '/api/v1/me/summary', '/api/v1/me/sessions', '/api/v1/submissions/999999', '/api/v1/admin/users'] as $uri) {
        Auth::forgetGuards();
        $this->getJson($uri, $headers)->assertForbidden()->assertJsonPath('error.code', 'second_step_enrolment_required');
    }
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/recovery-codes', ['current_password' => P9S_PASSWORD, 'code' => '123456'], $headers)
        ->assertForbidden()->assertJsonPath('error.code', 'second_step_enrolment_required');
    Auth::forgetGuards();
    $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('user.second_step.enrolment_required', true)->assertJsonPath('user.permissions', []);
    Auth::forgetGuards();
    $this->getJson('/api/v1/me/second-step', $headers)->assertOk()
        ->assertJson(['required' => true, 'enabled' => false, 'method' => null, 'confirmed_at' => null, 'recovery_codes_left' => 0, 'pending' => null])
        ->assertJsonPath('email_fallback.available', true);
    Auth::forgetGuards();
    $this->postJson('/api/v1/auth/logout', [], $headers)->assertOk();
    expect($pastor->tokens()->count())->toBe(0);
});

test('guards every signed-in route with second.step but me, logout, the password change and the three enrolment routes', function () {
    $open = [
        'GET api/v1/me', 'POST api/v1/auth/logout', 'POST api/v1/auth/password',
        'GET api/v1/me/second-step', 'POST api/v1/me/second-step/totp', 'POST api/v1/me/second-step/totp/confirm',
    ];
    $signedIn = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && in_array('auth:sanctum', $route->gatherMiddleware(), true));

    $unguarded = $signedIn
        ->reject(fn ($route) => in_array('second.step', $route->gatherMiddleware(), true))
        ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => "{$m} {$route->uri()}"))
        ->values()->all();

    expect($signedIn->count())->toBeGreaterThan(50)
        ->and($unguarded)->toEqualCanonicalizing($open);
    // The second step comes after the password: the enrolment routes still need a changed password.
    foreach (array_slice($open, 3) as $route) {
        [$method, $uri] = explode(' ', $route);
        $found = $signedIn->first(fn ($r) => $r->uri() === $uri && in_array($method, $r->methods(), true));
        expect($found->gatherMiddleware())->toContain('password.changed');
    }
});

test('enrolment: a pending secret with its QR, confirmed by a code, gives ten recovery codes and revokes every other session', function () {
    Notification::fake();
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $other = $this->tokenHeaders($pastor, enrol: false);
    $headers = $this->tokenHeaders($pastor, enrol: false);

    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/totp', ['current_password' => 'Wrong-pass-1'], $headers)
        ->assertUnprocessable()->assertJsonPath('error.code', 'current_password_wrong')->assertJsonPath('error.details.field', 'current_password');
    Auth::forgetGuards();
    $start = $this->postJson('/api/v1/me/second-step/totp', ['current_password' => P9S_PASSWORD], $headers)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('ETag');
    $secret = $start->json('secret');
    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and(strlen(Base32::decode($secret)))->toBe(20)
        ->and($start->json('otpauth_uri'))->toStartWith('otpauth://totp/')
        ->toContain('secret='.$secret)->toContain('algorithm=SHA1&digits=6&period=30')
        ->toContain('issuer='.rawurlencode((string) Settings::instance()->get('org.app_name', $pastor->conference_id)))
        ->toContain(rawurlencode($pastor->email))
        ->and($start->json('qr_svg'))->toContain('<svg')
        ->and($start->json('expires_at'))->toBe(now()->addMinutes(15)->toIso8601String());
    Auth::forgetGuards();
    $this->getJson('/api/v1/me/second-step', $headers)->assertOk()->assertJsonPath('pending.expires_at', now()->addMinutes(15)->toIso8601String())
        ->assertJsonPath('enabled', false);
    // The pending secret is stored encrypted, never as typed.
    expect(DB::table('users')->where('id', $pastor->id)->value('totp_pending_secret'))->not->toContain($secret);

    $key = Base32::decode($secret);
    $wrong = Totp::at($key, now()->getTimestamp()) === '000000' ? '111111' : '000000';
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/totp/confirm', ['code' => $wrong], $headers)
        ->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid')->assertJsonPath('error.details.attempts_left', 4);
    Auth::forgetGuards();
    $confirm = $this->postJson('/api/v1/me/second-step/totp/confirm', ['code' => Totp::at($key, now()->getTimestamp())], $headers)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    $codes = $confirm->json('recovery_codes');
    expect($codes)->toHaveCount(10)
        ->and(collect($codes)->every(fn ($c) => preg_match('/^[ABCDEFGHJKLMNPQRSTUVWXYZ2-9]{5}-[ABCDEFGHJKLMNPQRSTUVWXYZ2-9]{5}$/', $c) === 1))->toBeTrue()
        ->and(collect($codes)->unique())->toHaveCount(10)
        ->and($confirm->json('confirmed_at'))->toBe(now()->toIso8601String());

    // Stored hashed and encrypted; the other session is gone, this one is now a full one.
    $row = DB::table('users')->where('id', $pastor->id)->first();
    expect($row->recovery_codes)->not->toContain(str_replace('-', '', $codes[0]))->not->toContain($codes[0])
        ->and($row->totp_secret)->not->toContain($secret)
        ->and($row->totp_pending_secret)->toBeNull()
        ->and($pastor->tokens()->count())->toBe(1);
    Auth::forgetGuards();
    $this->getJson('/api/v1/me', $other)->assertUnauthorized();
    Auth::forgetGuards();
    $this->getJson('/api/v1/my/forms', $headers)->assertOk();
    Auth::forgetGuards();
    $this->getJson('/api/v1/me/second-step', $headers)->assertOk()
        ->assertJson(['required' => true, 'enabled' => true, 'method' => 'totp', 'recovery_codes_left' => 10, 'pending' => null]);

    expect(AuditLog::query()->where('action', 'auth.second_step.enrolled')->where('user_id', $pastor->id)->sole()->meta)
        ->toBe(['method' => 'totp', 'replaced' => false, 'tokens_revoked' => 1])
        ->and(p9sAuditText($pastor))->not->toContain($secret)->not->toContain($codes[0])->not->toContain(str_replace('-', '', $codes[0]));
    expect(AppNotification::withoutGlobalScope('conference')->where('user_id', $pastor->id)->where('type', 'security_second_step_changed')->sole()->data)
        ->toBe(['change' => 'enrolled']);
    Notification::assertSentTo($pastor, SecurityNotification::class, fn (SecurityNotification $n) => $n->type === 'security_second_step_changed'
        && ! str_contains(json_encode($n->replace), $secret));

    // The recovery code is then accepted at sign-in once, written in any case and spacing.
    $challenge = ($this->login)($pastor)->assertOk()->json('second_step.challenge');
    ($this->step)($challenge, 'recovery', strtolower(str_replace('-', ' ', $codes[3])))->assertOk();
    $challenge = ($this->login)($pastor)->assertOk()->json('second_step.challenge');
    ($this->step)($challenge, 'recovery', $codes[3])->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
});

test('a pending secret takes five wrong codes, then has to be started again; it lasts 15 minutes', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $headers = $this->tokenHeaders($pastor, enrol: false);
    $start = fn () => $this->postJson('/api/v1/me/second-step/totp', ['current_password' => P9S_PASSWORD], $headers)->assertOk()->json('secret');
    $confirm = function (string $code) use ($headers) {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/me/second-step/totp/confirm', ['code' => $code], $headers);
    };

    Auth::forgetGuards();
    $confirm('123456')->assertStatus(409)->assertJsonPath('error.code', 'second_step_no_pending');
    Auth::forgetGuards();
    $secret = $start();
    $wrong = Totp::at(Base32::decode($secret), now()->getTimestamp()) === '000000' ? '111111' : '000000';
    foreach ([4, 3, 2, 1, 0] as $left) {
        $confirm($wrong)->assertUnprocessable()->assertJsonPath('error.details.attempts_left', $left);
    }
    $confirm(Totp::at(Base32::decode($secret), now()->getTimestamp()))->assertStatus(409)->assertJsonPath('error.code', 'second_step_no_pending');

    Auth::forgetGuards();
    $secret = $start();
    $this->travel(16)->minutes();
    $confirm(Totp::at(Base32::decode($secret), now()->getTimestamp()))->assertStatus(409)->assertJsonPath('error.code', 'second_step_no_pending');
});

test('replacing the authenticator needs a current code, and is audited as a replacement', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $headers = $this->tokenHeaders($pastor);

    $this->postJson('/api/v1/me/second-step/totp', ['current_password' => P9S_PASSWORD], $headers)
        ->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
    Auth::forgetGuards();
    $secret = $this->postJson('/api/v1/me/second-step/totp', ['current_password' => P9S_PASSWORD, 'code' => $this->totpCode($pastor)], $headers)
        ->assertOk()->json('secret');
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/totp/confirm', ['code' => Totp::at(Base32::decode($secret), now()->getTimestamp())], $headers)->assertOk();

    expect(AuditLog::query()->where('action', 'auth.second_step.enrolled')->where('user_id', $pastor->id)->sole()->meta['replaced'])->toBeTrue();
    // The old authenticator no longer signs in; the new one does.
    $this->travel(30)->seconds();
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'totp', $this->totpCode())->assertUnprocessable();
    ($this->step)($challenge, 'totp', Totp::at(Base32::decode($secret), now()->getTimestamp()))->assertOk();
});

// ---------------------------------------------------------------- codes at sign-in (L238.1, L238.3, L238.8)

test('a wrong code costs one of five tries; a used code, a used challenge and an expired one are refused', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    $right = $this->totpCode($pastor);
    $wrong = $right === '000000' ? '111111' : '000000';

    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'totp', $wrong)->assertUnprocessable()
        ->assertJsonPath('error.code', 'second_step_code_invalid')->assertJsonPath('error.details.field', 'code')
        ->assertJsonPath('error.details.attempts_left', 4);
    expect(AuditLog::query()->where('action', 'auth.second_step.failed')->where('user_id', $pastor->id)->sole()->meta)
        ->toBe(['method' => 'totp', 'attempts_left' => 4]);
    // Spaces are ignored.
    $done = ($this->step)($challenge, 'totp', substr($right, 0, 3).' '.substr($right, 3))->assertOk();
    expect($done->json('token'))->toBeString();

    // The challenge works once; the code's step is used up (no replay), even on a new challenge.
    ($this->step)($challenge, 'totp', $right)->assertUnauthorized()->assertJsonPath('error.code', 'second_step_challenge_expired');
    $again = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($again, 'totp', $right)->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');

    // Unknown or expired challenges go back to the password step.
    ($this->step)(str_repeat('x', 64), 'totp', $right)->assertUnauthorized()->assertJsonPath('error.code', 'second_step_challenge_expired');
    $this->travel(11)->minutes();
    ($this->step)($again, 'totp', $this->totpCode($pastor))->assertUnauthorized()->assertJsonPath('error.code', 'second_step_challenge_expired');

    // Five wrong codes end a challenge.
    $last = ($this->login)($pastor)->json('second_step.challenge');
    foreach ([4, 3, 2, 1, 0] as $left) {
        ($this->step)($last, 'totp', $wrong)->assertUnprocessable()->assertJsonPath('error.details.attempts_left', $left);
    }
    ($this->step)($last, 'totp', $this->totpCode($pastor))->assertUnauthorized()->assertJsonPath('error.code', 'second_step_challenge_expired');
    ($this->step)($last, 'sms', '123456')->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
});

test('ten wrong codes in 15 minutes lock the second step, and the lock grows like a sign-in lock', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    $wrong = fn () => $this->totpCode() === '000000' ? '111111' : '000000';

    $fail = function (int $times) use ($pastor, $wrong) {
        $challenge = null;
        for ($i = 0; $i < $times; $i++) {
            if ($i % 5 === 0) {
                $challenge = ($this->login)($pastor)->assertOk()->json('second_step.challenge');
            }
            $res = ($this->step)($challenge, 'totp', $wrong());
        }

        return $res;
    };
    // The failure that locks says until when, in the usual envelope's details.
    $fail(10)->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid')
        ->assertJsonPath('error.details', ['field' => 'code', 'attempts_left' => 0, 'locked_until' => now()->addMinutes(15)->toIso8601String()]);
    $locked = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($locked, 'totp', $this->totpCode($pastor))->assertStatus(429)
        ->assertJsonPath('error.code', 'second_step_locked')->assertHeader('Retry-After', '900')
        ->assertJsonPath('error.details', ['minutes' => 15, 'locked_until' => now()->addMinutes(15)->toIso8601String()]);
    expect(AuditLog::query()->where('action', 'auth.second_step.locked')->where('user_id', $pastor->id)->sole()->meta)
        ->toBe(['level' => 1, 'minutes' => 15]);

    $this->travel(15)->minutes();
    $this->travel(1)->seconds();
    $fail(10);
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'totp', $this->totpCode($pastor))->assertStatus(429)->assertJsonPath('error.details.minutes', 30);

    // The IT admin's password reset clears it.
    $this->postJson("/api/v1/admin/users/{$pastor->id}/reset-password", ['password' => 'Fresh-temp-4'], $this->tokenHeaders($this->admin))->assertOk();
    Auth::forgetGuards();
    $challenge = $this->postJson('/api/v1/auth/login', ['identifier' => $pastor->email, 'password' => 'Fresh-temp-4'])->assertOk()->json('second_step.challenge');
    ($this->step)($challenge, 'totp', $this->totpCode($pastor))->assertOk()->assertJsonPath('user.must_change_password', true);
});

test('recovery codes: each works once, and an account without any is told so', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor, P9S_CODES);

    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'recovery', 'abcde fghjk')->assertOk();
    expect(AuditLog::query()->where('action', 'auth.recovery_code.used')->where('user_id', $pastor->id)->sole()->meta)->toBe(['remaining' => 1])
        ->and(AuditLog::query()->where('action', 'auth.login')->where('user_id', $pastor->id)->sole()->meta['method'])->toBe('recovery');
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'recovery', P9S_CODES[0])->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
    ($this->step)($challenge, 'recovery', P9S_CODES[1])->assertOk();

    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    ($this->step)($challenge, 'recovery', P9S_CODES[1])->assertUnprocessable()
        ->assertJsonPath('error.code', 'second_step_method_unavailable')->assertJsonPath('error.details.reason', 'no_recovery_codes')
        ->assertJsonPath('error.details.field', 'method');
    expect(p9sAuditText($pastor))->not->toContain('ABCDE')->not->toContain('abcde')->not->toContain($challenge);
});

test('new recovery codes need the password and a current authenticator code; the old ones stop working', function () {
    Notification::fake();
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor, P9S_CODES);
    $headers = $this->tokenHeaders($pastor);
    $regenerate = function (array $body) use ($headers) {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/me/second-step/recovery-codes', $body, $headers);
    };

    $regenerate(['current_password' => 'Wrong-pass-1', 'code' => $this->totpCode($pastor)])->assertUnprocessable()->assertJsonPath('error.code', 'current_password_wrong');
    $regenerate(['current_password' => P9S_PASSWORD, 'code' => P9S_CODES[0]])->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
    $codes = $regenerate(['current_password' => P9S_PASSWORD, 'code' => $this->totpCode($pastor)])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->json('recovery_codes');
    expect($codes)->toHaveCount(10)->not->toContain(P9S_CODES[0])
        ->and(SecondStep::useRecoveryCode($pastor->fresh(), P9S_CODES[0]))->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.recovery_codes.regenerated')->where('user_id', $pastor->id)->exists())->toBeTrue()
        ->and(p9sAuditText($pastor))->not->toContain($codes[0]);
    Notification::assertSentTo($pastor, SecurityNotification::class, fn ($n) => $n->replace['change'] === 'recovery_codes_regenerated');

    // Not enabled: nothing to regenerate.
    $leader = ($this->account)(Access::ZONE_LEADER);
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/recovery-codes', ['current_password' => P9S_PASSWORD, 'code' => '123456'], $this->tokenHeaders($leader))
        ->assertStatus(409)->assertJsonPath('error.code', 'second_step_not_enabled');
});

test('the second step can be turned off only where it is not required', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->deleteJson('/api/v1/me/second-step', ['current_password' => P9S_PASSWORD, 'code' => $this->totpCode()], $this->tokenHeaders($pastor))
        ->assertForbidden()->assertJsonPath('error.code', 'second_step_required');

    $leader = ($this->account)(Access::ZONE_LEADER);
    $this->enrolSecondStep($leader, P9S_CODES);
    $headers = $this->tokenHeaders($leader);
    Auth::forgetGuards();
    $this->deleteJson('/api/v1/me/second-step', ['current_password' => P9S_PASSWORD, 'code' => '000000'], $headers)
        ->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
    Auth::forgetGuards();
    $this->deleteJson('/api/v1/me/second-step', ['current_password' => P9S_PASSWORD, 'code' => P9S_CODES[0]], $headers)->assertOk()->assertJson(['ok' => true]);
    $leader->refresh();
    expect($leader->totp_confirmed_at)->toBeNull()->and($leader->totp_secret)->toBeNull()->and($leader->recovery_codes)->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.second_step.disabled')->where('user_id', $leader->id)->exists())->toBeTrue();
    ($this->login)($leader)->assertOk()->assertJsonStructure(['token']);
});

// ---------------------------------------------------------------- the email fallback (L238.7)

test('the email code is sent at once, replaces the last one, is rate limited and signs in once', function () {
    Notification::fake();
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    $send = function () use ($challenge) {
        Auth::forgetGuards();

        return $this->postJson('/api/v1/auth/second-step/email', ['challenge' => $challenge]);
    };

    ($this->step)($challenge, 'email', '123456')->assertUnprocessable()->assertJsonPath('error.details.reason', 'no_email_code');
    $send()->assertStatus(202)->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson(['sent' => true, 'expires_at' => now()->addMinutes(10)->toIso8601String(), 'resend_after' => 60]);
    $first = null;
    Notification::assertSentTo($pastor, SignInCodeNotification::class, function (SignInCodeNotification $n, array $channels) use (&$first) {
        $first = $n->code;

        return $channels === ['mail'] && ! $n instanceof ShouldQueue;
    });
    expect($first)->toMatch('/^\d{6}$/')
        ->and(LoginChallenge::query()->where('user_id', $pastor->id)->sole()->email_code_hash)->not->toContain($first);

    $send()->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
    $this->travel(61)->seconds();
    $send()->assertStatus(202);
    $codes = [];
    Notification::assertSentTo($pastor, SignInCodeNotification::class, function (SignInCodeNotification $n) use (&$codes) {
        $codes[] = $n->code;

        return true;
    });
    $second = end($codes);
    if ($second !== $first) {
        ($this->step)($challenge, 'email', $first)->assertUnprocessable()->assertJsonPath('error.code', 'second_step_code_invalid');
    }
    ($this->step)($challenge, 'email', $second)->assertOk();
    expect(AuditLog::query()->where('action', 'auth.login')->where('user_id', $pastor->id)->sole()->meta['method'])->toBe('email')
        ->and(AuditLog::query()->where('action', 'auth.email_code.sent')->where('user_id', $pastor->id)->count())->toBe(2)
        ->and(p9sAuditText($pastor))->not->toContain($second);

    // Five an hour per account.
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    $send = fn () => $this->postJson('/api/v1/auth/second-step/email', ['challenge' => $challenge]);
    foreach (range(3, 5) as $_) {
        $this->travel(61)->seconds();
        $send()->assertStatus(202);
    }
    $this->travel(61)->seconds();
    $send()->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});

test('an account without an email has no email fallback', function () {
    // users.email is required; an account whose address was blanked has none to send to.
    $pastor = ($this->account)(Access::DISTRICT_PASTOR, ['email' => '']);
    $this->enrolSecondStep($pastor);

    $login = ($this->login)($pastor)->assertOk()->assertJsonPath('second_step.methods', ['totp', 'recovery'])->assertJsonPath('second_step.email_hint', null);
    $this->postJson('/api/v1/auth/second-step/email', ['challenge' => $login->json('second_step.challenge')])
        ->assertUnprocessable()->assertJsonPath('error.code', 'second_step_method_unavailable')->assertJsonPath('error.details.reason', 'no_email');
});

test('after someone else changes the email the fallback is off for 72 hours and the old address is told', function () {
    Notification::fake();
    $pastor = ($this->account)(Access::DISTRICT_PASTOR, ['email' => 'old.address@example.test']);
    $this->enrolSecondStep($pastor);

    // A name change alone blocks nothing.
    $this->putJson("/api/v1/admin/users/{$pastor->id}", ['name' => 'Renamed Pastor'], $this->tokenHeaders($this->admin))->assertOk();
    expect($pastor->fresh()->email_fallback_blocked_until)->toBeNull();
    Auth::forgetGuards();
    $this->putJson("/api/v1/admin/users/{$pastor->id}", ['email' => 'new.address@example.test'], $this->tokenHeaders($this->admin))->assertOk();
    $pastor->refresh();
    expect($pastor->email_fallback_blocked_until->equalTo(now()->addHours(72)))->toBeTrue();
    Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'old.address@example.test');
    expect(AuditLog::query()->where('action', 'auth.email_fallback_blocked')->where('subject_id', (string) $pastor->id)->sole()->user_id)->toBe($this->admin->id);

    $login = ($this->login)($pastor)->assertOk()->assertJsonPath('second_step.methods', ['totp', 'recovery'])->assertJsonPath('second_step.email_hint', null);
    $this->postJson('/api/v1/auth/second-step/email', ['challenge' => $login->json('second_step.challenge')])
        ->assertUnprocessable()->assertJsonPath('error.details.reason', 'email_recently_changed')
        ->assertJsonPath('error.details.until', now()->addHours(72)->toIso8601String());
    ($this->step)($login->json('second_step.challenge'), 'email', '123456')->assertUnprocessable()->assertJsonPath('error.details.reason', 'email_recently_changed');
    $headers = $this->tokenHeaders($pastor);
    $this->getJson('/api/v1/me/second-step', $headers)->assertOk()
        ->assertJsonPath('email_fallback', ['available' => false, 'blocked_until' => now()->addHours(72)->toIso8601String()]);

    $this->travel(72)->hours();
    $this->travel(1)->seconds();
    ($this->login)($pastor)->assertOk()->assertJsonPath('second_step.methods', ['totp', 'recovery', 'email']);
});

test('when the mail transport fails the email code answers 503 and nothing about the code is logged', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    Mail::extend('p9s-broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('The mail server is down.');
        }

        public function __toString(): string
        {
            return 'p9s-broken://';
        }
    });
    config(['mail.mailers.p9s-broken' => ['transport' => 'p9s-broken'], 'mail.default' => 'p9s-broken']);
    Log::spy();

    $challenge = ($this->login)($pastor)->assertOk()->json('second_step.challenge');
    $this->postJson('/api/v1/auth/second-step/email', ['challenge' => $challenge])
        ->assertStatus(503)->assertJsonPath('error.code', 'mail_unavailable');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => array_keys($context) === ['user_id', 'error']
        && $context['error'] === 'TransportException')->once();
    expect(LoginChallenge::query()->where('user_id', $pastor->id)->sole()->email_code_hash)->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.email_code.sent')->exists())->toBeFalse();
});

// ---------------------------------------------------------------- the order with D76 (L238.5)

test('a new account changes its temporary password first, then enrols, then uses the app', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR, ['must_change_password' => true, 'password_temporary_until' => now()->addHours(72)]);
    $login = ($this->login)($pastor)->assertOk()
        ->assertJsonPath('user.must_change_password', true)->assertJsonPath('user.second_step.enrolment_required', true);
    $headers = ($this->bearer)($login->json('token'));

    // The password comes first, also on the enrolment routes.
    $this->getJson('/api/v1/me/second-step', $headers)->assertForbidden()->assertJsonPath('error.code', 'password_change_required');
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/totp', ['current_password' => P9S_PASSWORD], $headers)
        ->assertForbidden()->assertJsonPath('error.code', 'password_change_required');
    Auth::forgetGuards();
    $this->postJson('/api/v1/auth/password', ['current_password' => P9S_PASSWORD, 'password' => 'Own-choice-7', 'password_confirmation' => 'Own-choice-7'], $headers)->assertOk();

    Auth::forgetGuards();
    $this->getJson('/api/v1/my/forms', $headers)->assertForbidden()->assertJsonPath('error.code', 'second_step_enrolment_required');
    Auth::forgetGuards();
    $secret = $this->postJson('/api/v1/me/second-step/totp', ['current_password' => 'Own-choice-7'], $headers)->assertOk()->json('secret');
    Auth::forgetGuards();
    $this->postJson('/api/v1/me/second-step/totp/confirm', ['code' => Totp::at(Base32::decode($secret), now()->getTimestamp())], $headers)->assertOk();
    Auth::forgetGuards();
    $this->getJson('/api/v1/my/forms', $headers)->assertOk();
});

test('an enrolled account given a temporary password still passes its own second step, then must change the password', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    $temporary = $this->postJson("/api/v1/admin/users/{$pastor->id}/reset-password", [], $this->tokenHeaders($this->admin))->assertOk()->json('temporary_password');

    Auth::forgetGuards();
    $login = $this->postJson('/api/v1/auth/login', ['identifier' => $pastor->email, 'password' => $temporary])->assertOk()->assertJsonMissingPath('token');
    $done = ($this->step)($login->json('second_step.challenge'), 'totp', $this->totpCode($pastor))->assertOk()
        ->assertJsonPath('user.must_change_password', true)->assertJsonPath('user.permissions', []);
    expect(AuditLog::query()->where('action', 'auth.login')->where('user_id', $pastor->id)->sole()->meta)
        ->toMatchArray(['method' => 'totp', 'temporary_password' => true]);
    $this->getJson('/api/v1/my/forms', ($this->bearer)($done->json('token')))->assertForbidden()->assertJsonPath('error.code', 'password_change_required');

    // An expired temporary password is refused before any challenge.
    $this->travel(73)->hours();
    Auth::forgetGuards();
    $this->postJson('/api/v1/auth/login', ['identifier' => $pastor->email, 'password' => $temporary])
        ->assertUnauthorized()->assertJsonPath('error.code', 'temporary_password_expired');
});

test('a status changed while the challenge waits ends it', function () {
    $pastor = ($this->account)(Access::DISTRICT_PASTOR);
    $this->enrolSecondStep($pastor);
    $challenge = ($this->login)($pastor)->json('second_step.challenge');
    $pastor->forceFill(['status' => 'deactivated'])->save();

    ($this->step)($challenge, 'totp', $this->totpCode($pastor))->assertForbidden()->assertJsonPath('error.code', 'account_deactivated');
    $pastor->forceFill(['status' => 'approved'])->save();
    ($this->step)($challenge, 'totp', $this->totpCode($pastor))->assertUnauthorized()->assertJsonPath('error.code', 'second_step_challenge_expired');
});

test('the profile reports the second step and the current session', function () {
    $president = ($this->account)(Access::PRESIDENT);
    $headers = $this->tokenHeaders($president);

    $this->getJson('/api/v1/me', $headers)->assertOk()
        ->assertJsonPath('user.second_step', ['required' => true, 'enabled' => true, 'enrolment_required' => false])
        ->assertJsonPath('user.session.client', 'web')
        ->assertJsonPath('user.session.class', 'privileged')
        ->assertJsonPath('user.session.idle_minutes', 15)
        ->assertJsonPath('user.session.expires_at', now()->addHours(12)->toIso8601String());
});
