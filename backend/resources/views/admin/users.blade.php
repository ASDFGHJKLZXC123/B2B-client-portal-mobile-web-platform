@extends('layouts.admin')
@section('title', 'Users')

@section('content')

<div class="flex items-center justify-between mb-4">
    <p class="text-sm text-gray-500">Browse and manage all users.</p>

    {{-- Create User button — only admins see this --}}
    @can('create', App\Models\User::class)
        <button onclick="Livewire.dispatch('open-create-modal')"
                class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors">
            + Create User
        </button>
    @endcan
</div>

@can('create', App\Models\User::class)
    <livewire:admin.create-user-modal />
@endcan

<livewire:admin.user-table :roles="$roles" />

@endsection
