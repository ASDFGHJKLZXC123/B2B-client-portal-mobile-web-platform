<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAccountTransactions;
use App\Models\AuditLog;
use App\Models\ThirdPartySyncLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SyncController extends Controller
{
    // -------------------------------------------------------------------------
    // Sync status page
    // -------------------------------------------------------------------------

    public function index(): View
    {
        $this->authorize('viewAny', User::class);  // manager+admin can view

        // Recent sync attempts, newest first
        $recentLogs = ThirdPartySyncLog::latest()
            ->take(50)
            ->get();

        // Aggregate stats for the last 24 hours
        $stats = ThirdPartySyncLog::selectRaw(
            'COUNT(*) as total,
             SUM(CASE WHEN status = "success" THEN 1 ELSE 0 END) as successes,
             SUM(CASE WHEN status = "failed"  THEN 1 ELSE 0 END) as failures,
             AVG(duration_ms) as avg_duration_ms'
        )->where('created_at', '>=', now()->subHours(24))->first();

        // Last successful sync per external account ID
        $lastSyncByAccount = ThirdPartySyncLog::select('external_id', DB::raw('MAX(created_at) as last_success'))
            ->where('status', 'success')
            ->whereNotNull('external_id')
            ->groupBy('external_id')
            ->get()
            ->keyBy('external_id');

        // Webhook log summary
        $webhookStats = \App\Models\WebhookLog::selectRaw(
            'status, COUNT(*) as count'
        )->where('created_at', '>=', now()->subHours(24))
            ->groupBy('status')
            ->pluck('count', 'status');

        return view('admin.sync', compact('recentLogs', 'stats', 'lastSyncByAccount', 'webhookStats'));
    }

    // -------------------------------------------------------------------------
    // Manual sync trigger — admin only
    // -------------------------------------------------------------------------

    public function syncUser(User $user): RedirectResponse
    {
        $this->authorize('update', $user);   // admin-only gate

        if (! $user->account || empty($user->account->external_id)) {
            return back()->with('error', "{$user->name}'s account is not linked to the provider.");
        }

        SyncAccountTransactions::dispatch($user->account);

        AuditLog::write('account.sync_triggered', $user, [], [
            'triggered_by' => 'admin_manual',
            'account_id'   => $user->account->id,
            'external_id'  => $user->account->external_id,
        ]);

        return back()->with('success', "Sync queued for {$user->name}'s account.");
    }
}
