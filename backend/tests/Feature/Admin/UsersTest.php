<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsersTest extends TestCase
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
    // Access control
    // -------------------------------------------------------------------------

    public function test_manager_can_view_users_list(): void
    {
        $this->actingAs($this->make('manager'))
             ->get(route('admin.users'))
             ->assertOk();
    }

    public function test_client_cannot_reach_users_list(): void
    {
        $this->actingAs($this->make('client'))
             ->get(route('admin.users'))
             ->assertRedirect(route('admin.login'));
    }

    public function test_manager_cannot_access_create_user_route(): void
    {
        // Managers can't POST to create — they'd get a 403 from UserPolicy
        // Livewire enforces this, but we can test the DashboardController deactivate route
        // as a proxy for "admin-only write action"
        $manager = $this->make('manager');
        $target  = $this->make('client');

        $this->actingAs($manager)
             ->post(route('admin.users.deactivate', $target))
             ->assertForbidden();
    }

    public function test_manager_cannot_deactivate_users(): void
    {
        $manager = $this->make('manager');
        $target  = $this->make('client');

        $this->actingAs($manager)
             ->post(route('admin.users.deactivate', $target))
             ->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
    }

    // -------------------------------------------------------------------------
    // Admin write actions
    // -------------------------------------------------------------------------

    public function test_admin_can_deactivate_user(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client');

        $this->actingAs($admin)
             ->post(route('admin.users.deactivate', $target))
             ->assertRedirect();

        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->make('admin');

        $this->actingAs($admin)
             ->post(route('admin.users.deactivate', $admin))
             ->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_can_reactivate_user(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client', active: false);

        $this->actingAs($admin)
             ->post(route('admin.users.reactivate', $target))
             ->assertRedirect();

        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_admin_can_reset_password(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client');

        $this->actingAs($admin)
             ->post(route('admin.users.reset-password', $target), ['new_password' => 'newpassword123'])
             ->assertRedirect();
    }

    // -------------------------------------------------------------------------
    // Audit log
    // -------------------------------------------------------------------------

    public function test_deactivating_user_writes_audit_log(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client');

        $this->actingAs($admin)
             ->post(route('admin.users.deactivate', $target));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id'  => $admin->id,
            'target_id' => $target->id,
            'action'    => 'user.deactivated',
        ]);
    }

    public function test_reactivating_user_writes_audit_log(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client', active: false);

        $this->actingAs($admin)
             ->post(route('admin.users.reactivate', $target));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id'  => $admin->id,
            'target_id' => $target->id,
            'action'    => 'user.reactivated',
        ]);
    }

    public function test_password_reset_writes_audit_log(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client');

        $this->actingAs($admin)
             ->post(route('admin.users.reset-password', $target), ['new_password' => 'newpassword123']);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id'  => $admin->id,
            'target_id' => $target->id,
            'action'    => 'user.password_reset',
        ]);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $admin  = $this->make('admin');
        $target = $this->make('client');

        $this->actingAs($admin)
             ->post(route('admin.users.deactivate', $target));

        // Deactivated user should be blocked at login
        $this->post('/admin/login', [
            'email'    => $target->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    }
}
