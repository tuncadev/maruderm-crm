<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;

class PasswordSetupNotification extends Notification
{
    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function resetUrl(object $notifiable): string
    {
        // Fragments keep bearer tokens out of HTTP access logs and referrer headers.
        return rtrim(config('app.url'), '/').'/password/set#'.http_build_query([
            'token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = in_array($notifiable->locale, config('crm.locales'), true) ? $notifiable->locale : 'uk';
        $copy = Lang::get('password_setup', [], $locale);

        return (new MailMessage)->subject($copy['subject'])->view([
            'html' => 'mail.password-setup-tailwind', 'text' => 'mail.password-setup-text',
        ], ['copy' => $copy, 'locale' => $locale, 'name' => $notifiable->name,
            'site' => config('app.name'), 'url' => $this->resetUrl($notifiable)]);
    }
}
