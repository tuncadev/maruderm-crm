<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\PasswordSetupNotification;
use App\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'username', 'email', 'password', 'phone', 'avatar_path', 'locale', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->exists && $user->isRootAccount() && ($user->status !== 'active' || $user->blocked_at || $user->deleted_at)) {
                throw ValidationException::withMessages(['account' => 'root_protected']);
            }
        });
        static::deleting(function (User $user): void {
            if ($user->isRootAccount()) {
                throw ValidationException::withMessages(['account' => 'root_protected']);
            }
        });
    }

    public function isRootAccount(): bool
    {
        return $this->exists && DB::table('root_accounts')->where('slot', 'root')->where('user_id', $this->id)->exists();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordSetupNotification($token));
    }

    public function canSetPasswordByEmail(): bool
    {
        return in_array($this->status, ['active', 'invited'], true) && ! $this->blocked_at && ! $this->trashed()
            && $this->teams()->whereHas('roles')->exists();
    }

    /** @return list<string> */
    public function inheritedRoleNames(): array
    {
        $this->loadMissing('teams.roles');

        return $this->teams->flatMap(fn ($team) => $team->roles->pluck('name'))
            ->filter(fn ($role) => RoleName::tryFrom($role) !== null && ($role !== 'root' || $this->isRootAccount()))
            ->unique()->values()->all();
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? '/api/v1/users/'.$this->id.'/avatar?v='.substr(hash('sha256', $this->avatar_path), 0, 12) : null;
    }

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
            'blocked_at' => 'datetime', 'auth_version' => 'integer', 'password_setup_required' => 'boolean',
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
        return $this->status === 'active' && ! $this->password_setup_required && ! $this->blocked_at && ! $this->trashed()
            && ($role !== RoleName::Root || $this->isRootAccount())
            && $this->teams()->whereHas('roles', fn ($query) => $query->where('name', $role->value))->exists();
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withTimestamps();
    }

    public function isStaff(): bool
    {
        return $this->status === 'active' && ! $this->password_setup_required && ! $this->blocked_at && ! $this->trashed()
            && ($this->hasRole(RoleName::Root) || $this->teams()->whereHas('roles', fn ($query) => $query->whereIn('name', array_values(array_diff(array_column(RoleName::cases(), 'value'), ['root']))))->exists());
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->status !== 'active' || $this->password_setup_required || $this->blocked_at || $this->trashed()) {
            return false;
        }

        if (in_array($permission, [Permission::ROOT_ACCESS, Permission::USERS_VIEW, Permission::USERS_MANAGE], true)) {
            return $this->hasRole(RoleName::Root);
        }

        return $this->hasRole(RoleName::Root)
            || $this->teams()->whereHas('roles', fn ($query) => $query->where('name', '!=', 'root')->whereHas('permissions', fn ($permissions) => $permissions->where('name', $permission)))->exists();
    }
}
