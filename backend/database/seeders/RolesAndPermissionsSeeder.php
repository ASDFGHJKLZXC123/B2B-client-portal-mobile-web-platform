<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles/permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Permissions
        $permissions = [
            'view accounts',
            'manage accounts',
            'view documents',
            'manage documents',
            'view reports',
            'manage users',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // Roles
        $client = Role::firstOrCreate(['name' => 'client']);
        $client->syncPermissions(['view accounts', 'view documents']);

        $manager = Role::firstOrCreate(['name' => 'manager']);
        $manager->syncPermissions(['view accounts', 'manage accounts', 'view documents', 'manage documents', 'view reports']);

        $admin = Role::firstOrCreate(['name' => 'admin']);
        $admin->syncPermissions(Permission::all());

        // Seed a test user per role (dev only)
        $this->createUser('Admin User', 'admin@example.com', 'admin');
        $this->createUser('Manager User', 'manager@example.com', 'manager');
        $this->createUser('Client User', 'client@example.com', 'client');
    }

    private function createUser(string $name, string $email, string $role): void
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => bcrypt('password')]
        );
        $user->syncRoles([$role]);
    }
}
