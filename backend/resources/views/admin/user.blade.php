@extends('layouts.admin')
@section('title', $user->name)

@section('content')

<div class="mb-4">
    <a href="{{ route('admin.users') }}" class="text-sm text-blue-600 hover:underline">← Back to Users</a>
</div>

{{-- Top cards --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">

    {{-- Identity --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <div class="w-12 h-12 rounded-full bg-blue-600 flex items-center justify-center text-white text-xl font-bold mb-3">
            {{ strtoupper(substr($user->name, 0, 1)) }}
        </div>
        <h2 class="text-base font-bold text-gray-900">{{ $user->name }}</h2>
        <p class="text-sm text-gray-500 mb-3">{{ $user->email }}</p>

        <div class="flex flex-wrap gap-1 mb-3">
            @foreach ($user->roles as $role)
                <span class="bg-blue-100 text-blue-700 text-xs font-medium px-2 py-0.5 rounded-full">{{ $role->name }}</span>
            @endforeach
        </div>

        {{-- Active / Inactive badge --}}
        <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-full
            {{ $user->is_active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600' }}">
            {{ $user->is_active ? 'Active' : 'Deactivated' }}
        </span>

        <p class="text-xs text-gray-400 mt-3">Joined {{ $user->created_at->format('M j, Y') }}</p>
    </div>

    {{-- Account --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 lg:col-span-2">
        <h3 class="font-semibold text-gray-800 mb-4">Account</h3>
        @if ($user->account)
            <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Account Number</dt>
                    <dd class="font-mono font-medium text-gray-900 mt-1">{{ $user->account->account_number }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Status</dt>
                    <dd class="mt-1">
                        @php $sc = ['active'=>'bg-green-100 text-green-700','frozen'=>'bg-yellow-100 text-yellow-700','closed'=>'bg-red-100 text-red-700']; @endphp
                        <span class="inline-block {{ $sc[$user->account->status] ?? 'bg-gray-100' }} text-xs font-medium px-2 py-0.5 rounded-full">
                            {{ ucfirst($user->account->status) }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Balance</dt>
                    <dd class="text-2xl font-bold text-gray-900 mt-1">${{ number_format($user->account->balance, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Currency</dt>
                    <dd class="font-medium text-gray-900 mt-1">{{ $user->account->currency }}</dd>
                </div>
                @if ($user->account->external_id)
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Provider ID</dt>
                    <dd class="font-mono text-xs text-gray-600 mt-1">{{ $user->account->external_id }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500 text-xs uppercase tracking-wide">Last Synced</dt>
                    <dd class="text-xs text-gray-600 mt-1">
                        @if ($user->account->last_synced_at)
                            {{ $user->account->last_synced_at->format('M j, Y g:i A') }}
                            <span class="text-gray-400">({{ $user->account->last_synced_at->diffForHumans() }})</span>
                        @else
                            <span class="text-gray-400">Never synced</span>
                        @endif
                    </dd>
                </div>
                @endif
            </dl>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <a href="{{ route('admin.accounts.show', $user->account) }}"
                   class="text-xs text-blue-600 hover:underline">View full account →</a>

                @can('update', $user)
                    @if ($user->account->external_id)
                        <form method="POST" action="{{ route('admin.users.sync', $user) }}">
                            @csrf
                            <button type="submit"
                                    class="px-3 py-1.5 bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-xs font-medium rounded-lg transition-colors">
                                Sync Now
                            </button>
                        </form>
                    @endif
                @endcan
            </div>
        @else
            <p class="text-sm text-gray-400">No account linked to this user.</p>
        @endif
    </div>
</div>

{{-- Admin write actions --}}
@can('deactivate', $user)
<div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
    <h3 class="font-semibold text-gray-800 mb-4">Admin Actions</h3>
    <div class="flex flex-wrap gap-3">

        {{-- Deactivate / Reactivate --}}
        @if ($user->is_active)
            <form method="POST" action="{{ route('admin.users.deactivate', $user) }}"
                  onsubmit="return confirm('Deactivate {{ addslashes($user->name) }}? They will lose all access immediately.')">
                @csrf
                <button type="submit"
                        class="px-4 py-2 bg-red-50 border border-red-200 text-red-700 hover:bg-red-100 text-sm font-medium rounded-lg transition-colors">
                    Deactivate Account
                </button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.users.reactivate', $user) }}"
                  onsubmit="return confirm('Reactivate {{ addslashes($user->name) }}?')">
                @csrf
                <button type="submit"
                        class="px-4 py-2 bg-green-50 border border-green-200 text-green-700 hover:bg-green-100 text-sm font-medium rounded-lg transition-colors">
                    Reactivate Account
                </button>
            </form>
        @endif

        {{-- Reset Password --}}
        @can('resetPassword', $user)
        <button onclick="document.getElementById('reset-pw-panel').classList.toggle('hidden')"
                class="px-4 py-2 bg-yellow-50 border border-yellow-200 text-yellow-700 hover:bg-yellow-100 text-sm font-medium rounded-lg transition-colors">
            Reset Password
        </button>
        @endcan
    </div>

    {{-- Reset password form (hidden by default) --}}
    @can('resetPassword', $user)
    <div id="reset-pw-panel" class="hidden mt-4 pt-4 border-t border-gray-100">
        <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
              onsubmit="return confirm('Set a new password for {{ addslashes($user->name) }}?')">
            @csrf
            <label class="block text-sm font-medium text-gray-700 mb-1">New Password (min 8 chars)</label>
            <div class="flex gap-2">
                <input type="password" name="new_password" minlength="8" required
                       class="border border-gray-300 rounded-lg px-3 py-2 text-sm w-64 focus:outline-none focus:ring-2 focus:ring-yellow-400">
                <button type="submit"
                        class="px-4 py-2 bg-yellow-500 hover:bg-yellow-600 text-white text-sm font-medium rounded-lg transition-colors">
                    Set Password
                </button>
            </div>
        </form>
    </div>
    @endcan
</div>
@endcan

{{-- Tabs: Transactions / Audit Log --}}
<div x-data="{ tab: 'transactions' }">
    <div class="flex gap-1 mb-0 border-b border-gray-200">
        <button @click="tab = 'transactions'"
                :class="tab === 'transactions' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-2 text-sm font-medium -mb-px">
            Transactions ({{ count($transactions) }})
        </button>
        <button @click="tab = 'audit'"
                :class="tab === 'audit' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-2 text-sm font-medium -mb-px">
            Activity Log ({{ count($auditLog) }})
        </button>
    </div>

    {{-- Transactions tab --}}
    <div x-show="tab === 'transactions'" class="bg-white rounded-b-xl rounded-tr-xl border border-t-0 border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                    <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                    <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance After</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($transactions as $tx)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-gray-900">{{ $tx->description }}</td>
                        <td class="px-5 py-3">
                            <span class="inline-block {{ $tx->type === 'credit' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }} text-xs font-medium px-2 py-0.5 rounded-full">
                                {{ ucfirst($tx->type) }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-right font-semibold {{ $tx->type === 'credit' ? 'text-green-600' : 'text-red-600' }}">
                            {{ $tx->type === 'credit' ? '+' : '−' }}${{ number_format($tx->amount, 2) }}
                        </td>
                        <td class="px-5 py-3 text-right text-gray-600">${{ number_format($tx->balance_after, 2) }}</td>
                        <td class="px-5 py-3 text-gray-500 text-xs">{{ $tx->created_at->format('M j, Y g:i A') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">No transactions found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Audit log tab --}}
    <div x-show="tab === 'audit'" class="bg-white rounded-b-xl rounded-tr-xl border border-t-0 border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Performed By</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Details</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">IP</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">When</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($auditLog as $entry)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-mono text-xs text-gray-700">{{ $entry->action }}</td>
                        <td class="px-5 py-3 text-gray-900">{{ $entry->actor->name ?? '—' }}</td>
                        <td class="px-5 py-3 text-xs text-gray-500 max-w-xs">
                            @if ($entry->new_values)
                                {{ collect($entry->new_values)->map(fn($v, $k) => "$k: $v")->implode(', ') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs font-mono text-gray-400">{{ $entry->ip_address ?? '—' }}</td>
                        <td class="px-5 py-3 text-xs text-gray-500">{{ $entry->created_at->format('M j, Y g:i A') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">No activity recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
