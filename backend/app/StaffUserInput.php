<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StaffUserInput
{
    /** @return array<string, mixed> */
    public function validate(Request $request, ?User $user = null, bool $profile = false, bool $creationRequest = false): array
    {
        foreach (['username', 'email'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => strtolower(trim($request->input($field)))]);
            }
        }
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['bail', 'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9][a-z0-9._-]*$/', Rule::unique('users')->ignore($user?->id)],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['required', Rule::in(config('crm.locales'))],
            'timezone' => ['bail', 'required', 'string', 'timezone:all', 'max:64'],
            'password' => ['bail', $user || $creationRequest ? 'nullable' : 'required', 'string', 'max:128', function (string $attribute, mixed $value, \Closure $fail): void {
                if (config('hashing.driver') === 'bcrypt' && is_string($value) && strlen($value) > 72) {
                    $fail('password_too_long');
                }
            }, Password::defaults(), 'confirmed'],
            'status' => ['prohibited'], 'blocked_at' => ['prohibited'], 'deleted_at' => ['prohibited'],
            'password_setup_required' => ['prohibited'], 'auth_version' => ['prohibited'], 'avatar_path' => ['prohibited'],
        ];
        if ($profile) {
            $rules['team_ids'] = ['prohibited'];
            $changedIdentity = $user->username !== $request->input('username') || $user->email !== $request->input('email') || $request->filled('password');
            $rules['current_password'] = ['bail', $changedIdentity ? 'required' : 'nullable', 'string', 'current_password:web'];
        } else {
            $rules['team_ids'] = ['required', 'array', 'min:1', 'max:20'];
            $rules['team_ids.*'] = ['bail', 'required', 'integer', 'distinct', 'exists:teams,id'];
        }
        if (! $profile) {
            $rules['password'] = ['prohibited'];
            $rules['password_confirmation'] = ['prohibited'];
        }

        $data = $request->validate($rules, [
            'username.unique' => 'identity_taken', 'email.unique' => 'identity_taken',
            'username.regex' => 'invalid_username', 'current_password.current_password' => 'current_password_invalid',
        ]);
        // Public input is plaintext even if it resembles a trusted stored hash.
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        return $data;
    }
}
