@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')

{{-- Stat cards --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-admin-stat label="Total Users" :value="number_format($stats['total_users'])" />
    <x-admin-stat label="Active Accounts" :value="number_format($stats['active_accounts'])" />
    <x-admin-stat label="Transactions Today" :value="number_format($stats['transactions_today'])" />
    <x-admin-stat label="Total Balance" :value="'$' . number_format($stats['total_balance'], 2)" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

    {{-- Recent users --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex justify-between items-center">
            <h2 class="font-semibold text-gray-800">Recent Users</h2>
            <a href="{{ route('admin.users') }}" class="text-xs text-blue-600 hover:underline">View all →</a>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Joined</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($recentUsers as $user)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.users.show', $user) }}" class="font-medium text-gray-900 hover:text-blue-600">
                                {{ $user->name }}
                            </a>
                            <p class="text-gray-500 text-xs">{{ $user->email }}</p>
                        </td>
                        <td class="px-5 py-3">
                            @foreach ($user->roles as $role)
                                <span class="inline-block bg-blue-100 text-blue-700 text-xs font-medium px-2 py-0.5 rounded-full">
                                    {{ $role->name }}
                                </span>
                            @endforeach
                        </td>
                        <td class="px-5 py-3 text-gray-500 text-xs">
                            {{ $user->created_at->format('M j, Y') }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-5 py-4 text-center text-gray-400 text-sm">No users yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Recent transactions --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800">Recent Transactions</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">When</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($recentTransactions as $tx)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-900 truncate max-w-xs">{{ $tx->description }}</p>
                            <p class="text-xs text-gray-500">{{ $tx->account->user->name ?? '—' }}</p>
                        </td>
                        <td class="px-5 py-3 font-semibold {{ $tx->type === 'credit' ? 'text-green-600' : 'text-red-600' }}">
                            {{ $tx->type === 'credit' ? '+' : '−' }}${{ number_format($tx->amount, 2) }}
                        </td>
                        <td class="px-5 py-3 text-gray-500 text-xs">
                            {{ $tx->created_at->format('M j, g:i A') }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-5 py-4 text-center text-gray-400 text-sm">No transactions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
@endsection
