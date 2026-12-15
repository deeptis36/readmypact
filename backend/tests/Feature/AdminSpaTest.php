<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSpaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/', '/status', '/users'] as $path) {
            $this->get($path)->assertRedirectToRoute('login');
        }
    }

    public function test_superuser_can_sign_in_to_intended_page_and_sign_out(): void
    {
        $user = User::factory()->create(['role' => 'superuser']);
        $this->get('/status');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirectToRoute('admin.status');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->get('/')->assertRedirectToRoute('login');
    }

    public function test_regular_users_cannot_sign_in_or_access_admin_pages(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'is_superuser' => true])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get('/')->assertForbidden();
        $this->get('/status')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_invalid_passwords_are_rejected_and_repeated_attempts_are_throttled(): void
    {
        $user = User::factory()->create(['role' => 'superuser']);
        $credentials = ['email' => $user->email, 'password' => 'incorrect'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $credentials)->assertSessionHasErrors('email');
        }
        $this->post('/login', $credentials)->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_dashboard_and_status_page_load_the_admin_app_directly(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superuser']));
        foreach (['/', '/status', '/users'] as $path) {
            $this->withoutVite()->get($path)->assertOk()->assertSee('id="admin"', false);
        }
    }

    public function test_account_data_requires_a_superuser(): void
    {
        $paths = ['/api/v1/overview', '/api/v1/users'];
        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create());
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_overview_counts_users_and_limits_recent_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'superuser']);
        User::factory()->count(6)->create(['created_at' => now()->subDays(31)]);

        $this->actingAs($admin)->getJson('/api/v1/overview')
            ->assertOk()->assertJsonPath('total', 7)->assertJsonPath('superusers', 1)
            ->assertJsonPath('newUsers', 1)->assertJsonCount(5, 'recent')
            ->assertJsonPath('recent.0.id', $admin->id)
            ->assertJsonMissingPath('recent.0.password');
    }

    public function test_directory_supports_search_and_pagination(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superuser']));
        User::factory()->count(10)->create();
        $user = User::factory()->create(['email' => 'member@directory.test']);

        $this->getJson('/api/v1/users?page=2')->assertOk()
            ->assertJsonCount(2, 'users')->assertJsonPath('lastPage', 2);
        $this->getJson('/api/v1/users?search=directory.test')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('users.0.id', $user->id)
            ->assertJsonMissingPath('users.0.password')->assertJsonMissingPath('users.0.remember_token');
        $this->getJson('/api/v1/users?page=0&search[]=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'search']);
    }

    public function test_unknown_api_routes_return_json_404(): void
    {
        $this->get('/api/missing')->assertNotFound()->assertJsonStructure(['message']);
    }
}
