<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Team;
use App\Models\User;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'crm@example.test', 'app.url' => 'https://crm.example.test']);
        Notification::fake();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string $name, RoleName $role): User
    {
        return app(CreateStaffUser::class)->create(['username' => $name, 'email' => $name.'@example.test'], 'FixturePassword!', $role);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
    }

    private function payload(): array
    {
        return ['name' => 'New person', 'username' => 'new.person', 'email' => 'new@example.test', 'phone' => '', 'locale' => 'uk', 'timezone' => 'Europe/Kyiv', 'team_ids' => [Team::where('slug', 'sales')->value('id')]];
    }

    public function test_only_root_can_manage_other_users(): void
    {
        $admin = $this->staff('admin', RoleName::Administrator);
        $target = $this->staff('sales', RoleName::SalesAgent);
        $this->getJson('/api/v1/users')->assertUnauthorized();
        $this->signIn($admin);
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', $this->payload())->assertForbidden();
        $this->putJson('/api/v1/users/'.$target->id, $this->payload())->assertForbidden();
        foreach (['block', 'disable', 'activate', 'remove'] as $action) {
            $this->postJson('/api/v1/users/'.$admin->id.'/status', ['action' => $action])->assertForbidden();
        }
        $root = $this->staff('root', RoleName::Root);
        $this->signIn($root);
        $this->getJson('/api/v1/users')->assertOk()->assertJsonPath('total', 3);
        $this->postJson('/api/v1/users', $this->payload())->assertCreated()->assertJsonPath('roles', ['sales_agent'])->assertJsonMissingPath('password');
        $this->assertDatabaseHas('staff_events', ['actor_id' => $root->id, 'action' => 'created']);
    }

    public function test_root_can_edit_block_disable_remove_and_restore_a_user(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $target = $this->staff('sales', RoleName::SalesAgent);
        $this->signIn($root);
        $data = $this->payload();
        $data['username'] = 'sales';
        $data['email'] = 'sales@example.test';
        $data['team_ids'] = [Team::where('slug', 'warehouse')->value('id')];
        $this->putJson('/api/v1/users/'.$target->id, $data)->assertOk()->assertJsonPath('roles', ['warehouse_operator']);
        $this->postJson('/api/v1/users/'.$target->id.'/status', ['action' => 'block'])->assertOk()->assertJsonPath('status', 'blocked');
        $this->postJson('/api/v1/users/'.$target->id.'/status', ['action' => 'disable'])->assertOk()->assertJsonPath('status', 'disabled');
        $this->postJson('/api/v1/users/'.$target->id.'/status', ['action' => 'activate'])->assertOk()->assertJsonPath('status', 'active');
        $this->postJson('/api/v1/users/'.$target->id.'/status', ['action' => 'remove'])->assertOk()->assertJsonPath('status', 'removed');
        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->postJson('/api/v1/users/'.$target->id.'/status', ['action' => 'activate'])->assertOk()->assertJsonPath('status', 'active');
        $this->assertFalse($target->fresh()->trashed());
    }

    public function test_exactly_one_root_is_enforced_for_console_creation_and_api_team_assignment(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $this->signIn($root);
        try {
            $this->staff('secondroot', RoleName::Root);
            $this->fail('A second Root was created.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('users', 1);
        }
        $data = $this->payload();
        $data['team_ids'] = [Team::where('slug', 'product')->value('id')];
        $this->postJson('/api/v1/users', $data)->assertUnprocessable()->assertJsonValidationErrors('team_ids');
        $this->assertDatabaseCount('root_accounts', 1);
        foreach (['block', 'disable', 'activate', 'remove'] as $action) {
            $this->postJson('/api/v1/users/'.$root->id.'/status', ['action' => $action])->assertUnprocessable();
        }
        $target = $this->staff('viewer', RoleName::Viewer);
        $this->putJson('/api/v1/users/'.$target->id, $data)->assertUnprocessable();
        $this->assertTrue($root->fresh()->hasRole(RoleName::Root));
    }

    public function test_a_noncanonical_root_membership_does_not_grant_root_permissions(): void
    {
        $this->staff('root', RoleName::Root);
        $viewer = $this->staff('viewer', RoleName::Viewer);
        $viewer->teams()->attach(Team::where('slug', 'product')->firstOrFail());
        $this->assertFalse($viewer->hasRole(RoleName::Root));
        $this->assertFalse($viewer->hasPermission('users.manage'));
        $this->assertFalse($viewer->hasPermission('payments.manage'));
    }

    public function test_malformed_identity_and_oversized_passwords_fail_validation(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $this->signIn($root);
        $this->postJson('/api/v1/users', [...$this->payload(), 'username' => ['invalid']])->assertUnprocessable();
        $password = str_repeat('GoodPassword!', 8);
        $this->postJson('/api/v1/users', [...$this->payload(), 'password' => $password, 'password_confirmation' => $password])->assertUnprocessable();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_root_cannot_supply_a_password_for_another_user(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $target = $this->staff('viewer', RoleName::Viewer);
        $this->signIn($root);
        $data = [...$this->payload(), 'password' => 'RootChosenPassword!', 'password_confirmation' => 'RootChosenPassword!'];
        $this->postJson('/api/v1/users', $data)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/v1/users/'.$target->id, $data)->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('FixturePassword!', $target->fresh()->password));
        $this->assertDatabaseCount('users', 2);
    }

    public function test_old_sessions_remain_invalid_after_an_account_is_reactivated(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $user = $this->staff('viewer', RoleName::Viewer);
        $oldVersion = $user->auth_version;
        $this->signIn($root);
        $this->postJson('/api/v1/users/'.$user->id.'/status', ['action' => 'block'])->assertOk();
        $this->postJson('/api/v1/users/'.$user->id.'/status', ['action' => 'activate'])->assertOk();
        $this->actingAs($user->fresh())->withSession(['staff_version' => $oldVersion])->getJson('/api/v1/auth/user')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['identity' => $user->username, 'password' => 'FixturePassword!'])->assertOk();
    }
}
