<?php

use App\Models\AuditLog;
use App\Models\Conference;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\PasswordResetService;
use App\Support\Access;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;

const RESET_NEW_PASSWORD = 'Fresh-pass42';

/** Records every outer-timebox call (budget, early return, the sleep it would take) without sleeping. */
final class RecordingTimebox extends Timebox
{
    /** @var list<array{budget: int, early: bool, slept: int}> */
    public array $calls = [];

    private int $slept = 0;

    public function call(callable $callback, int $microseconds)
    {
        $this->slept = 0;
        try {
            return parent::call($callback, $microseconds);
        } finally {
            $this->calls[] = ['budget' => $microseconds, 'early' => $this->earlyReturn, 'slept' => $this->slept];
        }
    }

    protected function usleep(int $microseconds)
    {
        $this->slept = $microseconds;
    }
}

function resetUser(array $attributes = []): User
{
    return test()->makeUser(Access::DISTRICT_PASTOR, attributes: ['email' => 'pastor@example.test', ...$attributes]);
}

/** Requests a link for the user and returns the token the email carries. */
function resetTokenFor(User $user): string
{
    test()->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use (&$token) {
        $token = $n->token;

        return true;
    });

    return $token;
}

beforeEach(function () {
    Notification::fake();
    // The 1 s outer timebox is asserted below; elsewhere it must not slow the suite down.
    $this->timebox = new RecordingTimebox;
    $this->app->instance(Timebox::class, $this->timebox);
});

it('runs every forgot and reset answer in the outer timebox, returning early only after a completed reset', function () {
    $user = resetUser();
    $reset = fn (string $email, string $token) => $this->postJson('/api/v1/auth/reset-password', [
        'email' => $email, 'token' => $token, 'password' => RESET_NEW_PASSWORD, 'password_confirmation' => RESET_NEW_PASSWORD,
    ]);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertOk();
    $token = resetTokenFor($user);
    $reset('nobody@example.test', 'not-the-token')->assertStatus(422);
    $reset($user->email, 'not-the-token')->assertStatus(422);
    $reset($user->email, $token)->assertOk();

    $calls = collect($this->timebox->calls);
    expect($calls)->toHaveCount(5)
        ->and($calls->pluck('budget')->unique()->all())->toBe([PasswordResetService::TIMEBOX_MICROSECONDS])
        ->and(PasswordResetService::TIMEBOX_MICROSECONDS)->toBeGreaterThanOrEqual(1_000_000)
        ->and($calls->pluck('early')->all())->toBe([false, false, false, false, true]);
    // The four answers that could leak waited out the rest of the budget.
    $calls->take(4)->each(fn (array $call) => expect($call['slept'])->toBeGreaterThan(0));
});

it('answers 200 for an unknown email and sends nothing', function () {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])
        ->assertOk()->assertJsonPath('message', __('cuc.password_reset.link_sent'));

    Notification::assertNothingSent();
});

it('gives an unknown, a pending and a deactivated account the same answer, and emails only the approved one', function () {
    $approved = resetUser();
    $pending = User::factory()->pending()->create(['conference_id' => $this->cuc()->id, 'email' => 'pending@example.test']);
    $off = User::factory()->create(['conference_id' => $this->cuc()->id, 'email' => 'off@example.test', 'status' => 'deactivated']);

    $answers = collect(['Pastor@Example.TEST', 'pending@example.test', 'off@example.test', 'nobody@example.test'])
        ->map(fn ($email) => $this->postJson('/api/v1/auth/forgot-password', ['email' => $email])->assertOk()->json());
    expect($answers->unique()->count())->toBe(1);

    Notification::assertSentTo($approved, ResetPasswordNotification::class);
    Notification::assertNotSentTo([$pending, $off], ResetPasswordNotification::class);
    Notification::assertCount(1);
});

