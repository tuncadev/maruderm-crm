<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Mockery;
use Tests\TestCase;

class TeamAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string $username, RoleName $role = RoleName::Root): User
    {
        return app(CreateStaffUser::class)->create([
            'username' => $username, 'email' => $username.'@example.test', 'name' => ucfirst($username),
        ], 'FixturePassword!', $role);
    }

    public function test_username_and_email_login_restore_the_real_profile_and_logout(): void
    {
        $user = $this->staff('owner');
        $this->withSession(['_token' => 'fixture-token']);
        $session = session()->getId();
        $this->postJson('/api/v1/auth/login', ['identity' => ' OWNER ', 'password' => 'FixturePassword!', 'remember' => true])
            ->assertOk()->assertJsonPath('username', 'owner')->assertJsonPath('roles.0', 'root')
            ->assertJsonMissingPath('password')->assertJsonMissingPath('remember_token')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($session, session()->getId());
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->getJson('/api/v1/auth/user')->assertOk()->assertJsonPath('id', $user->id);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['identity' => 'OWNER@EXAMPLE.TEST', 'password' => 'FixturePassword!'])->assertOk();
    }

    public function test_authentication_rejects_bad_password_disabled_and_unteamed_users(): void
    {
        $user = $this->staff('owner', RoleName::Administrator);
        foreach (['missing', 'owner'] as $identity) {
            $this->postJson('/api/v1/auth/login', ['identity' => $identity, 'password' => 'WrongPassword!'])
                ->assertUnauthorized()->assertJsonPath('code', 'invalid_credentials');
        }
        $user->forceFill(['status' => 'disabled'])->save();
        $this->postJson('/api/v1/auth/login', ['identity' => 'owner', 'password' => 'FixturePassword!'])->assertUnauthorized();
        $user->forceFill(['status' => 'active'])->save();
        $user->teams()->detach();
        $this->postJson('/api/v1/auth/login', ['identity' => 'owner', 'password' => 'FixturePassword!'])->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_administrator_login_receives_only_its_inherited_team_role(): void
    {
        $user = $this->staff('client', RoleName::Administrator);
        $this->postJson('/api/v1/auth/login', ['identity' => 'client', 'password' => 'FixturePassword!'])
            ->assertOk()->assertJsonPath('roles', ['administrator']);
        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/v1/my-teams')->assertOk()->assertJsonPath('0.membersCount', 1);
        $this->getJson('/api/v1/teams')->assertForbidden();
    }

    public function test_teams_are_private_and_administrators_cannot_read_root_teams(): void
    {
        $root = $this->staff('owner');
        $admin = $this->staff('client', RoleName::Administrator);
        $this->getJson('/api/v1/teams')->assertUnauthorized();
        $this->actingAs($admin)->withSession(['staff_version' => $admin->auth_version])->getJson('/api/v1/teams')->assertForbidden();
        $this->getJson('/api/v1/teams/product')->assertForbidden();
        $this->getJson('/api/v1/my-teams')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.slug', 'store-administration')->assertJsonPath('0.members.0.id', $admin->id)
            ->assertJsonMissing(['username' => 'owner']);
        $this->actingAs($root)->withSession(['staff_version' => $root->auth_version])->getJson('/api/v1/teams')->assertOk()->assertJsonCount(count(RoleName::cases()));
        $this->getJson('/api/v1/teams/product')->assertOk()->assertJsonPath('members.0.id', $root->id)
            ->assertJsonPath('roles.0', 'root')->assertJsonMissingPath('members.0.password');
        $this->getJson('/api/v1/teams/not-a-team')->assertNotFound();
    }

    public function test_member_identity_roles_are_consistent_across_teams_without_exposing_other_team_details(): void
    {
        $root = $this->staff('owner');
        $user = $this->staff('warehouse', RoleName::WarehouseOperator);
        $user->teams()->attach(Team::where('slug', 'management')->firstOrFail());
        $this->actingAs($root)->withSession(['staff_version' => $root->auth_version]);
        $response = $this->getJson('/api/v1/teams/warehouse')->assertOk()
            ->assertJsonPath('members.0.username', 'warehouse')
            ->assertJsonMissingPath('members.0.teams')->assertJsonMissingPath('members.0.password');
        $this->assertEqualsCanonicalizing(['manager', 'warehouse_operator'], $response->json('members.0.roles'));
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
        $this->assertEqualsCanonicalizing($response->json('members.0.roles'), $this->getJson('/api/v1/auth/user')->assertOk()->json('roles'));
    }

    public function test_role_inheritance_is_live_and_legacy_grants_cannot_override_it(): void
    {
        $admin = $this->staff('client', RoleName::Administrator);
        $admin->roles()->attach(Role::where('name', 'root')->firstOrFail());
        $this->assertFalse($admin->hasRole(RoleName::Root));
        Role::where('name', 'administrator')->firstOrFail()->permissions()->syncWithoutDetaching([
            Permission::where('name', Permission::ROOT_ACCESS)->value('id'),
        ]);
        $this->assertFalse(Gate::forUser($admin)->allows(Permission::ROOT_ACCESS));
        $admin->teams()->detach();
        $this->assertFalse($admin->hasPermission(Permission::USERS_VIEW));
        $this->actingAs($admin)->withSession(['staff_version' => $admin->auth_version])->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_disabled_users_lose_access_on_an_existing_session(): void
    {
        $user = $this->staff('owner', RoleName::Administrator);
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
        $user->forceFill(['status' => 'disabled'])->save();
        $this->getJson('/api/v1/teams')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['identity' => 'unknown', 'password' => 'WrongPassword!'])->assertUnauthorized();
        }
        $this->postJson('/api/v1/auth/login', ['identity' => 'unknown', 'password' => 'WrongPassword!'])
            ->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_login_requires_request_forgery_protection_and_secure_session_cookies(): void
    {
        $this->staff('owner');
        $middleware = Mockery::mock(PreventRequestForgery::class, [app(), app('encrypter')])
            ->makePartial()->shouldAllowMockingProtectedMethods();
        $middleware->shouldReceive('runningUnitTests')->andReturn(false);
        app()->instance(PreventRequestForgery::class, $middleware);
        $this->postJson('/api/v1/auth/login', ['identity' => 'owner', 'password' => 'FixturePassword!'])->assertStatus(419);
        $response = $this->withSession(['_token' => 'fixture-csrf'])->postJson('/api/v1/auth/login', [
            'identity' => 'owner', 'password' => 'FixturePassword!',
        ], ['X-CSRF-TOKEN' => 'fixture-csrf'])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_existing_accounts_can_be_attached_without_password_or_role_resets(): void
    {
        $legacy = User::factory()->create();
        $legacy->roles()->attach(Role::where('name', 'root')->firstOrFail());
        $password = $legacy->password;
        $this->artisan('crm:setup-teams', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('team_user', 0);
        $this->artisan('crm:setup-teams')->assertSuccessful();
        $this->artisan('crm:setup-teams')->assertSuccessful();
        $this->assertDatabaseCount('team_user', 1);
        $this->assertSame($password, $legacy->fresh()->password);
        $this->assertTrue($legacy->refresh()->hasRole(RoleName::Root));
        $this->assertDatabaseCount('user_roles', 1);
        $this->assertSame(count(RoleName::cases()), Team::count());
    }
}
