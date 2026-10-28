<?php

namespace App;

use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProvisionStaffRoles
{
    /** @return array<string, mixed> */
    public function plan(): array
    {
        $roles = [];
        foreach (RoleName::cases() as $roleName) {
            $role = Role::where('name', $roleName->value)->with('permissions')->first();
            $team = Team::where('slug', $roleName->teamSlug())->with('roles')->first();
            if ($team && ! $team->roles->contains('name', $roleName->value)) {
                throw new RuntimeException('An existing canonical team has a different role.');
            }
            $needsUser = ! $team || ! $team->users()->where('status', 'active')->exists();
            $username = str_replace('_operator', '', str_replace('_agent', '', $roleName->value)).'.demo';
            $email = str_replace('.demo', '', $username).'@example.test';
            if ($needsUser && User::withTrashed()->where('username', $username)->orWhere('email', $email)->exists()) {
                throw new RuntimeException('A planned test identity already exists outside its target team.');
            }
            $roles[] = [
                'role' => $roleName->value, 'team' => $roleName->teamSlug(),
                'definition' => config('staff-teams.'.$roleName->value),
                'createRole' => ! $role, 'createTeam' => ! $team,
                'permissionsToAdd' => array_values(array_diff($roleName->permissions(), $role?->permissions->pluck('name')->all() ?? [])),
                'createUser' => $needsUser,
                'user' => $needsUser ? ['username' => $username, 'email' => $email, 'name' => ucfirst(str_replace('_', ' ', $roleName->value)).' Demo'] : null,
            ];
        }
        $snapshot = [
            'roles' => Role::with('permissions:id,name')->orderBy('id')->get()->map(fn ($role) => [$role->id, $role->name, $role->permissions->pluck('name')->sort()->values()->all()])->all(),
            'teams' => Team::with('roles:id,name', 'users:id,status')->orderBy('id')->get()->map(fn ($team) => [$team->id, $team->slug, $team->roles->pluck('name')->sort()->values()->all(), $team->users->map(fn ($user) => [$user->id, $user->status])->sortBy(0)->values()->all()])->all(),
            'users' => User::orderBy('id')->get(['id', 'username', 'email', 'status'])->toArray(),
        ];

        return ['scope' => 'local CRM only', 'roles' => $roles, 'before' => $snapshot, 'snapshot' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))];
    }

    public function code(array $plan): string
    {
        return strtoupper(substr(hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR)), 0, 10));
    }

    /** @return array<string, mixed> */
    public function apply(array $plan, string $credentialPath): array
    {
        $newCredentials = [];
        if ($this->code($plan) !== $this->code($this->plan())) {
            throw new RuntimeException('The reviewed data plan is stale.');
        }
        if (collect($plan['roles'])->contains('createUser', true) && file_exists($credentialPath)) {
            throw new RuntimeException('The local credential file already exists; it will not be overwritten.');
        }
        $createdFile = false;
        try {
            return DB::transaction(function () use ($plan, $credentialPath, &$newCredentials, &$createdFile): array {
                if ($this->code($plan) !== $this->code($this->plan())) {
                    throw new RuntimeException('The reviewed data plan changed before application.');
                }
                app(RolePermissionSeeder::class)->run();
                foreach ($plan['roles'] as $item) {
                    if (! $item['createUser']) {
                        continue;
                    }
                    $password = 'aA!'.bin2hex(random_bytes(18));
                    app(CreateStaffUser::class)->create($item['user'], $password, RoleName::from($item['role']));
                    $key = 'CRM_LOCAL_'.strtoupper($item['role']);
                    $newCredentials[] = $key.'_USERNAME="'.$item['user']['username'].'"';
                    $newCredentials[] = $key.'_EMAIL="'.$item['user']['email'].'"';
                    $newCredentials[] = $key.'_PASSWORD="'.$password.'"';
                }
                $readback = Team::with('roles:id,name', 'users:id,username,status')->orderBy('id')->get()->map(fn ($team) => [
                    'team' => $team->slug, 'roles' => $team->roles->pluck('name')->all(),
                    'users' => $team->users->map(fn ($user) => $user->only(['id', 'username', 'status']))->all(),
                ])->all();
                foreach ($plan['roles'] as $item) {
                    if (! Team::where('slug', $item['team'])->whereHas('users', fn ($query) => $query->where('status', 'active'))->exists()) {
                        throw new RuntimeException('A team has no active member after provisioning.');
                    }
                }
                if ($newCredentials) {
                    $mask = umask(0077);
                    try {
                        $file = fopen($credentialPath, 'x');
                    } finally {
                        umask($mask);
                    }
                    if (! $file) {
                        throw new RuntimeException('Cannot create the private local credential file.');
                    }
                    $createdFile = true;
                    if (! chmod($credentialPath, 0600)) {
                        fclose($file);
                        throw new RuntimeException('Cannot restrict local credential file permissions.');
                    }
                    clearstatcache(true, $credentialPath);
                    if ((fileperms($credentialPath) & 0777) !== 0600) {
                        fclose($file);
                        throw new RuntimeException('Local credential file permissions are not private.');
                    }
                    $contents = "# Local test logins only. Never commit or share this file.\n".implode("\n", $newCredentials)."\n";
                    $written = fwrite($file, $contents);
                    fclose($file);
                    if ($written !== strlen($contents)) {
                        throw new RuntimeException('Could not save all local test credentials.');
                    }
                }

                return ['code' => $this->code($plan), 'before' => $plan['before'], 'changes' => $plan['roles'], 'teams' => $readback];
            });
        } catch (\Throwable $error) {
            if ($createdFile) {
                unlink($credentialPath);
            }
            throw $error;
        }
    }
}
