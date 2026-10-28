<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Team;
use App\RoleName;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    public function run(): void
    {
        foreach (RoleName::cases() as $roleName) {
            $definition = config('staff-teams.'.$roleName->value);
            $team = Team::firstOrCreate(['slug' => $roleName->teamSlug()], $definition);
            // Repeating a seed must not restore removed memberships or reset team roles.
            if ($team->wasRecentlyCreated) {
                $team->roles()->attach(Role::where('name', $roleName->value)->firstOrFail());
            }
        }
    }
}
