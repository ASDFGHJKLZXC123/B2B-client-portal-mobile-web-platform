@extends('layouts.admin')
@section('title', 'Reports')

@section('content')

{{-- Generate report form --}}
@can('create', \App\Models\Report::class)
<div class="bg-white rounded-xl border border-gray-200 p-5 mb-6" x-data="{ type: 'daily_transactions' }">
    <h3 class="font-semibold text-gray-800 mb-4">Generate New Report</h3>
    <form method="POST" action="{{ route('admin.reports.generate') }}" class="flex flex-wrap items-end gap-4">
        @csrf

        <div>
            <label class="block text-xs font-medium text-gray-500 mb-1">Report Type</label>
            <select name="type" x-model="type"
                    class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="daily_transactions">Daily Transactions</option>
                <option value="monthly_summary">Monthly Account Summary</option>
            </select>
        </div>

        <div x-show="type === 'daily_transactions'">
            <label class="block text-xs font-medium text-gray-500 mb-1">Date</label>
            <input type="date" name="date" value="{{ now()->subDay()->format('Y-m-d') }}"
                   max="{{ now()->format('Y-m-d') }}"
                   class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <div x-show="type === 'monthly_summary'">
            <label class="block text-xs font-medium text-gray-500 mb-1">Month</label>
            <input type="month" name="month" value="{{ now()->subMonth()->format('Y-m') }}"
                   max="{{ now()->format('Y-m') }}"
                   class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>

        <button type="submit"
                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition-colors">
            Queue Report
        </button>
    </form>
</div>
@endcan

{{-- Report list --}}
<livewire:admin.report-table />

@endsection
