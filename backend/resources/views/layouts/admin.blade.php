<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') — B2B Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    @livewireStyles
</head>
<body class="bg-gray-100 antialiased">

<div class="flex min-h-screen">

    {{-- Sidebar --}}
    <aside class="w-56 bg-gray-900 text-white flex flex-col shrink-0">
        <div class="px-4 py-4 border-b border-gray-700">
            <span class="text-base font-bold tracking-tight">B2B Admin</span>
            <p class="text-xs text-gray-400 mt-0.5">
                {{ implode(', ', auth()->user()->getRoleNames()->toArray()) }}
            </p>
        </div>

        <nav class="flex-1 px-2 py-4 space-y-0.5 text-sm">
            @php
                $link = fn(string $route, string $label, string $match) =>
                    '<a href="' . route($route) . '" class="flex items-center px-3 py-2 rounded-md ' .
                    (request()->routeIs($match) ? 'bg-blue-600 text-white' : 'text-gray-300 hover:bg-gray-700 hover:text-white') .
                    '">' . e($label) . '</a>';
            @endphp
            {!! $link('admin.dashboard', 'Dashboard',  'admin.dashboard') !!}
            {!! $link('admin.users',     'Users',       'admin.users*') !!}
            {!! $link('admin.accounts',  'Accounts',    'admin.accounts*') !!}
            {!! $link('admin.reports',   'Reports',     'admin.reports*') !!}
            {!! $link('admin.sync',      'Sync Status', 'admin.sync') !!}
        </nav>

        <div class="px-2 py-4 border-t border-gray-700 space-y-1">
            <p class="text-xs text-gray-400 px-3 truncate">{{ auth()->user()->email }}</p>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit"
                        class="w-full text-left px-3 py-2 text-sm text-gray-300 hover:bg-gray-700 hover:text-white rounded-md">
                    Sign Out
                </button>
            </form>
        </div>
    </aside>

    {{-- Main content --}}
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <header class="bg-white border-b border-gray-200 px-6 py-3 shrink-0">
            <h1 class="text-lg font-semibold text-gray-800">@yield('title', 'Dashboard')</h1>
        </header>

        <main class="flex-1 p-6 overflow-auto">

            {{-- Flash messages --}}
            @if (session('success'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                     class="mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700 flex justify-between items-center">
                    <span>{{ session('success') }}</span>
                    <button @click="show = false" class="ml-4 text-green-500 hover:text-green-700 font-bold">×</button>
                </div>
            @endif
            @if (session('error'))
                <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            @yield('content')
        </main>
    </div>

</div>

@livewireScripts
</body>
</html>
