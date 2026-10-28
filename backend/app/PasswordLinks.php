<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordLinks
{
    public function ensureReady(): void
    {
        $url = parse_url((string) config('app.url'));
        if (config('mail.default') !== 'smtp' || ! config('mail.mailers.smtp.host')
            || ! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
            || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
            throw ValidationException::withMessages(['mail' => 'mail_unavailable']);
        }
    }

    public function send(User $user): string
    {
        $this->ensureReady();
        if (! $user->canSetPasswordByEmail()) {
            return 'account_unavailable';
        }
        try {
            $status = Password::broker('users')->sendResetLink(['email' => $user->email]);

            return match ($status) {
                Password::RESET_LINK_SENT => 'sent', Password::RESET_THROTTLED => 'throttled', default => 'failed',
            };
        } catch (\Throwable) {
            // Never log the exception, message, notification object or raw bearer link.
            Password::broker('users')->deleteToken($user);

            return 'failed';
        }
    }
}
