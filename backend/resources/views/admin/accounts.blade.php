@extends('layouts.admin')
@section('title', 'Accounts')

@section('content')
    <p class="text-sm text-gray-500 mb-4">All client accounts with balance and status.</p>
    <livewire:admin.account-table />
@endsection
