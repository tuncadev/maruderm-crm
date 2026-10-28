<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\ProvisionStaffRoles;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class StaffRoleCoverageTest extends TestCase
{
    use RefreshDatabase;

    private ?string $credentialPath = null;

    protected function tearDown(): void
    {
        if ($this->credentialPath && is_file($this->credentialPath)) {
            unlink($this->credentialPath);
        }
        parent::tearDown();
    }

    private function staff(RoleName $role): User
    {
        return app(CreateStaffUser::class)->create([
            'username' => $role->value, 'email' => $role->value.'@example.test',
        ], 'FixturePassword!', $role);
    }

    public function test_all_seven_roles_can_sign_in_and_only_root_can_read_all_teams(): void
    {
        $this->seed(RolePermissionSeeder::class);
        foreach (RoleName::cases() as $role) {
            $user = $this->staff($role);
            $this->postJson('/api/v1/auth/login', ['identity' => $user->username, 'password' => 'FixturePassword!'])
                ->assertOk()->assertJsonPath('roles', [$role->value]);
            $this->getJson('/api/v1/my-teams')->assertOk()->assertJsonCount(1)
                ->assertJsonPath('0.slug', $role->teamSlug())->assertJsonPath('0.members.0.id', $user->id);
            $response = $this->getJson('/api/v1/teams');
            if ($role === RoleName::Root) {
                $response->assertOk()->assertJsonCount(7);
            } else {
                $response->assertForbidden();
            }
            $this->postJson('/api/v1/auth/logout')->assertOk();
        }
    }

    public function test_specialists_do_not_inherit_administrator_or_financial_access(): void
    {
        $this->seed(RolePermissionSeeder::class);
        foreach ([RoleName::Manager, RoleName::SalesAgent, RoleName::WarehouseOperator, RoleName::Accountant, RoleName::Viewer] as $role) {
            $user = $this->staff($role);
            $this->assertFalse(Gate::forUser($user)->allows('root.access'));
            $this->assertFalse(Gate::forUser($user)->allows('users.manage'));
            $this->assertFalse(Gate::forUser($user)->allows('users.view'));
            $this->assertTrue(Gate::forUser($user)->allows('teams.own.view'));
            $this->assertSame($role === RoleName::Accountant, Gate::forUser($user)->allows('reports.financial.view'));
            $this->assertSame(in_array($role, [RoleName::Manager, RoleName::SalesAgent], true), Gate::forUser($user)->allows('orders.manage'));
            $this->assertSame(in_array($role, [RoleName::Manager, RoleName::WarehouseOperator], true), Gate::forUser($user)->allows('inventory.manage'));
        }
    }

    public function test_local_plan_creates_five_missing_teams_and_users_preserving_existing_accounts(): void
    {
        foreach ([RoleName::Root, RoleName::Administrator] as $role) {
            $model = Role::create(['name' => $role->value]);
            $team = Team::create(['slug' => $role->teamSlug(), ...config('staff-teams.'.$role->value)]);
            $team->roles()->attach($model);
            $this->staff($role);
        }
        $passwords = User::pluck('password', 'id')->all();
        $provisioner = app(ProvisionStaffRoles::class);
        $plan = $provisioner->plan();
        $this->assertCount(5, array_filter($plan['roles'], fn ($role) => $role['createTeam']));
        $this->assertCount(5, array_filter($plan['roles'], fn ($role) => $role['createUser']));
        $this->assertDatabaseCount('users', 2);
        $this->assertSame($provisioner->code($plan), $provisioner->code($provisioner->plan()));
        $this->credentialPath = sys_get_temp_dir().'/crm-role-test-'.bin2hex(random_bytes(8)).'.env';
        $receipt = $provisioner->apply($plan, $this->credentialPath);
        $this->assertCount(7, $receipt['teams']);
        $this->assertDatabaseCount('roles', 7);
        $this->assertDatabaseCount('teams', 7);
        $this->assertDatabaseCount('users', 7);
        $this->assertSame($passwords, User::whereIn('id', array_keys($passwords))->pluck('password', 'id')->all());
        $this->assertSame(0600, fileperms($this->credentialPath) & 0777);
        $credentials = parse_ini_file($this->credentialPath, scanner_mode: INI_SCANNER_RAW);
        foreach ([RoleName::Manager, RoleName::SalesAgent, RoleName::WarehouseOperator, RoleName::Accountant, RoleName::Viewer] as $role) {
            $key = 'CRM_LOCAL_'.strtoupper($role->value);
            $user = User::where('username', $credentials[$key.'_USERNAME'])->firstOrFail();
            $this->assertTrue(Hash::check($credentials[$key.'_PASSWORD'], $user->password));
            $this->assertTrue($user->hasRole($role));
        }
        $provisioner->apply($provisioner->plan(), $this->credentialPath);
        $this->assertDatabaseCount('users', 7);
    }

    public function test_a_stale_plan_is_rejected_before_any_users_are_added(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $provisioner = app(ProvisionStaffRoles::class);
        $plan = $provisioner->plan();
        $this->staff(RoleName::Viewer);
        $this->credentialPath = sys_get_temp_dir().'/crm-role-test-'.bin2hex(random_bytes(8)).'.env';
        try {
            $provisioner->apply($plan, $this->credentialPath);
            $this->fail('A stale plan was applied.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('users', 1);
            $this->assertFileDoesNotExist($this->credentialPath);
        }
    }
}
