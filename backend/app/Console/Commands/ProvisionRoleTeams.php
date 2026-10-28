<?php

namespace App\Console\Commands;

use App\ProvisionStaffRoles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('crm:provision-role-teams {--dry-run : Produce the review plan without database changes} {--confirm= : Exact code from the reviewed local data plan}')]
#[Description('Prepare or apply a confirmed local plan for one populated team per discussed staff role')]
class ProvisionRoleTeams extends Command
{
    public function handle(ProvisionStaffRoles $provisioner): int
    {
        if (! app()->environment('local') || config('database.default') !== 'mysql'
            || config('database.connections.mysql.database') !== 'maruderm_crm'
            || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)) {
            $this->error('This command is restricted to the isolated local maruderm_crm database.');

            return self::FAILURE;
        }
        try {
            $plan = $provisioner->plan();
            $code = $provisioner->code($plan);
            $directory = base_path('../tmp/staff-roles');
            if (is_link($directory) || is_link(base_path('../tmp'))) {
                $this->error('The local report directory must not be a symlink.');

                return self::FAILURE;
            }
            File::ensureDirectoryExists($directory, 0700);
            if ($this->option('confirm') && ! $this->option('dry-run')) {
                $saved = json_decode(File::get($directory.'/plan.json'), true, flags: JSON_THROW_ON_ERROR);
                if (! hash_equals($code, (string) $this->option('confirm')) || $provisioner->code($saved) !== $code) {
                    $this->error('Confirmation does not match the current reviewed plan. Run a fresh dry run.');

                    return self::FAILURE;
                }
                $receipt = $provisioner->apply($plan, base_path('../.env.staff.local'));
                File::put($directory.'/receipt.json', json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
                $this->info('Local plan applied and read back. New test credentials are in the ignored .env.staff.local (mode 0600).');

                return self::SUCCESS;
            }
            File::put($directory.'/plan.json', json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            $csv = fopen($directory.'/changes.csv', 'w');
            fputcsv($csv, ['role', 'team', 'create_role', 'create_team', 'create_user', 'username'], escape: '');
            $report = "# Local CRM role setup\n\nNo database changes have been applied. Production is outside this plan.\n\nExisting accounts, memberships, team roles and passwords are preserved. New credentials will be generated only on approved application and stored in the ignored project .env.staff.local with mode 0600. No passwords are included in this plan.\n\n| Role | Team | New user |\n|---|---|---|\n";
            foreach ($plan['roles'] as $item) {
                fputcsv($csv, [$item['role'], $item['team'], (int) $item['createRole'], (int) $item['createTeam'], (int) $item['createUser'], $item['user']['username'] ?? 'existing member'], escape: '');
                $report .= '| '.$item['role'].' | '.$item['team'].' | '.($item['user']['username'] ?? 'preserve existing member')." |\n";
            }
            fclose($csv);
            $report .= "\nPermission additions are listed exactly in plan.json. Commerce permissions define boundaries for future modules; this change does not add those modules or menus. Viewer can read its own team; other sections require separate explicit permission. Root remains exclusive to the product team.\n\nConfirmation code: **".$code."**\n";
            File::put($directory.'/REPORT.md', $report);
            $this->info('Dry run only: '.collect($plan['roles'])->where('createTeam', true)->count().' new teams; '.collect($plan['roles'])->where('createUser', true)->count().' new users.');
            $this->line('Review: '.$directory.'/REPORT.md');
            $this->line('Confirmation code: '.$code);
        } catch (\Throwable $error) {
            $this->error('Provisioning could not proceed ('.$error::class.'). No credentials were printed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
