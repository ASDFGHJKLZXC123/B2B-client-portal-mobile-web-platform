<?php

namespace App\Console\Commands;

use App\Jobs\SyncAccountTransactions;
use App\Models\Account;
use App\Models\User;
use Illuminate\Console\Command;

class SyncProviderAccount extends Command
{
    protected $signature = 'provider:sync
                            {--user=  : Sync the account belonging to this user ID}
                            {--account= : Sync this specific account ID directly}
                            {--all    : Queue a sync job for every account that has an external_id}';

    protected $description = 'Dispatch SyncAccountTransactions job(s) for provider sync';

    public function handle(): int
    {
        if ($this->option('all')) {
            return $this->syncAll();
        }

        if ($userId = $this->option('user')) {
            return $this->syncForUser((int) $userId);
        }

        if ($accountId = $this->option('account')) {
            return $this->syncAccount((int) $accountId);
        }

        $this->error('Specify --user=ID, --account=ID, or --all.');
        return self::FAILURE;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function syncAll(): int
    {
        $accounts = Account::whereNotNull('external_id')->get();

        if ($accounts->isEmpty()) {
            $this->warn('No accounts have an external_id set.');
            return self::SUCCESS;
        }

        foreach ($accounts as $account) {
            SyncAccountTransactions::dispatch($account);
        }

        $this->info("Queued {$accounts->count()} sync job(s).");
        return self::SUCCESS;
    }

    private function syncForUser(int $userId): int
    {
        $user = User::find($userId);

        if (! $user) {
            $this->error("User {$userId} not found.");
            return self::FAILURE;
        }

        if (! $user->account) {
            $this->error("User {$userId} has no linked account.");
            return self::FAILURE;
        }

        return $this->syncAccount($user->account->id);
    }

    private function syncAccount(int $accountId): int
    {
        $account = Account::find($accountId);

        if (! $account) {
            $this->error("Account {$accountId} not found.");
            return self::FAILURE;
        }

        if (empty($account->external_id)) {
            $this->error("Account {$accountId} has no external_id — nothing to sync.");
            return self::FAILURE;
        }

        SyncAccountTransactions::dispatch($account);
        $this->info("Sync job queued for account {$accountId} (external: {$account->external_id}).");
        return self::SUCCESS;
    }
}
