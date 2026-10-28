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
        $permissions = collect(RoleName::cases())->flatMap(fn (RoleName $role) => $role->permissions())->unique()
            ->mapWithKeys(fn (string $name): array => [$name => Permission::firstOrCreate(['name' => $name])->id]);

        foreach (RoleName::cases() as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName->value]);
            $names = $roleName->permissions();
            $role->permissions()->syncWithoutDetaching($permissions->only($names)->values()->all());
        }

        $this->call(TeamSeeder::class);
    }
}
