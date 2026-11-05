<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\CollaborationTask;
use App\Models\User;
use App\RoleName;
use App\WooCommerceOrders;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class TaskCollaborationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string $name, RoleName $role = RoleName::SalesAgent): User
    {
        return app(CreateStaffUser::class)->create(['username' => $name, 'name' => ucfirst($name), 'email' => $name.'@example.test'], 'FixturePassword!', $role);
    }

    private function login(User $user): static
    {
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);

        return $this;
    }

    private function draft(User $assignee): array
    {
        return ['request_key' => (string) Str::uuid(), 'title' => 'Private task', 'description' => 'Private discussion',
            'assignee_id' => $assignee->id, 'priority' => 'high', 'subject' => 'delivery', 'due' => '2026-11-10'];
    }

    public function test_real_tasks_persist_and_only_participants_and_administrators_can_read_or_modify_them(): void
    {
        $creator = $this->staff('creator');
        $assignee = $this->staff('assignee', RoleName::WarehouseOperator);
        $stranger = $this->staff('stranger', RoleName::Viewer);
        $admin = $this->staff('administrator', RoleName::Administrator);
        $root = $this->staff('rootuser', RoleName::Root);
        $this->getJson('/api/v1/tasks')->assertUnauthorized();
        $data = $this->login($creator)->postJson('/api/v1/tasks', [...$this->draft($assignee), 'creator_id' => $stranger->id, 'actor_id' => $stranger->id, 'state' => 'done'])->assertCreated()
            ->assertJsonPath('version', 1)->assertJsonPath('creator', (string) $creator->id)->assertJsonPath('state', 'todo')->assertHeader('Cache-Control', 'no-store, private')->json();
        $id = $data['id'];
        $this->assertDatabaseHas('collaboration_tasks', ['id' => $id, 'assignee_id' => $assignee->id, 'title' => 'Private task']);
        $this->login($assignee)->getJson('/api/v1/tasks/'.$id)->assertOk();
        $this->login($stranger)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'tasks');
        $this->getJson('/api/v1/tasks/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/tasks/'.$id, ['version' => 1, 'state' => 'done'])->assertNotFound();
        $this->putJson('/api/v1/tasks/'.$id.'/follow', ['version' => 1, 'following' => true])->assertNotFound();
        $this->postJson('/api/v1/tasks/'.$id.'/comments', ['version' => 1, 'text' => '@stranger', 'request_key' => (string) Str::uuid()])->assertNotFound();
        foreach ([$admin, $root] as $viewer) {
            $this->login($viewer)->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(1, 'tasks');
            $this->getJson('/api/v1/tasks/'.$id)->assertOk();
        }
    }

    public function test_comments_resolve_real_mentions_server_side_and_grant_task_access_only(): void
    {
        $owner = $this->staff('owner');
        $target = $this->staff('teammate', RoleName::WarehouseOperator);
        $unmentioned = $this->staff('unmentioned');
        $task = $this->login($owner)->postJson('/api/v1/tasks', $this->draft($owner))->assertCreated()->json();
        $comment = ['version' => 1, 'text' => 'Please check this, @teammate. <script>unsafe()</script>', 'mentions' => [$unmentioned->id], 'actor_id' => $target->id, 'request_key' => (string) Str::uuid()];
        $result = $this->postJson('/api/v1/tasks/'.$task['id'].'/comments', $comment)->assertOk()
            ->assertJsonPath('events.1.actor', (string) $owner->id)->assertJsonPath('events.1.mentions', [(string) $target->id])->json();
        $this->postJson('/api/v1/tasks/'.$task['id'].'/comments', $comment)->assertOk()->assertJsonCount(2, 'events');
        $this->login($target)->getJson('/api/v1/tasks?scope=mentioned')->assertOk()->assertJsonCount(1, 'tasks');
        $this->getJson('/api/v1/tasks/'.$task['id'])->assertOk()->assertJsonPath('version', $result['version'])->assertJsonPath('mentionedMe', true);
        $this->getJson('/api/v1/orders')->assertForbidden();
        $this->login($unmentioned)->getJson('/api/v1/tasks/'.$task['id'])->assertNotFound();
    }

    public function test_handoffs_keep_old_assignee_following_and_reject_stale_updates(): void
    {
        $creator = $this->staff('creator');
        $old = $this->staff('oldassignee');
        $next = $this->staff('nextassignee');
        $task = $this->login($creator)->postJson('/api/v1/tasks', $this->draft($old))->assertCreated()->json();
        $this->login($old)->patchJson('/api/v1/tasks/'.$task['id'], ['version' => 1, 'assignee_id' => $next->id, 'handoff_note' => 'Please finish packing.'])
            ->assertOk()->assertJsonPath('assignee', (string) $next->id)->assertJsonPath('events.1.kind', 'handedEvent')
            ->assertJsonPath('events.1.text', 'Please finish packing.');
        $this->getJson('/api/v1/tasks?scope=following')->assertOk()->assertJsonCount(1, 'tasks');
        $this->login($next)->patchJson('/api/v1/tasks/'.$task['id'], ['version' => 1, 'state' => 'done'])->assertConflict();
        $this->patchJson('/api/v1/tasks/'.$task['id'], ['version' => 2, 'state' => 'done'])->assertOk()->assertJsonPath('state', 'done');
        $this->login($old)->putJson('/api/v1/tasks/'.$task['id'].'/follow', ['version' => 3, 'following' => false])->assertOk();
        $this->getJson('/api/v1/tasks/'.$task['id'])->assertNotFound();
    }

    public function test_unavailable_accounts_cannot_receive_tasks_and_directory_exposes_only_minimal_identities(): void
    {
        $owner = $this->staff('owner');
        $disabled = $this->staff('disabled');
        $disabled->forceFill(['status' => 'disabled'])->save();
        $invited = $this->staff('invited');
        $invited->forceFill(['password_setup_required' => true])->save();
        $removed = $this->staff('removed');
        $removed->delete();
        $unteamed = $this->staff('unteamed');
        $unteamed->teams()->detach();
        $this->login($owner)->getJson('/api/v1/task-people')->assertOk()->assertJsonCount(1)->assertJsonPath('0.username', 'owner')
            ->assertJsonMissingPath('0.email')->assertJsonMissingPath('0.phone')->assertJsonMissingPath('0.password')->assertJsonMissingPath('0.teams');
        foreach ([$disabled, $invited, $removed, $unteamed] as $user) {
            $this->postJson('/api/v1/tasks', $this->draft($user))->assertUnprocessable();
        }
        $task = $this->postJson('/api/v1/tasks', $this->draft($owner))->assertCreated()->json();
        $this->patchJson('/api/v1/tasks/'.$task['id'], ['version' => 1, 'assignee_id' => $disabled->id])->assertUnprocessable();
        $this->assertDatabaseCount('collaboration_events', 1);
        $owner->forceFill(['status' => 'disabled'])->save();
        $this->getJson('/api/v1/tasks')->assertUnauthorized();
    }

    public function test_creation_is_idempotent_and_task_filters_are_applied_before_pagination(): void
    {
        $owner = $this->staff('owner');
        $peer = $this->staff('peer');
        $draft = $this->draft($peer);
        $one = $this->login($owner)->postJson('/api/v1/tasks', $draft)->assertCreated()->json('id');
        $this->postJson('/api/v1/tasks', $draft)->assertCreated()->assertJsonPath('id', $one);
        $this->assertDatabaseCount('collaboration_tasks', 1);
        $this->assertDatabaseCount('collaboration_events', 1);
        $this->postJson('/api/v1/tasks', [...$this->draft($owner), 'title' => 'Second work item'])->assertCreated();
        $this->getJson('/api/v1/tasks?scope=assigned')->assertOk()->assertJsonCount(2, 'tasks');
        $this->getJson('/api/v1/tasks?scope=mine')->assertOk()->assertJsonCount(1, 'tasks');
        $this->getJson('/api/v1/tasks?search=Second')->assertOk()->assertJsonCount(1, 'tasks');
        $this->getJson('/api/v1/tasks?assignee_id='.$peer->id)->assertOk()->assertJsonPath('tasks.0.id', $one);
    }

    public function test_order_references_are_verified_and_never_expand_specialist_order_access(): void
    {
        $admin = $this->staff('administrator', RoleName::Administrator);
        $specialist = $this->staff('warehouse', RoleName::WarehouseOperator);
        $this->mock(WooCommerceOrders::class, fn ($mock) => $mock->shouldReceive('find')->once()->with(42)->andReturn(['number' => 'STORE-42']));
        $draft = [...$this->draft($specialist), 'order' => ['source' => 'woocommerce', 'id' => '42']];
        $task = $this->login($admin)->postJson('/api/v1/tasks', $draft)->assertCreated()->assertJsonPath('order.number', 'STORE-42')->json();
        $this->getJson('/api/v1/tasks?search=STORE-42')->assertOk()->assertJsonCount(1, 'tasks');
        $this->login($specialist)->getJson('/api/v1/tasks?search=STORE-42')->assertOk()->assertJsonCount(0, 'tasks');
        $this->getJson('/api/v1/tasks/'.$task['id'])->assertOk()->assertJsonPath('order', null)->assertJsonPath('related', '')->assertJsonPath('hasOrder', true);
        $this->postJson('/api/v1/tasks', [...$draft, 'request_key' => (string) Str::uuid()])->assertForbidden();
        $this->getJson('/api/v1/orders')->assertForbidden();
    }

    public function test_activity_history_pagination_retains_old_comments_without_exposing_other_tasks(): void
    {
        $owner = $this->staff('owner');
        $task = $this->login($owner)->postJson('/api/v1/tasks', $this->draft($owner))->assertCreated()->json();
        $model = CollaborationTask::findOrFail($task['id']);
        for ($i = 0; $i < 55; $i++) {
            $model->events()->create(['actor_id' => $owner->id, 'kind' => 'commentedEvent', 'payload' => ['text' => 'History '.$i]]);
        }
        $page = $this->getJson('/api/v1/tasks/'.$task['id'])->assertOk()->assertJsonCount(50, 'events')->assertJsonPath('hasEarlier', true)->json();
        $this->getJson('/api/v1/tasks/'.$task['id'].'?before='.$page['events'][0]['id'])->assertOk()->assertJsonCount(6, 'events')->assertJsonPath('hasEarlier', false);
    }

    public function test_writes_keep_csrf_protection_and_reject_invalid_fields(): void
    {
        $owner = $this->staff('owner');
        $this->login($owner)->postJson('/api/v1/tasks', [...$this->draft($owner), 'subject' => 'custom', 'custom_subject' => ''])->assertUnprocessable();
        $this->postJson('/api/v1/tasks', [...$this->draft($owner), 'title' => '   '])->assertUnprocessable();
        $middleware = Mockery::mock(PreventRequestForgery::class, [app(), app('encrypter')])->makePartial()->shouldAllowMockingProtectedMethods();
        $middleware->shouldReceive('runningUnitTests')->andReturn(false);
        app()->instance(PreventRequestForgery::class, $middleware);
        $this->postJson('/api/v1/tasks', $this->draft($owner))->assertStatus(419);
    }
}
