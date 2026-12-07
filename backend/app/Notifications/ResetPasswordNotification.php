<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The "forgot your password" email (ATB-1.4). Laravel's own notification, but its link points
 * at the Angular screen and the text comes from lang/{locale}/mail.php, so it is sent in the
 * language the person asked in. The link lives as long as `auth.passwords.users.expire`
 * minutes (60) and works once.
 */
class ResetPasswordNotification extends ResetPassword
{
    /**
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        return rtrim((string) config('app.url'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('mail.reset.subject'))
            ->greeting(__('mail.reset.greeting'))
            ->line(__('mail.reset.intro'))
            ->action(__('mail.reset.action'), $url)
            ->line(__('mail.reset.expires', ['count' => $minutes]))
            ->line(__('mail.reset.ignore'))
            ->salutation(__('mail.reset.salutation', ['app' => config('app.name')]));
    }
}
