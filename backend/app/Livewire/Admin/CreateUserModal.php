<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class CreateUserModal extends Component
{
    use AuthorizesRequests;

    public bool   $open     = false;
    public string $name     = '';
    public string $email    = '';
    public string $password = '';
    public string $role     = 'manager';

    protected function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role'     => ['required', 'in:admin,manager'],
        ];
    }

    public function openModal(): void
    {
        $this->authorize('create', User::class);
        $this->reset(['name', 'email', 'password', 'role']);
        $this->role = 'manager';
        $this->open = true;
    }

    public function save(): void
    {
        $this->authorize('create', User::class);
        $this->validate();

        $user = User::create([
            'name'     => $this->name,
            'email'    => $this->email,
            'password' => $this->password,
        ]);
        $user->assignRole($this->role);

        AuditLog::write('user.created', $user, [], [
            'name'  => $user->name,
            'email' => $user->email,
            'role'  => $this->role,
        ]);

        $this->open = false;
        $this->dispatch('user-created');
        session()->flash('success', "User {$user->name} ({$this->role}) created successfully.");
    }

    public function render()
    {
        $roles = Role::whereIn('name', ['admin', 'manager'])->pluck('name');
        return view('livewire.admin.create-user-modal', compact('roles'));
    }
}
