<?php

namespace App;

use App\Models\StaffRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageStaffUsers
{
    public function assertTeams(array $ids): void
    {
        if (Team::whereIn('id', $ids)->count() !== count($ids)
            || Team::whereIn('id', $ids)->whereHas('roles', fn ($query) => $query->where('name', 'root'))->exists()) {
            throw ValidationException::withMessages(['team_ids' => 'root_team_forbidden']);
        }
    }

    public function create(User $actor, array $data): User
    {
        Gate::forUser($actor)->authorize('root.access');

        return DB::transaction(function () use ($actor, $data): User {
            $this->assertTeams($data['team_ids']);
            if (isset($data['password']) || isset($data['password_confirmation'])) {
                throw ValidationException::withMessages(['password' => 'password_prohibited']);
            }
            $user = new User(Arr::only($data, ['name', 'username', 'email', 'phone', 'locale', 'timezone']));
            $user->password = Hash::make(Str::random(64));
            $user->status = 'invited';
            $user->password_setup_required = true;
            $user->save();
            $user->teams()->sync($data['team_ids']);
            $this->event($actor, $user, 'created', ['team_ids' => $data['team_ids']]);

            return $user->refresh();
        });
    }

    public function update(User $actor, User $target, array $data): User
    {
        Gate::forUser($actor)->authorize('root.access');

        return DB::transaction(function () use ($actor, $target, $data): User {
            $user = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->assertManageable($actor, $user);
            $this->assertTeams($data['team_ids']);
            $before = $user->teams()->pluck('teams.id')->sort()->values()->all();
            $user->fill(Arr::only($data, ['name', 'username', 'email', 'phone', 'locale', 'timezone']));
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            if (isset($data['password']) || isset($data['password_confirmation'])) {
                throw ValidationException::withMessages(['password' => 'password_prohibited']);
            }
            if ($user->isDirty(['email', 'username']) || $before !== collect($data['team_ids'])->sort()->values()->all()) {
                $user->auth_version++;
                $user->remember_token = Str::random(60);
            }
            $user->save();
            $user->teams()->sync($data['team_ids']);
            $this->event($actor, $user, 'updated', ['team_ids' => $data['team_ids']]);

            return $user->refresh();
        });
    }

    public function status(User $actor, User $target, string $action, ?string $reason = null): User
    {
        Gate::forUser($actor)->authorize('root.access');

        return DB::transaction(function () use ($actor, $target, $action, $reason): User {
            $user = User::withTrashed()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->assertManageable($actor, $user);
            if ($user->trashed() && $action !== 'activate') {
                throw ValidationException::withMessages(['account' => 'already_removed']);
            }
            $previous = $user->trashed() ? 'removed' : ($user->blocked_at ? 'blocked' : $user->status);
            $user->auth_version++;
            $user->remember_token = Str::random(60);
            if ($action === 'activate') {
                $user->status = $user->password_setup_required ? 'invited' : 'active';
                $user->blocked_at = null;
                if ($user->trashed()) {
                    $user->restore();
                }
            } else {
                $user->status = 'disabled';
                $user->blocked_at = $action === 'block' ? now() : null;
            }
            $user->save();
            if ($action === 'remove') {
                $user->delete();
                StaffRequest::where('target_user_id', $user->id)->where('kind', 'removal')->where('status', 'pending')->update([
                    'status' => 'approved', 'open_key' => null, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $reason,
                ]);
            }
            $this->event($actor, $user, $action, ['before' => $previous, 'reason' => $reason]);

            return $user;
        });
    }

    private function assertManageable(User $actor, User $target): void
    {
        if ($target->isRootAccount()) {
            throw ValidationException::withMessages(['account' => 'root_protected']);
        }
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages(['account' => 'self_management_forbidden']);
        }
    }

    public function event(User $actor, User $user, string $action, array $metadata = []): void
    {
        DB::table('staff_events')->insert(['actor_id' => $actor->id, 'user_id' => $user->id, 'action' => $action,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
