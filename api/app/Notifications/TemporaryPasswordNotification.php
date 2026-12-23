<?php

namespace App\Notifications;

use App\Support\ConferenceClock;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a user that the IT admin set a temporary password on their account (D76): they must choose
 * their own at the first sign-in, and it expires if unused. Never carries the password itself (the
 * IT admin tells the user). Queued like the reset email, and sent only once the account is saved.
 */
final class TemporaryPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CarbonInterface $expiresAt)
    {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expires = $this->expiresAt->copy()->setTimezone(ConferenceClock::timezone($notifiable->conference_id ?? null))->format('j M Y, H:i');

        return (new MailMessage)
            ->subject(__('cuc.mail.temporary_password.subject'))
            ->greeting(__('cuc.mail.temporary_password.greeting', ['name' => $notifiable->name]))
            ->line(__('cuc.mail.temporary_password.set'))
            ->line(__('cuc.mail.temporary_password.first_sign_in'))
            ->line(__('cuc.mail.temporary_password.expires', ['expires' => $expires]))
            ->action(__('cuc.mail.temporary_password.action'), config('app.frontend_url').'/login')
            ->line(__('cuc.mail.temporary_password.not_expected'));
    }
}
