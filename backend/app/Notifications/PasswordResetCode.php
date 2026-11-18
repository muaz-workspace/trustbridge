<?php

namespace App\Notifications;

use App\Services\PasswordResetService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The email with the 6-digit code. Locally (MAIL_MAILER=log) it is written to storage/logs/laravel.log. */
class PasswordResetCode extends Notification
{
    public function __construct(public string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your TrustBridge password reset code: '.$this->code)
            ->greeting('Hi '.$notifiable->name.',')
            ->line('Use this code in the TrustBridge app to set a new password:')
            ->line('**'.$this->code.'**')
            ->line('The code works for '.PasswordResetService::EXPIRES_MINUTES.' minutes.')
            ->line('If you did not ask for this, ignore this email. Your password stays the same. Never share this code with anyone, including a buyer or seller.');
    }
}
