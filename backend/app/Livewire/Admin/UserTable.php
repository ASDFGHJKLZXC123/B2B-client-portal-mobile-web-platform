<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Spatie\Permission\Models\Role;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class UserTable extends Component
{
    use WithPagination;
    use AuthorizesRequests;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'role')]
    public string $roleFilter = '';

    public string $sortBy  = 'created_at';
    public string $sortDir = 'desc';

    public function updatingSearch(): void    { $this->resetPage(); }
    public function updatingRoleFilter(): void { $this->resetPage(); }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy  = $column;
            $this->sortDir = 'asc';
        }
    }

    public function deactivate(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('deactivate', $user);

        $user->update(['is_active' => false]);

        AuditLog::write('user.deactivated', $user,
            ['is_active' => true],
            ['is_active' => false],
        );

        session()->flash('success', "{$user->name} has been deactivated.");
    }

    public function reactivate(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('deactivate', $user);

        $user->update(['is_active' => true]);

        AuditLog::write('user.reactivated', $user,
            ['is_active' => false],
            ['is_active' => true],
        );

        session()->flash('success', "{$user->name} has been reactivated.");
    }

    // Refresh after a new user is created by the modal
    #[On('user-created')]
    public function refresh(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $users = User::query()
            ->with(['roles', 'account'])
            ->when($this->search, function ($q) {
                $q->where(function ($q) {
                    $q->where('name',  'like', '%' . $this->search . '%')
                      ->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->roleFilter, function ($q) {
                $q->whereHas('roles', fn ($q) => $q->where('name', $this->roleFilter));
            })
            ->orderBy($this->sortBy, $this->sortDir)
            ->paginate(15);

        $roles = Role::orderBy('name')->pluck('name');

        return view('livewire.admin.user-table', compact('users', 'roles'));
    }
}
