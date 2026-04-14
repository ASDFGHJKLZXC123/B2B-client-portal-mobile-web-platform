@extends('layouts.admin')
@section('title', 'Sync Status')

@section('content')

{{-- Summary stats --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    @php
        $total     = $stats->total ?? 0;
        $successes = $stats->successes ?? 0;
        $failures  = $stats->failures ?? 0;
        $avgMs     = round($stats->avg_duration_ms ?? 0);
        $rate      = $total > 0 ? round($successes / $total * 100) : 0;
    @endphp

    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">Calls (24 h)</p>
        <p class="text-2xl font-bold text-gray-900">{{ number_format($total) }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">Success rate</p>
        <p class="text-2xl font-bold {{ $rate >= 99 ? 'text-green-600' : ($rate >= 90 ? 'text-yellow-600' : 'text-red-600') }}">{{ $rate }}%</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">Failures (24 h)</p>
        <p class="text-2xl font-bold {{ $failures > 0 ? 'text-red-600' : 'text-gray-900' }}">{{ number_format($failures) }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-4">
        <p class="text-xs text-gray-500 uppercase tracking-wide mb-1">Avg duration</p>
        <p class="text-2xl font-bold {{ $avgMs > 2000 ? 'text-yellow-600' : 'text-gray-900' }}">{{ $avgMs }} ms</p>
    </div>
</div>

{{-- Webhook summary --}}
<div class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
    <h3 class="font-semibold text-gray-800 mb-3">Webhooks (24 h)</h3>
    <div class="flex flex-wrap gap-4 text-sm">
        <span class="inline-flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-green-500"></span>
            Processed: <strong>{{ $webhookStats['processed'] ?? 0 }}</strong>
        </span>
        <span class="inline-flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-yellow-400"></span>
            Received: <strong>{{ $webhookStats['received'] ?? 0 }}</strong>
        </span>
        <span class="inline-flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-red-500"></span>
            Failed: <strong>{{ $webhookStats['failed'] ?? 0 }}</strong>
        </span>
    </div>
</div>

{{-- Recent sync log --}}
<div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
        <h3 class="font-semibold text-gray-800">Recent Sync Attempts</h3>
        <span class="text-xs text-gray-400">Last 50 calls</span>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Time</th>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Operation</th>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">External ID</th>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Direction</th>
                <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase">Duration</th>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Error</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($recentLogs as $log)
                <tr class="hover:bg-gray-50">
                    <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $log->created_at->format('M j g:i:s A') }}</td>
                    <td class="px-5 py-3 font-mono text-xs text-gray-700">{{ $log->operation }}</td>
                    <td class="px-5 py-3 font-mono text-xs text-gray-500">{{ $log->external_id ?? '—' }}</td>
                    <td class="px-5 py-3">
                        <span class="inline-block text-xs font-medium px-2 py-0.5 rounded-full
                            {{ $log->direction === 'outbound' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700' }}">
                            {{ $log->direction }}
                        </span>
                    </td>
                    <td class="px-5 py-3 text-right text-xs {{ $log->duration_ms > 2000 ? 'text-yellow-600 font-semibold' : 'text-gray-600' }}">
                        {{ $log->duration_ms }} ms
                    </td>
                    <td class="px-5 py-3">
                        <span class="inline-block text-xs font-medium px-2 py-0.5 rounded-full
                            {{ $log->status === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                            {{ $log->status }}
                        </span>
                    </td>
                    <td class="px-5 py-3 text-xs text-red-500 max-w-xs truncate" title="{{ $log->error }}">
                        {{ $log->error ?? '' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-5 py-8 text-center text-gray-400">No sync activity yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
