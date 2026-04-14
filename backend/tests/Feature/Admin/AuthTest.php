<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function make(string $role, bool $active = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $user->assignRole($role);
        return $user;
    }

    // -------------------------------------------------------------------------
    // Login
    // -------------------------------------------------------------------------

    public function test_client_role_is_rejected_at_login(): void
    {
        $client = $this->make('client');

        $this->post('/admin/login', ['email' => $client->email, 'password' => 'password'])
             ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_manager_can_log_in(): void
    {
        $manager = $this->make('manager');

        $this->post('/admin/login', ['email' => $manager->email, 'password' => 'password'])
             ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($manager);
    }

    public function test_admin_can_log_in(): void
    {
        $admin = $this->make('admin');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
             ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $admin = $this->make('admin');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong-password'])
             ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $admin = $this->make('admin', active: false);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
             ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_rate_limiter_blocks_after_three_failed_attempts(): void
    {
        $admin = $this->make('admin');

        // Three failed attempts hit the limit
        for ($i = 0; $i < 3; $i++) {
            $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong']);
        }

        // Fourth attempt should be rate-limited (429)
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong'])
             ->assertStatus(429);
    }

    // -------------------------------------------------------------------------
    // Post-login / logout
    // -------------------------------------------------------------------------

    public function test_authenticated_manager_can_reach_dashboard(): void
    {
        $this->actingAs($this->make('manager'))
             ->get('/admin')
             ->assertOk();
    }

    public function test_unauthenticated_request_redirects_to_login(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_logout_invalidates_session(): void
    {
        $admin = $this->make('admin');

        $this->actingAs($admin)->post('/admin/logout');

        $this->assertGuest();
    }

    public function test_response_has_no_cache_headers(): void
    {
        $admin = $this->make('admin');

        $response = $this->actingAs($admin)->get('/admin');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
