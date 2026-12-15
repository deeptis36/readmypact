<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_an_authenticated_superuser(): void
    {
        $this->get('/profile')->assertRedirectToRoute('login');
        $this->patchJson('/api/v1/profile')->assertUnauthorized();
        $this->putJson('/api/v1/profile/password')->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->get('/profile')->assertForbidden();
        $this->patchJson('/api/v1/profile')->assertForbidden();
        $this->putJson('/api/v1/profile/password')->assertForbidden();
    }

    public function test_name_change_only_updates_the_signed_in_user(): void
    {
        $admin = User::factory()->create(['role' => 'superuser']);
        $other = User::factory()->create();
        $this->actingAs($admin)->withoutVite()->get('/profile')->assertOk();
        $this->patchJson('/api/v1/profile', ['id' => $other->id, 'name' => 'Updated Admin', 'is_superuser' => false])
            ->assertOk()->assertExactJson(['name' => 'Updated Admin']);
        $this->assertSame('Updated Admin', $admin->refresh()->name);
        $this->assertSame('superuser', $admin->role->value);
        $this->assertSame($other->name, $other->fresh()->name);
    }

    public function test_email_and_empty_names_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'superuser']);
        $this->actingAs($admin)->patchJson('/api/v1/profile', ['name' => ' ', 'email' => 'new@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'name']);
        $this->assertSame($admin->email, $admin->fresh()->email);
    }

    public function test_password_change_requires_the_current_password_and_matching_new_password(): void
    {
        $admin = User::factory()->create(['role' => 'superuser']);
        $this->actingAs($admin);
        $input = ['current_password' => 'password', 'password' => 'a-new-test-password', 'password_confirmation' => 'a-new-test-password'];
        foreach ([
            'current_password' => 'wrong',
            'password_confirmation' => 'mismatch',
            'password' => 'short',
            'email' => 'other@example.com',
        ] as $key => $value) {
            $this->putJson('/api/v1/profile/password', [$key => $value] + $input)
                ->assertUnprocessable()->assertJsonValidationErrors($key === 'password_confirmation' ? 'password' : $key);
        }
        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
        $this->putJson('/api/v1/profile/password', $input)->assertNoContent();
        $this->assertTrue(Hash::check($input['password'], $admin->fresh()->password));
        $this->getJson('/api/v1/overview')->assertOk();
    }
}
