@extends('layouts.admin')
@section('title', $account->account_number)

@section('content')

<div class="mb-4">
    <a href="{{ route('admin.accounts') }}" class="text-sm text-blue-600 hover:underline">← Back to Accounts</a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">

    {{-- Account details --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h2 class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">Account Number</h2>
        <p class="font-mono text-lg font-bold text-gray-900 mb-4">{{ $account->account_number }}</p>
        <dl class="space-y-3 text-sm">
            <div class="flex justify-between">
                <dt class="text-gray-500">Status</dt>
                <dd>
                    @php $sc = ['active'=>'bg-green-100 text-green-700','frozen'=>'bg-yellow-100 text-yellow-700','closed'=>'bg-red-100 text-red-700']; @endphp
                    <span class="inline-block {{ $sc[$account->status] ?? 'bg-gray-100' }} text-xs font-medium px-2 py-0.5 rounded-full">
                        {{ ucfirst($account->status) }}
                    </span>
                </dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Currency</dt>
                <dd class="font-medium">{{ $account->currency }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Opened</dt>
                <dd class="font-medium">{{ $account->created_at->format('M j, Y') }}</dd>
            </div>
        </dl>
    </div>

    {{-- Balance card --}}
    <div class="bg-blue-600 rounded-xl p-5 text-white flex flex-col justify-center">
        <p class="text-blue-200 text-sm mb-1">Current Balance</p>
        <p class="text-4xl font-extrabold">${{ number_format($account->balance, 2) }}</p>
    </div>

    {{-- Owner card --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <h3 class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-3">Account Owner</h3>
        @if ($account->user)
            <a href="{{ route('admin.users.show', $account->user) }}"
               class="flex items-center gap-3 group">
                <div class="w-10 h-10 rounded-full bg-gray-200 flex items-center justify-center text-gray-600 font-bold shrink-0">
                    {{ strtoupper(substr($account->user->name, 0, 1)) }}
                </div>
                <div>
                    <p class="font-medium text-gray-900 group-hover:text-blue-600 text-sm">{{ $account->user->name }}</p>
                    <p class="text-xs text-gray-500">{{ $account->user->email }}</p>
                </div>
            </a>
        @else
            <p class="text-sm text-gray-400">No owner linked.</p>
        @endif
    </div>
</div>

{{-- Transactions --}}
<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100">
        <h3 class="font-semibold text-gray-800">Transaction History</h3>
    </div>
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
                    <td class="px-5 py-3 text-xs text-gray-500">{{ $tx->created_at->format('M j, Y g:i A') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-6 text-center text-gray-400">No transactions found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
