<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Team;
use App\Models\User;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAndRequestsTest extends TestCase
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

    private function data(User $user): array
    {
        return ['name' => 'Updated name', 'username' => $user->username, 'email' => $user->email, 'phone' => '+380123456789', 'locale' => 'tr', 'timezone' => 'Europe/Kyiv'];
    }

    public function test_profile_is_editable_but_login_changes_need_current_password_and_status_injection_is_rejected(): void
    {
        $user = $this->staff('viewer', RoleName::Viewer);
        $this->signIn($user);
        $data = $this->data($user);
        $this->putJson('/api/v1/profile', $data)->assertOk()->assertJsonPath('name', 'Updated name')->assertJsonPath('locale', 'tr');
        $this->putJson('/api/v1/profile', [...$data, 'email' => 'changed@example.test'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/v1/profile', [...$data, 'email' => 'changed@example.test', 'current_password' => 'FixturePassword!'])->assertOk();
        foreach (['status' => 'disabled', 'team_ids' => [1], 'auth_version' => 999, 'avatar_path' => '/etc/passwd'] as $key => $value) {
            $this->putJson('/api/v1/profile', [...$data, $key => $value])->assertUnprocessable();
        }
        $this->assertSame('active', $user->fresh()->status);
    }

    public function test_current_password_attempts_are_rate_limited(): void
    {
        $user = $this->staff('viewer', RoleName::Viewer);
        $this->signIn($user);
        $data = [...$this->data($user), 'email' => 'changed@example.test', 'current_password' => 'WrongPassword!'];
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->putJson('/api/v1/profile', $data)->assertUnprocessable();
        }
        $this->putJson('/api/v1/profile', $data)->assertStatus(429);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_avatars_are_reencoded_private_and_restricted_to_self_root_or_shared_team(): void
    {
        Storage::fake('local');
        $user = $this->staff('viewer', RoleName::Viewer);
        $other = $this->staff('sales', RoleName::SalesAgent);
        $this->signIn($user);
        $this->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->create('malicious.svg', 1, 'image/svg+xml')])->assertUnprocessable();
        $this->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('face.jpg', 800, 600)])->assertOk();
        $user->refresh();
        Storage::disk('local')->assertExists($user->avatar_path);
        $this->assertSame('private', Storage::disk('local')->getVisibility($user->avatar_path));
        $this->assertStringEndsWith('.png', $user->avatar_path);
        $image = getimagesize(Storage::disk('local')->path($user->avatar_path));
        $this->assertLessThanOrEqual(512, max($image[0], $image[1]));
        $this->get('/api/v1/users/'.$user->id.'/avatar')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->signIn($other);
        $this->getJson('/api/v1/users/'.$user->id.'/avatar')->assertNotFound();
        $root = $this->staff('root', RoleName::Root);
        $this->signIn($root);
        $this->get('/api/v1/users/'.$user->id.'/avatar')->assertOk();
        $this->signIn($user);
        $this->deleteJson('/api/v1/profile/avatar')->assertOk()->assertJsonPath('avatarUrl', null);
    }

    public function test_removal_requires_a_reason_is_deduplicated_and_only_root_can_approve(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $user = $this->staff('viewer', RoleName::Viewer);
        $this->signIn($user);
        $this->postJson('/api/v1/staff-requests', ['kind' => 'removal', 'reason' => ' '])->assertUnprocessable();
        $ticket = $this->postJson('/api/v1/staff-requests', ['kind' => 'removal', 'reason' => 'I no longer work for this store.'])->assertCreated()->json('id');
        $this->postJson('/api/v1/staff-requests', ['kind' => 'removal', 'reason' => 'I no longer work for this store.'])->assertUnprocessable();
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'approve'])->assertForbidden();
        $this->assertFalse($user->fresh()->trashed());
        $this->signIn($root);
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'approve'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->postJson('/api/v1/staff-requests', ['kind' => 'removal', 'reason' => 'Root must remain protected.'])->assertUnprocessable();
    }

    public function test_administrator_can_request_creation_but_cannot_create_or_approve_it(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $admin = $this->staff('admin', RoleName::Administrator);
        $this->signIn($admin);
        $payload = ['kind' => 'create_user', 'reason' => 'We need another sales agent.', 'name' => 'Requested agent', 'username' => 'requested', 'email' => 'requested@example.test', 'locale' => 'uk', 'timezone' => 'Europe/Kyiv', 'team_ids' => [Team::where('slug', 'sales')->value('id')]];
        $this->postJson('/api/v1/staff-requests', [...$payload, 'team_ids' => [Team::where('slug', 'product')->value('id')]])->assertUnprocessable();
        $ticket = $this->postJson('/api/v1/staff-requests', $payload)->assertCreated()->json('id');
        $this->assertDatabaseMissing('users', ['username' => 'requested']);
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'approve'])->assertForbidden();
        $this->getJson('/api/v1/staff-requests')->assertForbidden();
        $this->getJson('/api/v1/my-requests')->assertOk()->assertJsonCount(1);
        $this->signIn($root);
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'approve'])->assertOk();
        $this->assertDatabaseHas('users', ['username' => 'requested']);
        $created = User::where('username', 'requested')->firstOrFail();
        $this->assertSame('invited', $created->status);
        $this->assertTrue($created->password_setup_required);
        $this->assertTrue($created->teams()->where('slug', 'sales')->exists());
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'approve'])->assertUnprocessable();
    }

    public function test_root_request_directory_projects_requester_roles_without_private_profile_fields(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $admin = $this->staff('admin', RoleName::Administrator);
        $this->signIn($admin);
        $this->postJson('/api/v1/staff-requests', [
            'kind' => 'create_user', 'reason' => 'Another agent is needed.', 'name' => 'Proposed agent',
            'username' => 'proposed', 'email' => 'proposed@example.test', 'locale' => 'uk', 'timezone' => 'Europe/Kyiv',
            'team_ids' => [Team::where('slug', 'sales')->value('id')],
        ])->assertCreated();
        $this->signIn($root);
        $this->getJson('/api/v1/staff-requests')->assertOk()
            ->assertJsonPath('requests.0.requester.username', 'admin')
            ->assertJsonPath('requests.0.requester.roles', ['administrator'])
            ->assertJsonPath('requests.0.requestedRoles', ['sales_agent'])
            ->assertJsonMissingPath('requests.0.requester.teams')
            ->assertJsonMissingPath('requests.0.requester.password')
            ->assertJsonMissingPath('requests.0.requester.email');
    }

    public function test_regular_users_cannot_request_creation_and_rejection_preserves_the_target(): void
    {
        $root = $this->staff('root', RoleName::Root);
        $user = $this->staff('viewer', RoleName::Viewer);
        $this->signIn($user);
        $this->postJson('/api/v1/staff-requests', ['kind' => 'create_user', 'reason' => 'Please create another account.'])->assertForbidden();
        $ticket = $this->postJson('/api/v1/staff-requests', ['kind' => 'removal', 'reason' => 'I would like my account removed.'])->assertCreated()->json('id');
        $this->signIn($root);
        $this->postJson('/api/v1/staff-requests/'.$ticket.'/review', ['decision' => 'reject', 'review_note' => 'Please contact the team first.'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertFalse($user->fresh()->trashed());
    }
}
