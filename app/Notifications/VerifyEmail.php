<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/** Branded verification email (resources/views/mail/verify-email.blade.php). */
class VerifyEmail extends BaseVerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your email for :app', ['app' => config('app.name')]))
            ->markdown('mail.verify-email', [
                'name' => $notifiable->name,
                'url' => $this->verificationUrl($notifiable),
                'minutes' => config('auth.verification.expire', 60),
            ]);
    }
}
