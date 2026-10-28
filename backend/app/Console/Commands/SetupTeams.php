<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\User;
use App\RoleName;
use App\SingletonRoot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('crm:setup-teams {--dry-run : Show the existing staff memberships without writing}')]
#[Description('Assign existing staff to their corresponding team without changing passwords or legacy roles')]
class SetupTeams extends Command
{
    public function handle(): int
    {
        $plan = [];
        foreach (RoleName::cases() as $role) {
            $slug = $role->teamSlug();
            $team = Team::where('slug', $slug)->whereHas('roles', fn ($query) => $query->where('name', $role->value))->firstOrFail();
            foreach (User::whereHas('roles', fn ($query) => $query->where('name', $role->value))->get() as $user) {
                $plan[] = [$team, $user];
                $this->line($user->username.' -> '.$team->slug);
            }
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run: no changes saved.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($plan): void {
            foreach ($plan as [$team, $user]) {
                if ($team->slug === 'product') {
                    app(SingletonRoot::class)->claim($user);
                }
                $team->users()->syncWithoutDetaching([$user->id]);
            }
        });
        $this->info('Team memberships saved; passwords and legacy assignments unchanged.');

        return self::SUCCESS;
    }
}
