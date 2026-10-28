<?php

namespace App\Http\Resources;

use App\RoleName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('teams.roles');
        $roles = $this->teams->flatMap(fn ($team) => $team->roles->pluck('name'))
            ->filter(fn ($role) => RoleName::tryFrom($role) !== null && ($role !== 'root' || $this->resource->isRootAccount()))
            ->unique()->values()->all();

        return [
            'id' => $this->id, 'name' => $this->name, 'username' => $this->username, 'email' => $this->email,
            'phone' => $this->phone, 'locale' => $this->locale, 'timezone' => $this->timezone,
            'status' => $this->trashed() ? 'removed' : ($this->blocked_at ? 'blocked' : $this->status),
            'passwordSetupRequired' => $this->password_setup_required,
            'isRoot' => $this->resource->isRootAccount(), 'roles' => $roles,
            'avatarUrl' => $this->trashed() ? null : $this->resource->avatarUrl(),
            'teams' => $this->teams->map(fn ($team) => ['id' => $team->id, 'slug' => $team->slug, 'name' => $team->name])->all(),
        ];
    }
}
