<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\RoleName;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = collect([Permission::ROOT_ACCESS, Permission::USERS_VIEW, Permission::USERS_MANAGE])
            ->mapWithKeys(fn (string $name): array => [$name => Permission::firstOrCreate(['name' => $name])->id]);

        foreach (RoleName::cases() as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName->value]);
            $names = $roleName === RoleName::Root
                ? $permissions->keys()->all()
                : [Permission::USERS_VIEW, Permission::USERS_MANAGE];
            $role->permissions()->syncWithoutDetaching($permissions->only($names)->values()->all());
        }

        $this->call(TeamSeeder::class);
    }
}
