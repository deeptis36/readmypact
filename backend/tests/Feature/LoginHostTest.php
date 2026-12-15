<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginHostTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'http://admin.readmypact.local';

    private const FRONTEND = 'http://readmypact.local';

    public function test_login_forms_reject_the_other_sites_origin(): void
    {
        $this->withHeader('Origin', self::FRONTEND)->post(self::ADMIN.'/login')->assertForbidden();
        $this->withHeader('Origin', self::ADMIN)->postJson(self::FRONTEND.'/api/v1/auth/login')->assertForbidden();
        $this->withHeader('Origin', 'http://localhost:5173')->postJson(self::FRONTEND.'/api/v1/auth/login')->assertForbidden();
        $this->assertGuest('web');
        $this->assertGuest('member');
    }

    public function test_only_the_configured_login_addresses_are_available(): void
    {
        $this->get(self::ADMIN.':8080/login')->assertRedirect(self::ADMIN.'/login');
        $this->post(self::ADMIN.':8080/login')->assertNotFound();
        $this->getJson(self::FRONTEND.':5173/api/v1/auth/session')->assertNotFound();
        $this->get(self::ADMIN.'/')->assertRedirect(self::ADMIN.'/login');
    }

    public function test_admin_routes_are_unavailable_on_other_hosts(): void
    {
        $this->withoutVite()->get(self::ADMIN.'/login')->assertOk();
        $admin = User::factory()->create(['role' => 'superuser']);
        foreach ([self::FRONTEND, 'http://localhost', 'http://admin.readmypack.local'] as $host) {
            $this->get($host.'/login')->assertNotFound();
            $this->post($host.'/login', ['email' => $admin->email, 'password' => 'password'])->assertNotFound();
            $this->assertGuest('web');
            $this->getJson($host.'/api/v1/users')->assertNotFound();
        }
        $this->actingAs($admin)->get(self::FRONTEND.'/users')->assertNotFound();
    }

    public function test_member_routes_are_unavailable_on_admin_and_unknown_hosts(): void
    {
        foreach ([self::ADMIN, 'http://localhost'] as $host) {
            foreach (['session', 'google', 'google/callback'] as $path) {
                $this->getJson($host.'/api/v1/auth/'.$path)->assertNotFound();
            }
            foreach (['login', 'register', 'logout'] as $path) {
                $this->postJson($host.'/api/v1/auth/'.$path)->assertNotFound();
            }
        }
        $this->getJson(self::FRONTEND.'/api/v1/auth/session')->assertOk()->assertCookie('readmypact_member');
    }

    public function test_both_staff_roles_must_use_admin_login(): void
    {
        foreach (['admin', 'superuser'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $credentials = ['email' => $user->email, 'password' => 'password'];
            $this->postJson(self::FRONTEND.'/api/v1/auth/login', $credentials)->assertUnprocessable();
            $this->assertGuest('member');
            $this->post(self::ADMIN.'/login', $credentials)->assertRedirect(self::ADMIN);
            $this->assertAuthenticatedAs($user, 'web');
            $this->post(self::ADMIN.'/logout')->assertRedirect(self::ADMIN.'/login');
        }
    }

    public function test_both_member_roles_must_use_frontend_login(): void
    {
        foreach (['individual', 'corporate'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $credentials = ['email' => $user->email, 'password' => 'password'];
            $this->post(self::ADMIN.'/login', $credentials)->assertSessionHasErrors('email');
            $this->assertGuest('web');
            $this->postJson(self::FRONTEND.'/api/v1/auth/login', $credentials)->assertOk()->assertJsonPath('user.role', $role);
            $this->assertAuthenticatedAs($user, 'member');
            $this->postJson(self::FRONTEND.'/api/v1/auth/logout')->assertOk();
        }
    }
}
