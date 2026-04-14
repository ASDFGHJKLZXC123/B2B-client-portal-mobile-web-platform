<?php

namespace App\Livewire\Admin;

use App\Models\Account;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AccountTable extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $statusFilter = '';

    public function updatingSearch(): void       { $this->resetPage(); }
    public function updatingStatusFilter(): void { $this->resetPage(); }

    public function render()
    {
        $accounts = Account::query()
            ->with('user')
            ->when($this->search, function ($q) {
                $q->where('account_number', 'like', '%' . $this->search . '%')
                  ->orWhereHas('user', function ($q) {
                      $q->where('name',  'like', '%' . $this->search . '%')
                        ->orWhere('email', 'like', '%' . $this->search . '%');
                  });
            })
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))
            ->latest()
            ->paginate(15);

        return view('livewire.admin.account-table', compact('accounts'));
    }
}
