<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    // -------------------------------------------------------------------------
    // Read pages
    // -------------------------------------------------------------------------

    public function index(): View
    {
        $this->authorize('viewAny', User::class);

        $stats = [
            'total_users'        => User::count(),
            'active_accounts'    => Account::where('status', 'active')->count(),
            'transactions_today' => Transaction::whereDate('created_at', today())->count(),
            'total_balance'      => Account::sum('balance'),
        ];

        $recentUsers = User::with('roles')->latest()->take(5)->get();
        $recentTransactions = Transaction::with('account.user')->latest()->take(10)->get();

        return view('admin.dashboard', compact('stats', 'recentUsers', 'recentTransactions'));
    }

    public function users(): View
    {
        $this->authorize('viewAny', User::class);
        $roles = Role::orderBy('name')->pluck('name');
        return view('admin.users', compact('roles'));
    }

    public function user(User $user): View
    {
        $this->authorize('view', $user);

        $user->load('roles', 'permissions', 'account');
        $transactions = $user->account
            ? $user->account->transactions()->latest()->take(25)->get()
            : collect();

        $auditLog = AuditLog::with('actor')
            ->where('target_id', $user->id)
            ->latest()
            ->take(30)
            ->get();

        return view('admin.user', compact('user', 'transactions', 'auditLog'));
    }

    public function accounts(): View
    {
        $this->authorize('viewAny', User::class);
        return view('admin.accounts');
    }

    public function account(Account $account): View
    {
        $this->authorize('viewAny', User::class);

        $account->load('user.roles');
        $transactions = $account->transactions()->latest()->take(50)->get();

        return view('admin.account', compact('account', 'transactions'));
    }

    // -------------------------------------------------------------------------
    // Write actions — admin only
    // -------------------------------------------------------------------------

    public function deactivate(User $user): RedirectResponse
    {
        $this->authorize('deactivate', $user);

        $user->update(['is_active' => false]);

        AuditLog::write('user.deactivated', $user,
            ['is_active' => true],
            ['is_active' => false],
        );

        return back()->with('success', "{$user->name} has been deactivated.");
    }

    public function reactivate(User $user): RedirectResponse
    {
        $this->authorize('deactivate', $user); // same gate covers reactivate

        $user->update(['is_active' => true]);

        AuditLog::write('user.reactivated', $user,
            ['is_active' => false],
            ['is_active' => true],
        );

        return back()->with('success', "{$user->name} has been reactivated.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $request->validate([
            'new_password' => ['required', 'string', 'min:8'],
        ]);

        $user->update(['password' => $request->new_password]);

        AuditLog::write('user.password_reset', $user);

        return back()->with('success', "Password for {$user->name} has been reset.");
    }
}
