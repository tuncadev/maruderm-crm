<?php

namespace App\Console\Commands;

use App\CreateStaffUser;
use App\RoleName;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('crm:create-user {username} {email} {--role=administrator} {--name=} {--locale=uk}')]
#[Description('Create a CRM staff user without printing or accepting a password in command arguments')]
class CreateStaffUserCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CreateStaffUser $creator): int
    {
        $role = RoleName::tryFrom((string) $this->option('role'));
        if (! $role) {
            $this->error('Role must be one of: '.implode(', ', array_column(RoleName::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $password = config('crm.bootstrap_password');
        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Provide the bootstrap password through the process environment or use the hidden password prompt.');

                return self::FAILURE;
            }
            $password = $this->secret('Password');
        }

        try {
            $user = $creator->create([
                'username' => (string) $this->argument('username'),
                'email' => (string) $this->argument('email'),
                'name' => $this->option('name') ?: (string) $this->argument('username'),
                'locale' => (string) $this->option('locale'),
            ], (string) $password, $role);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->error($field.': '.implode(' ', $messages));
            }

            return self::FAILURE;
        }

        $this->info('Created '.$role->value.' user '.$user->username.'.');

        return self::SUCCESS;
    }
}
