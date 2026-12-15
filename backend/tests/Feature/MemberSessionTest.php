<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberSessionTest extends TestCase
{
    use RefreshDatabase;

    private string $memberUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->memberUrl = config('services.frontend');
    }

    public function test_signup_and_login_are_isolated_from_admin_and_reject_privileged_roles(): void
    {
        $data = ['name' => 'Member', 'email' => 'Member@example.com', 'password' => 'secret-pass123',
            'password_confirmation' => 'secret-pass123', 'role' => 'superuser', 'is_superuser' => true];
        $this->getJson($this->memberUrl.'/api/v1/auth/session')->assertOk()->assertJsonStructure(['token', 'google', 'user'])->assertCookie('readmypact_member');
        $this->postJson($this->memberUrl.'/api/v1/auth/register', $data)->assertUnprocessable()->assertJsonValidationErrors('role');
        $data['role'] = 'individual';
        $this->postJson($this->memberUrl.'/api/v1/auth/register', $data)->assertOk()->assertJsonPath('user.role', 'individual')->assertJsonPath('user.email', 'member@example.com')
            ->assertJsonMissingPath('user.password');
        $member = User::sole();
        $this->assertSame('individual', $member->role->value);
        $this->assertAuthenticatedAs($member, 'member');
        $this->assertGuest('web');
        $this->getJson(config('app.url').'/api/v1/users')->assertUnauthorized();
        $this->postJson($this->memberUrl.'/api/v1/auth/logout')->assertOk()->assertJsonPath('user', null);
        $this->assertGuest('member');
        $data['email'] = 'MEMBER@example.com';
        $data['role'] = 'corporate';
        $this->postJson($this->memberUrl.'/api/v1/auth/register', $data)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson($this->memberUrl.'/api/v1/auth/login', ['password' => 'wrong'] + $data)->assertUnprocessable();
        $this->postJson($this->memberUrl.'/api/v1/auth/login', $data)->assertOk()->assertJsonPath('user.role', 'individual');
        $this->assertDatabaseCount('users', 1);
        $this->assertAuthenticatedAs($member, 'member');
    }

    public function test_invalid_registration_returns_422(): void
    {
        $this->postJson($this->memberUrl.'/api/v1/auth/register', ['email' => 'invalid', 'password' => 'abc'])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_only_superusers_can_assign_roles_to_others(): void
    {
        $admin = User::factory()->create(['role' => 'superuser']);
        $member = User::factory()->create();
        $path = "/api/v1/users/{$member->id}/role";
        $this->patchJson($path, ['role' => 'admin'])->assertUnauthorized();
        $this->actingAs($admin)->patchJson("/api/v1/users/{$admin->id}/role", ['role' => 'corporate'])->assertForbidden();
        $this->patchJson($path, ['role' => 'invalid'])->assertUnprocessable();
        $this->patchJson($path, ['role' => 'admin'])->assertNoContent();
        $this->actingAs($member->refresh())->getJson('/api/v1/users')->assertOk()->assertJsonPath('canManageRoles', false);
        $this->patchJson("/api/v1/users/{$admin->id}/role", ['role' => 'corporate'])->assertForbidden();
        $this->actingAs($admin)->patchJson($path, ['role' => 'corporate'])->assertNoContent();
        $this->actingAs($member->refresh())->getJson('/api/v1/users')->assertForbidden();
    }

    public function test_google_rejects_missing_configuration_and_invalid_state(): void
    {
        Http::preventStrayRequests();
        config(['services.google.client_id' => null]);
        $this->get($this->memberUrl.'/api/v1/auth/google')->assertServiceUnavailable();
        $this->configureGoogle();
        $this->getJson($this->memberUrl.'/api/v1/auth/google?role=admin')->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->get($this->memberUrl.'/api/v1/auth/google?role=corporate')->assertSessionHas('google_role', 'corporate')->assertRedirect();
        $this->get($this->memberUrl.'/api/v1/auth/google')->assertSessionHas('google_state')->assertRedirect();
        $this->get($this->memberUrl.'/api/v1/auth/google/callback?state=wrong&code=x')->assertRedirect(config('services.frontend').'/?auth=failed');
        $this->assertGuest('member');
    }

    public function test_verified_google_sign_in_creates_one_account_and_reuses_it(): void
    {
        $this->configureGoogle();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            'openidconnect.googleapis.com/*' => Http::response(['sub' => 'abc', 'email' => 'test@example.com', 'email_verified' => true]),
        ]);
        $this->withSession(['google_state' => 'state', 'google_role' => 'corporate'])->get($this->memberUrl.'/api/v1/auth/google/callback?state=state&code=x')
            ->assertRedirect(config('services.frontend').'/upload')->assertSessionMissing('google_state');
        $user = User::sole();
        $this->assertSame('corporate', $user->role->value);
        $this->assertAuthenticatedAs($user, 'member');
        $this->assertGuest('web');
        $this->assertTrue($user->hasVerifiedEmail());
        $this->postJson($this->memberUrl.'/api/v1/auth/logout')->assertOk();
        $this->withSession(['google_state' => 'state', 'google_role' => 'individual'])->get($this->memberUrl.'/api/v1/auth/google/callback?state=state&code=z')->assertRedirect(config('services.frontend').'/?auth=conflict');
        $this->assertGuest('member');
        $this->withSession(['google_state' => 'state'])->get($this->memberUrl.'/api/v1/auth/google/callback?state=state&code=y')->assertRedirect(config('services.frontend').'/upload');
        $this->assertAuthenticatedAs($user, 'member');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_cannot_claim_existing_accounts_or_sign_in_unverified_emails(): void
    {
        $this->configureGoogle();
        $existing = User::factory()->create();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            'openidconnect.googleapis.com/*' => Http::sequence()
                ->push(['sub' => 'abc', 'email' => $existing->email, 'email_verified' => true])
                ->push(['sub' => 'def', 'email' => 'another@example.com', 'email_verified' => false]),
        ]);
        foreach (['conflict', 'failed'] as $status) {
            $this->withSession(['google_state' => 'state', 'google_role' => 'corporate'])->get($this->memberUrl.'/api/v1/auth/google/callback?state=state&code=x')
                ->assertRedirect(config('services.frontend').'/?auth='.$status);
            $this->assertGuest('member');
        }
        $this->assertNull($existing->refresh()->google_id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_corporate_accounts_are_members_and_staff_cannot_log_in_as_members(): void
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $this->postJson($this->memberUrl.'/api/v1/auth/login', ['email' => $staff->email, 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest('member');
        $this->postJson($this->memberUrl.'/api/v1/auth/register', [
            'name' => 'Company', 'email' => 'firm@example.com', 'role' => 'corporate',
            'password' => 'secret-pass123', 'password_confirmation' => 'secret-pass123',
        ])->assertOk()->assertJsonPath('user.role', 'corporate');
        $member = User::where('email', 'firm@example.com')->firstOrFail();
        $this->assertFalse($member->can('access-admin'));
        $this->assertFalse($member->can('manage-roles'));
    }

    private function configureGoogle(): void
    {
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret', 'redirect' => 'http://localhost/callback']]);
    }
}
