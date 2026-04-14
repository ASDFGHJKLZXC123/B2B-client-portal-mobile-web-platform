<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\SyncAccountTransactions;
use App\Models\Account;
use App\Models\WebhookLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class WebhookController extends Controller
{
    /**
     * Receive and process a payment-provider webhook event.
     *
     * Signature verification is handled upstream by VerifyWebhookSignature
     * middleware — by the time we reach this method the payload is trusted.
     *
     * Processing steps:
     * 1. Derive an idempotency key (X-Webhook-ID header or payload hash).
     * 2. Reject duplicate deliveries immediately with 200 (already processed).
     * 3. Log the raw event to webhook_logs.
     * 4. Dispatch the appropriate job asynchronously.
     * 5. Always return 200 — never 5xx a webhook provider.
     */
    public function handle(Request $request): JsonResponse
    {
        $payload         = $request->json()->all();
        $eventType       = $payload['event']   ?? 'unknown';
        $data            = $payload['data']    ?? [];
        $extId           = $data['account_id'] ?? null;
        $idempotencyKey  = $request->header('X-Webhook-ID')
                           ?? hash('sha256', $request->getContent());

        // Replay protection — silently acknowledge already-processed events
        if (WebhookLog::where('idempotency_key', $idempotencyKey)->exists()) {
            Log::info('webhook.duplicate_skipped', [
                'event_type'      => $eventType,
                'idempotency_key' => $idempotencyKey,
            ]);
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        // Log raw event before any processing — ensures nothing is silently dropped
        $log = WebhookLog::create([
            'idempotency_key' => $idempotencyKey,
            'event_type'      => $eventType,
            'external_id'     => $extId,
            'payload'         => $payload,
            'status'          => 'received',
        ]);

        try {
            $this->dispatch($eventType, $extId);

            $log->update(['status' => 'processed']);
        } catch (Throwable $e) {
            Log::error('webhook.processing_failed', [
                'event_type'      => $eventType,
                'idempotency_key' => $idempotencyKey,
                'error'           => $e->getMessage(),
            ]);
            $log->update([
                'status' => 'failed',
                'error'  => $e->getMessage(),
            ]);

            // Return 200 — the event is logged and can be replayed manually.
            // A 5xx would trigger immediate retries from the provider.
        }

        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function dispatch(string $eventType, ?string $externalId): void
    {
        match ($eventType) {
            'account.updated',
            'transaction.created',
            'transaction.updated' => $this->scheduleSyncForAccount($externalId),

            default => null,   // unknown events are logged but otherwise ignored
        };
    }

    private function scheduleSyncForAccount(?string $externalId): void
    {
        if (empty($externalId)) {
            return;
        }

        $account = Account::where('external_id', $externalId)->first();

        if ($account === null) {
            // Provider references an account we don't know about — harmless, skip
            Log::info('webhook.unknown_account', ['external_id' => $externalId]);
            return;
        }

        SyncAccountTransactions::dispatch($account);
    }
}
