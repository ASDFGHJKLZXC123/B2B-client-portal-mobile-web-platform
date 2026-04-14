<div>
    <div class="flex flex-wrap gap-3 mb-4">
        <input
            wire:model.live.debounce.300ms="search"
            type="search"
            placeholder="Search by account number, name, or email…"
            class="flex-1 min-w-64 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
        >
        <select wire:model.live="statusFilter"
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="frozen">Frozen</option>
            <option value="closed">Closed</option>
        </select>
    </div>

    <div wire:loading.delay class="text-xs text-gray-400 mb-2">Updating…</div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Account #</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Owner</th>
                    <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Opened</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($accounts as $account)
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 font-mono text-sm text-gray-900">{{ $account->account_number }}</td>
                        <td class="px-5 py-3">
                            @if ($account->user)
                                <a href="{{ route('admin.users.show', $account->user) }}" class="hover:text-blue-600">
                                    <p class="font-medium text-gray-900">{{ $account->user->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $account->user->email }}</p>
                                </a>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right font-semibold text-gray-900">
                            ${{ number_format($account->balance, 2) }}
                        </td>
                        <td class="px-5 py-3">
                            @php $sc = ['active'=>'bg-green-100 text-green-700','frozen'=>'bg-yellow-100 text-yellow-700','closed'=>'bg-red-100 text-red-700']; @endphp
                            <span class="inline-block {{ $sc[$account->status] ?? 'bg-gray-100' }} text-xs font-medium px-2 py-0.5 rounded-full">
                                {{ ucfirst($account->status) }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500">{{ $account->created_at->format('M j, Y') }}</td>
                        <td class="px-5 py-3 text-right">
                            <a href="{{ route('admin.accounts.show', $account) }}"
                               class="text-xs text-blue-600 hover:underline font-medium">View →</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-8 text-center text-gray-400">
                            No accounts found{{ $search ? ' matching "' . e($search) . '"' : '' }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if ($accounts->hasPages())
            <div class="px-5 py-3 border-t border-gray-100">{{ $accounts->links() }}</div>
        @endif
    </div>
</div>
