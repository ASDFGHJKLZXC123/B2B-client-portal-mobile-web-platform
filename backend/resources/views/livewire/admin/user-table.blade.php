<div>
    {{-- Filters row --}}
    <div class="flex flex-wrap gap-3 mb-4">
        <input
            wire:model.live.debounce.300ms="search"
            type="search"
            placeholder="Search by name or email…"
            class="flex-1 min-w-48 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
        >
        <select wire:model.live="roleFilter"
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">All roles</option>
            @foreach ($roles as $role)
                <option value="{{ $role }}">{{ ucfirst($role) }}</option>
            @endforeach
        </select>
    </div>

    <div wire:loading.delay class="text-xs text-gray-400 mb-2">Updating…</div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th wire:click="sort('name')"
                        class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer select-none hover:text-gray-700">
                        Name {{ $sortBy === 'name' ? ($sortDir === 'asc' ? '↑' : '↓') : '' }}
                    </th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Account</th>
                    <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                    <th wire:click="sort('created_at')"
                        class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider cursor-pointer select-none hover:text-gray-700">
                        Joined {{ $sortBy === 'created_at' ? ($sortDir === 'asc' ? '↑' : '↓') : '' }}
                    </th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($users as $user)
                    <tr class="hover:bg-gray-50 {{ !$user->is_active ? 'opacity-60' : '' }}">
                        <td class="px-5 py-3">
                            <p class="font-medium text-gray-900">{{ $user->name }}</p>
                            <p class="text-xs text-gray-500">{{ $user->email }}</p>
                        </td>
                        <td class="px-5 py-3">
                            @foreach ($user->roles as $role)
                                <span class="inline-block bg-blue-100 text-blue-700 text-xs font-medium px-2 py-0.5 rounded-full">{{ $role->name }}</span>
                            @endforeach
                        </td>
                        <td class="px-5 py-3">
                            <span class="text-xs font-semibold {{ $user->is_active ? 'text-green-600' : 'text-red-500' }}">
                                {{ $user->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-gray-600">{{ $user->account?->account_number ?? '—' }}</td>
                        <td class="px-5 py-3 text-right font-semibold text-gray-900">
                            {{ $user->account ? '$' . number_format($user->account->balance, 2) : '—' }}
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500">{{ $user->created_at->format('M j, Y') }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.users.show', $user) }}"
                                   class="text-xs text-blue-600 hover:underline font-medium">View</a>

                                @can('deactivate', $user)
                                    @if ($user->is_active)
                                        <button
                                            wire:click="deactivate({{ $user->id }})"
                                            wire:confirm="Deactivate {{ $user->name }}? They will lose all access immediately."
                                            class="text-xs text-red-500 hover:text-red-700 font-medium">
                                            Deactivate
                                        </button>
                                    @else
                                        <button
                                            wire:click="reactivate({{ $user->id }})"
                                            wire:confirm="Reactivate {{ $user->name }}?"
                                            class="text-xs text-green-600 hover:text-green-800 font-medium">
                                            Reactivate
                                        </button>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-8 text-center text-gray-400">
                            No users found{{ $search ? ' matching "' . e($search) . '"' : '' }}{{ $roleFilter ? ' with role "' . e($roleFilter) . '"' : '' }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if ($users->hasPages())
            <div class="px-5 py-3 border-t border-gray-100">{{ $users->links() }}</div>
        @endif
    </div>
</div>