it('emails a link to the web app reset screen and audits the request without the token', function () {
    config(['app.frontend_url' => 'https://reports.example.test']);
    $user = resetUser();
    $token = resetTokenFor($user);

    $url = (new ResetPasswordNotification($token))->toMail($user)->actionUrl;
    expect($url)->toBe('https://reports.example.test/reset-password?token='.$token.'&email=pastor%40example.test');

    $log = AuditLog::query()->where('action', 'auth.password_reset_requested')->where('user_id', $user->id)->firstOrFail();
    expect(json_encode($log->meta))->not->toContain($token);
});

it('resets the password with a valid token, revokes every token and audits it', function () {
    $user = resetUser(['must_change_password' => true]);
    $session = $this->tokenHeaders($user);
    $user->createToken('phone');
    $token = resetTokenFor($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'pastor@example.test', 'token' => $token,
        'password' => RESET_NEW_PASSWORD, 'password_confirmation' => RESET_NEW_PASSWORD,
    ])->assertOk()->assertJsonPath('message', __('cuc.password_reset.done'));

    $user->refresh();
    expect(Hash::check(RESET_NEW_PASSWORD, $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->tokens()->count())->toBe(0);

    $log = AuditLog::query()->where('action', 'auth.password_reset')->where('user_id', $user->id)->firstOrFail();
    expect(json_encode($log->meta))->not->toContain($token)->not->toContain(RESET_NEW_PASSWORD);

    // The old session is gone, the new password signs in, and the token cannot be used twice.
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me', $session)->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', ['identifier' => 'pastor@example.test', 'password' => RESET_NEW_PASSWORD])->assertOk();
    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'pastor@example.test', 'token' => $token,
        'password' => 'Another-pw7', 'password_confirmation' => 'Another-pw7',
    ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_token');
});

it('refuses a bad token in the standard error envelope and keeps the password', function () {
    $user = resetUser(['password' => 'Old-passphrase-1']);
    resetTokenFor($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'pastor@example.test', 'token' => 'not-the-token',
        'password' => RESET_NEW_PASSWORD, 'password_confirmation' => RESET_NEW_PASSWORD,
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'invalid_reset_token')
        ->assertJsonStructure(['error' => ['code', 'message', 'details']]);

    expect(Hash::check('Old-passphrase-1', $user->refresh()->password))->toBeTrue();
});

it('refuses a token for an account deactivated after the link was sent', function () {
    $user = resetUser();
    $token = resetTokenFor($user);
    $user->forceFill(['status' => 'deactivated'])->save();

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'pastor@example.test', 'token' => $token,
        'password' => RESET_NEW_PASSWORD, 'password_confirmation' => RESET_NEW_PASSWORD,
    ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_token');
});

it('applies the password rule and the confirmation', function (array $input, string $field) {
    $user = resetUser();
    $token = resetTokenFor($user);

    $response = $this->postJson('/api/v1/auth/reset-password', ['email' => 'pastor@example.test', 'token' => $token, ...$input])
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    expect(collect($response->json('error.details'))->pluck('field'))->toContain($field);
})->with([
    'too short' => [['password' => 'short1', 'password_confirmation' => 'short1'], 'password'],
    'too long (D79)' => [['password' => 'Thirteen-ch13', 'password_confirmation' => 'Thirteen-ch13'], 'password'],
    'mismatch' => [['password' => RESET_NEW_PASSWORD, 'password_confirmation' => 'Other-passphrase-9'], 'password'],
]);

it('throttles forgot and reset together at 5 a minute per IP, in the standard envelope', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertOk();
    }
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('error.code', 'too_many_requests');
    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'nobody@example.test', 'token' => 'x', 'password' => RESET_NEW_PASSWORD, 'password_confirmation' => RESET_NEW_PASSWORD,
    ])->assertStatus(429);
});

it('sends at most one link a minute per account (the broker throttle)', function () {
    $user = resetUser();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    expect(Password::broker()->getRepository()->recentlyCreatedToken($user))->toBeTrue();
});

it('sends nothing when one email has approved accounts in two conferences', function () {
    resetUser();
    $other = Conference::query()->create(['name' => 'Other Conference', 'slug' => 'other']);
    User::factory()->create(['conference_id' => $other->id, 'email' => 'pastor@example.test']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'pastor@example.test'])->assertOk();
    Notification::assertNothingSent();
});
