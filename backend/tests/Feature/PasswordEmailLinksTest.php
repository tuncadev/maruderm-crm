<?php

namespace Tests\Feature;

use App\CreateStaffUser;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PasswordSetupNotification;
use App\PasswordLinks;
use App\RoleName;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PasswordEmailLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'crm@example.test', 'app.url' => 'https://crm.example.test']);
        Notification::fake();
        $this->seed(RolePermissionSeeder::class);
    }

    private function staff(string $name = 'viewer', RoleName $role = RoleName::Viewer): User
    {
        return app(CreateStaffUser::class)->create(['username' => $name, 'email' => $name.'@example.test'], 'FixturePassword!', $role);
    }

    private function root(): User
    {
        $root = $this->staff('root', RoleName::Root);
        $this->actingAs($root)->withSession(['staff_version' => $root->auth_version]);

        return $root;
    }

    private function payload(): array
    {
        return ['name' => 'Invited user', 'username' => 'invited', 'email' => 'invited@example.test', 'locale' => 'uk', 'timezone' => 'Europe/Kyiv', 'team_ids' => [Team::where('slug', 'sales')->value('id')]];
    }

    private function link(User $user): array
    {
        $notification = Notification::sent($user, PasswordSetupNotification::class)->last();
        $url = $notification->resetUrl($user);
        $this->assertNull(parse_url($url, PHP_URL_QUERY));
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $data);

        return $data;
    }

    private function reset(array $link, string $password = 'NewPersonalPassword!'): TestResponse
    {
        return $this->postJson('/api/v1/password/reset', [...$link, 'password' => $password, 'password_confirmation' => $password]);
    }

    public function test_creation_invites_without_exposing_secrets_and_acceptance_activates_once(): void
    {
        $this->root();
        $response = $this->postJson('/api/v1/users', $this->payload())->assertCreated()->assertJsonPath('status', 'invited')->assertJsonPath('passwordSetupRequired', true)->assertJsonPath('passwordLink', 'sent')->assertJsonMissingPath('password')->assertJsonMissingPath('token');
        $user = User::findOrFail($response->json('id'));
        $link = $this->link($user);
        $this->assertStringNotContainsString($link['token'], $response->getContent());
        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotSame($link['token'], $stored);
        $this->assertTrue(Hash::check($link['token'], $stored));
        $this->postJson('/api/v1/users/'.$user->id.'/status', ['action' => 'activate'])->assertOk()->assertJsonPath('status', 'invited');
        $this->reset($link)->assertOk();
        $user->refresh();
        $this->assertSame('active', $user->status);
        $this->assertFalse($user->password_setup_required);
        $this->assertTrue(Hash::check('NewPersonalPassword!', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->reset($link)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['identity' => $user->email, 'password' => 'NewPersonalPassword!'])->assertOk();
    }

    public function test_resending_replaces_the_link_and_it_expires_at_exactly_twenty_four_hours(): void
    {
        $this->freezeSecond();
        $user = $this->staff();
        app(PasswordLinks::class)->send($user);
        $old = $this->link($user);
        $this->travel(61)->seconds();
        app(PasswordLinks::class)->send($user);
        $new = $this->link($user);
        $this->reset($old)->assertUnprocessable();
        $this->travel(24)->hours();
        $this->reset($new)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check('FixturePassword!', $user->fresh()->password));
    }

    public function test_link_works_just_before_expiry_and_invalidates_old_sessions(): void
    {
        $this->freezeSecond();
        $user = $this->staff();
        $old = $user->auth_version;
        app(PasswordLinks::class)->send($user);
        $link = $this->link($user);
        $this->travel(24 * 60 * 60 - 1)->seconds();
        $this->reset($link)->assertOk();
        $this->actingAs($user->fresh())->withSession(['staff_version' => $old])->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_disabled_blocked_and_removed_accounts_cannot_use_an_existing_link(): void
    {
        $this->root();
        foreach (['disable', 'block', 'remove'] as $action) {
            $user = $this->staff('person'.$action);
            app(PasswordLinks::class)->send($user);
            $link = $this->link($user);
            $this->postJson('/api/v1/users/'.$user->id.'/status', ['action' => $action])->assertOk();
            $this->reset($link)->assertUnprocessable();
            $this->assertTrue(Hash::check('FixturePassword!', User::withTrashed()->findOrFail($user->id)->password));
        }
    }

    public function test_forgot_is_generic_and_only_root_can_send_to_another_account(): void
    {
        $user = $this->staff();
        $this->postJson('/api/v1/password/email', ['identity' => $user->username])->assertOk()->assertExactJson(['code' => 'accepted']);
        $this->postJson('/api/v1/password/email', ['identity' => 'unknown@example.test'])->assertOk()->assertExactJson(['code' => 'accepted']);
        $this->postJson('/api/v1/users/'.$user->id.'/password-link')->assertUnauthorized();
        $this->actingAs($user)->withSession(['staff_version' => $user->auth_version]);
        $this->postJson('/api/v1/users/'.$user->id.'/password-link')->assertForbidden();
        $root = $this->root();
        $this->postJson('/api/v1/users/'.$root->id.'/password-link')->assertUnprocessable();
        $this->postJson('/api/v1/users/'.$user->id.'/password-link')->assertUnprocessable()->assertJsonValidationErrors('mail');
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/users/'.$user->id.'/password-link')->assertOk()->assertJsonPath('code', 'sent');
    }

    public function test_log_mailer_is_rejected_before_creating_an_account_or_token(): void
    {
        $this->root();
        config(['mail.default' => 'log']);
        $this->postJson('/api/v1/users', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('mail');
        $this->postJson('/api/v1/password/email', ['identity' => 'root'])->assertUnprocessable();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_delivery_failure_preserves_invitation_and_revokes_unsent_token(): void
    {
        $this->root();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('Delivery failed'));
        $this->postJson('/api/v1/users', $this->payload())->assertCreated()->assertJsonPath('status', 'invited')->assertJsonPath('passwordLink', 'failed');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_email_is_localized_and_root_can_recover_without_creating_another_root(): void
    {
        $root = $this->root();
        foreach (['uk', 'ru', 'en', 'tr'] as $locale) {
            $root->locale = $locale;
            $message = (new PasswordSetupNotification(str_repeat('a', 64)))->toMail($root);
            $this->assertSame(__('password_setup.subject', [], $locale), $message->subject);
            $html = view($message->view['html'], $message->viewData)->render();
            $this->assertStringContainsString('style="', $html);
            $this->assertStringNotContainsString('class="', $html);
            $this->assertStringContainsString('lang="'.$locale.'"', $html);
            $this->assertStringContainsString(e(__('password_setup.expiry', [], $locale)), $html);
        }
        app(PasswordLinks::class)->send($root);
        $this->reset($this->link($root))->assertOk();
        $this->assertTrue($root->fresh()->isRootAccount());
        $this->assertDatabaseCount('root_accounts', 1);
    }
}
