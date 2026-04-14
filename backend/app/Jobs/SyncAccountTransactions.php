<?php

namespace App\Jobs;

use App\Exceptions\Payments\ProviderRateLimitException;
use App\Exceptions\Payments\ProviderUnavailableException;
use App\Models\Account;
use App\Models\ThirdPartySyncLog;
use App\Models\Transaction;
use App\Notifications\AccountStatusChanged;
use App\Services\ThirdParty\ProviderClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncAccountTransactions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Maximum attempts before marking as permanently failed. */
    public int $tries = 3;

    /**
     * Exponential back-off in seconds: 60 → 300 → 900.
     * For rate-limit errors, backoff() below overrides this dynamically.
     *
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    public function __construct(public readonly Account $account) {}

    // -------------------------------------------------------------------------
    // Unique per account — prevents overlapping syncs for the same account
    // -------------------------------------------------------------------------

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new WithoutOverlapping("sync-account:{$this->account->id}")];
    }

    // -------------------------------------------------------------------------
    // Work
    // -------------------------------------------------------------------------

    public function handle(ProviderClient $client): void
    {
        if (empty($this->account->external_id)) {
            Log::warning('SyncAccountTransactions: account has no external_id, skipping.', [
                'account_id' => $this->account->id,
            ]);
            return;
        }

        try {
            $this->syncAccount($client);
            $this->syncTransactions($client);
            $this->dispatchTransactionAlerts();

            $this->account->update(['last_synced_at' => now()]);

            Log::info('SyncAccountTransactions: completed', [
                'account_id'  => $this->account->id,
                'external_id' => $this->account->external_id,
            ]);

        } catch (ProviderRateLimitException $e) {
            // Honour the provider's Retry-After rather than our default backoff
            Log::warning('SyncAccountTransactions: rate limited, will retry after provider window.', [
                'account_id'         => $this->account->id,
                'retry_after_seconds' => $e->retryAfterSeconds,
            ]);

            $this->release($e->retryAfterSeconds ?? 60);

        } catch (Throwable $e) {
            Log::error('SyncAccountTransactions: failed', [
                'account_id'  => $this->account->id,
                'external_id' => $this->account->external_id,
                'error'       => $e->getMessage(),
                'attempt'     => $this->attempts(),
            ]);

            // Re-throw so Laravel marks the attempt as failed and applies backoff
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function syncAccount(ProviderClient $client): void
    {
        $data = $client->fetchAccount($this->account->external_id);

        // Validate shape before storing
        $balance   = $this->requireString($data, 'balance',  'fetchAccount');
        $currency  = $data['currency'] ?? $this->account->currency;
        $newStatus = $this->mapStatus($data['status'] ?? null);
        $oldStatus = $this->account->status;

        $this->account->update([
            'balance'  => $balance,
            'currency' => $currency,
            'status'   => $newStatus,
        ]);

        // Notify the account owner when the provider changes the account status
        if ($oldStatus !== $newStatus && $this->account->user) {
            $this->account->user->notify(
                new AccountStatusChanged($this->account->fresh(), $oldStatus)
            );
        }
    }

    private function syncTransactions(ProviderClient $client): void
    {
        $cursor = null;

        do {
            $page   = $client->fetchTransactions($this->account->external_id, $cursor);
            $rows   = $page['data'] ?? [];
            $cursor = $page['meta']['next_cursor'] ?? null;

            if (empty($rows)) {
                break;
            }

            $records = [];
            foreach ($rows as $t) {
                // Validate required fields before storing
                $records[] = [
                    'account_id'    => $this->account->id,
                    'type'          => $this->requireString($t, 'type', 'fetchTransactions'),
                    'amount'        => $this->requireString($t, 'amount', 'fetchTransactions'),
                    'balance_after' => $this->requireString($t, 'balance_after', 'fetchTransactions'),
                    'description'   => $t['description'] ?? null,
                    'reference'     => $this->requireString($t, 'id', 'fetchTransactions'),
                    'currency'      => $t['currency'] ?? $this->account->currency,
                    'created_at'    => $t['created_at'],
                    'updated_at'    => now(),
                ];
            }

            // Upsert: insert new rows; update mutable fields on conflict.
            // Running this twice with the same data is safe — idempotent.
            Transaction::upsert(
                $records,
                ['reference'],
                ['type', 'amount', 'balance_after', 'description', 'currency', 'updated_at'],
            );

        } while ($cursor !== null);
    }

    /**
     * Dispatch SendTransactionNotification jobs for every transaction above the
     * alert threshold that has not already triggered an alert.
     * Uses `alert_sent` flag to prevent duplicate notifications on re-sync.
     */
    private function dispatchTransactionAlerts(): void
    {
        $threshold = (float) config('app.transaction_alert_threshold', 1000);

        Transaction::where('account_id', $this->account->id)
            ->where('alert_sent', false)
            ->where('amount', '>=', $threshold)
            ->each(function (Transaction $transaction) {
                SendTransactionNotification::dispatch($this->account, $transaction);
                $transaction->update(['alert_sent' => true]);
            });
    }

    /**
     * Map the provider's account status vocabulary to our enum values.
     * Unknown values fall back to the account's current status (safe default).
     */
    private function mapStatus(?string $providerStatus): string
    {
        return match ($providerStatus) {
            'active'                  => 'active',
            'frozen', 'suspended'     => 'frozen',
            'closed', 'terminated'    => 'closed',
            default                   => $this->account->status,
        };
    }

    /**
     * Assert a required key is present and is a non-empty string.
     * Throws \UnexpectedValueException if malformed so the job fails cleanly.
     */
    private function requireString(array $data, string $key, string $context): string
    {
        if (empty($data[$key]) || ! is_string($data[$key])) {
            throw new \UnexpectedValueException(
                "Malformed provider response in {$context}: missing or invalid field '{$key}'"
            );
        }
        return $data[$key];
    }
}
