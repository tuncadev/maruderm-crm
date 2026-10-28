<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Fillable(['name', 'username', 'email', 'password', 'phone', 'avatar_path', 'locale', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected function username(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => strtolower(trim($value)));
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => strtolower(trim($value)));
    }

    protected function password(): Attribute
    {
        return Attribute::make(set: function (#[\SensitiveParameter] string $value): string {
            if (Hash::isHashed($value)) {
                return $value;
            }

            Validator::make(['password' => $value], ['password' => ['required', Password::defaults()]])->validate();

            return Hash::make($value);
        });
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles');
    }

    public function hasRole(RoleName $role): bool
    {
        return $this->status === 'active'
            && $this->teams()->whereHas('roles', fn ($query) => $query->where('name', $role->value))->exists();
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withTimestamps();
    }

    public function isStaff(): bool
    {
        return $this->status === 'active' && $this->teams()->whereHas('roles', fn ($query) => $query->whereIn('name', array_column(RoleName::cases(), 'value')))->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($permission === Permission::ROOT_ACCESS) {
            return $this->hasRole(RoleName::Root);
        }

        return $this->hasRole(RoleName::Root)
            || $this->teams()->whereHas('roles.permissions', fn ($query) => $query->where('name', $permission))->exists();
    }
}
