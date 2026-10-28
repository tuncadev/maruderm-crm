<?php

namespace App;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateStaffUser
{
    /** @param array{name?: string, username: string, email: string, locale?: string} $attributes */
    public function create(array $attributes, #[\SensitiveParameter] string $password, RoleName $role): User
    {
        $data = Validator::make([
            'name' => $attributes['name'] ?? $attributes['username'],
            'username' => strtolower(trim($attributes['username'])),
            'email' => strtolower(trim($attributes['email'])),
            'locale' => $attributes['locale'] ?? 'uk',
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9][a-z0-9._-]*$/', Rule::unique('users')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'locale' => ['required', Rule::in(config('crm.locales'))],
            'password' => ['required', 'string', Password::defaults()],
        ])->validate();

        return DB::transaction(function () use ($data, $role): User {
            $slug = $role->teamSlug();
            $team = Team::where('slug', $slug)->whereHas('roles', fn ($query) => $query->where('name', $role->value))->firstOrFail();
            $user = User::create($data);
            if ($role === RoleName::Root) {
                app(SingletonRoot::class)->claim($user);
            }
            $user->teams()->attach($team);

            return $user->refresh();
        });
    }
}
