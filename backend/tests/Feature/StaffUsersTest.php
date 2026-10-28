<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaffUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function createUser(string $username, RoleName $role = RoleName::Administrator): User
    {
        return app(CreateStaffUser::class)->create([
            'username' => $username,
            'email' => $username.'@example.test',
        ], 'FixturePassword!', $role);
    }

    public function test_staff_schema_defaults_hashing_and_secret_serialization(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'username', 'email', 'name', 'password', 'phone', 'avatar_path', 'locale',
            'timezone', 'status', 'email_verified_at', 'last_login_at', 'remember_token',
        ]));

        $user = $this->createUser('testroot', RoleName::Root);
        $this->assertSame('active', $user->status);
        $this->assertSame('uk', $user->locale);
        $this->assertSame('Europe/Kyiv', $user->timezone);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->last_login_at);
        $this->assertTrue(Hash::check('FixturePassword!', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_only_active_root_can_access_root_area(): void
    {
        $root = $this->createUser('testroot', RoleName::Root);
        $admin = $this->createUser('testadmin');

        $this->assertTrue(Gate::forUser($root)->allows(Permission::ROOT_ACCESS));
        $this->assertFalse(Gate::forUser($admin)->allows(Permission::ROOT_ACCESS));
        $this->assertFalse(Gate::forUser($admin)->allows(Permission::USERS_MANAGE));

        try {
            $root->forceFill(['status' => 'disabled'])->save();
            $this->fail('Root was disabled.');
        } catch (ValidationException) {
            $this->assertTrue($root->refresh()->hasRole(RoleName::Root));
        }
        $admin->forceFill(['status' => 'disabled'])->save();
        $this->assertFalse(Gate::forUser($admin)->allows(Permission::USERS_MANAGE));
    }

    public function test_password_policy_requires_length_uppercase_lowercase_and_symbol_without_requiring_digits(): void
    {
        foreach (['Aa!', 'lowercase!', 'UPPERCASE!', 'NoSymbols123', '12345678!'] as $password) {
            $this->assertTrue(Validator::make(['password' => $password], ['password' => [Password::defaults()]])->fails());
        }

        $this->assertTrue(Validator::make(['password' => 'GoodPass!'], ['password' => [Password::defaults()]])->passes());
    }

    public function test_weak_password_cannot_be_used_to_create_an_account(): void
    {
        try {
            app(CreateStaffUser::class)->create(['username' => 'weakuser', 'email' => 'weak@example.test'], 'weak', RoleName::Administrator);
            $this->fail('Weak password was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_direct_model_password_updates_also_enforce_the_policy(): void
    {
        $user = $this->createUser('testadmin');
        $original = $user->password;
        try {
            $user->update(['password' => 'weak']);
            $this->fail('Weak replacement password was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }
        $this->assertSame($original, $user->fresh()->password);
    }

    public function test_username_and_email_are_normalized_and_duplicates_rejected(): void
    {
        $user = app(CreateStaffUser::class)->create([
            'username' => ' TestAdmin ', 'email' => ' ADMIN@EXAMPLE.TEST ',
        ], 'FixturePassword!', RoleName::Administrator);

        $this->assertSame('testadmin', $user->username);
        $this->assertSame('admin@example.test', $user->email);
        try {
            app(CreateStaffUser::class)->create([
                'username' => 'TESTADMIN', 'email' => 'ADMIN@EXAMPLE.TEST',
            ], 'FixturePassword!', RoleName::Root);
            $this->fail('Duplicate identity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('username', $exception->errors());
            $this->assertArrayHasKey('email', $exception->errors());
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_permission_seed_is_repeatable_without_resetting_existing_users(): void
    {
        $user = $this->createUser('testadmin');
        $password = $user->password;
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(count(RoleName::cases()), Role::count());
        $this->assertSame(count(array_unique(array_merge(...array_map(fn (RoleName $role) => $role->permissions(), RoleName::cases())))), Permission::count());
        $this->assertSame($password, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_console_can_create_a_root_from_process_only_bootstrap_configuration(): void
    {
        config(['crm.bootstrap_password' => 'FixturePassword!']);

        $this->artisan('crm:create-user', [
            'username' => 'testroot', 'email' => 'root@example.test', '--role' => 'root',
        ])->expectsOutput('Created root user testroot.')->assertSuccessful();

        $this->assertTrue(User::where('username', 'testroot')->firstOrFail()->hasRole(RoleName::Root));
    }
}
