<?php

namespace App\Http\Controllers;

use App\ManageStaffUsers;
use App\Models\User;
use App\PasswordLinks;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordLinkController extends Controller
{
    public function send(Request $request, User $user, PasswordLinks $links, ManageStaffUsers $manager): JsonResponse
    {
        if ($user->isRootAccount() || $request->user()->id === $user->id) {
            throw ValidationException::withMessages(['account' => 'root_protected']);
        }
        $status = $links->send($user->fresh());
        if ($status !== 'sent') {
            throw ValidationException::withMessages(['mail' => match ($status) {
                'throttled' => 'password_link_throttled', 'account_unavailable' => 'account_unavailable', default => 'mail_delivery_failed',
            }]);
        }
        $manager->event($request->user(), $user, 'password_link_sent', ['expires_hours' => 24]);

        return response()->json(['code' => 'sent']);
    }

    public function forgot(Request $request, PasswordLinks $links): JsonResponse
    {
        $data = $request->validate(['identity' => ['required', 'string', 'max:255']]);
        $links->ensureReady(); // Same configuration outcome before looking up any account.
        $identity = strtolower(trim($data['identity']));
        $user = User::where(str_contains($identity, '@') ? 'email' : 'username', $identity)->first();
        if ($user && $user->canSetPasswordByEmail()) {
            $links->send($user);
        }

        return response()->json(['code' => 'accepted']);
    }

    public function reset(Request $request, ManageStaffUsers $manager): JsonResponse
    {
        $data = $request->validate([
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'password' => ['bail', 'required', 'string', 'max:128', function (string $attribute, mixed $value, \Closure $fail): void {
                if (config('hashing.driver') === 'bcrypt' && is_string($value) && strlen($value) > 72) {
                    $fail('password_too_long');
                }
            }, PasswordRule::defaults(), 'confirmed'],
        ]);
        $data['email'] = strtolower(trim($data['email']));
        $status = DB::transaction(function () use ($data, $manager): string {
            $record = DB::table(config('auth.passwords.users.table'))->where('email', $data['email'])->lockForUpdate()->first();
            if (! $record || ! Carbon::parse($record->created_at)->addHours(24)->isFuture()) {
                return Password::INVALID_TOKEN;
            }

            return Password::broker('users')->reset($data, function (User $candidate, string $password) use ($manager): void {
                $user = User::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                if (! $user->canSetPasswordByEmail()) {
                    throw ValidationException::withMessages(['token' => 'password_link_invalid']);
                }
                // This boundary accepts plaintext, including strings resembling password hashes.
                $user->password = Hash::make($password);
                if ($user->status === 'invited') {
                    $user->status = 'active';
                }
                $user->password_setup_required = false;
                $user->email_verified_at = now();
                $user->auth_version++;
                $user->remember_token = Str::random(60);
                $user->save();
                $manager->event($user, $user, 'password_set_by_email');
                event(new PasswordReset($user));
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'password_link_invalid']);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['code' => 'password_set']);
    }
}
