<?php

namespace App;

use App\Models\CollaborationTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TaskAccess
{
    public function administrator(User $user): bool
    {
        return $user->hasRole(RoleName::Root) || $user->hasRole(RoleName::Administrator);
    }

    public function visible(User $user): Builder
    {
        $query = CollaborationTask::query();
        if (! $this->administrator($user)) {
            $query->where(function (Builder $query) use ($user): void {
                $query->where('creator_id', $user->id)->orWhere('assignee_id', $user->id)
                    ->orWhereHas('participants', fn (Builder $people) => $people->where('users.id', $user->id)
                        ->where(fn (Builder $flags) => $flags->where('following', true)->orWhere('mentioned', true)));
            });
        }

        return $query;
    }

    public function task(User $user, int $id, bool $lock = false): CollaborationTask
    {
        $query = $this->visible($user)->whereKey($id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    public function activeUser(int $id): User
    {
        $user = User::with('teams.roles')->lockForUpdate()->find($id);
        if (! $user || ! $user->isStaff()) {
            throw ValidationException::withMessages(['assignee_id' => 'task_user_unavailable']);
        }

        return $user;
    }

    public function directory(): Collection
    {
        return User::with('teams.roles')->where('status', 'active')->whereNull('blocked_at')->where('password_setup_required', false)
            ->whereHas('teams.roles')->orderBy('username')->get()->filter(fn (User $user): bool => $user->isStaff())->values();
    }

    public function identity(User $user): array
    {
        return ['id' => (string) $user->id, 'username' => $user->username, 'roles' => $user->inheritedRoleNames(),
            'active' => $user->isStaff(), 'initials' => mb_strtoupper(mb_substr($user->username, 0, 2))];
    }
}
