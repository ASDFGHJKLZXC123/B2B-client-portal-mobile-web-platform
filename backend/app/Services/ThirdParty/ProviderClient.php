<?php

namespace App\Services\ThirdParty;

use App\Exceptions\Payments\ProviderAuthException;
use App\Exceptions\Payments\ProviderRateLimitException;
use App\Exceptions\Payments\ProviderUnavailableException;
use App\Exceptions\Payments\ProviderValidationException;
use App\Models\ThirdPartySyncLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Isolated HTTP client for the external payment provider.
 *
 * Rules:
 *  - Base URL, API key, and timeouts come from config/services.php.
 *  - No calls are made directly from controllers, models, or Livewire; all
 *    external access routes through this class.
 *  - Methods map to business operations, not raw HTTP verbs.
 *  - Returns typed arrays with a known shape; throws specific exception
 *    sub-classes so callers can handle each failure mode differently.
 *  - Retries only on 5xx and network errors — never on 4xx (those are our bug).
 */
class ProviderClient
{
    private const SLOW_CALL_THRESHOLD_MS = 2000;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $webhookSecret,
    ) {}

    // -------------------------------------------------------------------------
    // Factory
    // -------------------------------------------------------------------------

    public static function make(): static
    {
        return new static(
            baseUrl:       config('services.payment_provider.base_url'),
            apiKey:        config('services.payment_provider.api_key'),
            webhookSecret: config('services.payment_provider.webhook_secret'),
        );
    }

    // -------------------------------------------------------------------------
    // Account operations
    // -------------------------------------------------------------------------

    /**
     * Fetch the current state of an account from the provider.
     *
     * @return array{id: string, balance: string, currency: string, status: string}
     * @throws ProviderUnavailableException|ProviderAuthException|ProviderRateLimitException
     */
    public function fetchAccount(string $externalId): array
    {
        $response = $this->get(
            url:       "{$this->baseUrl}/accounts/{$externalId}",
            operation: 'fetchAccount',
            externalId: $externalId,
            entityType: 'account',
        );

        return $response->json('data');
    }

    // -------------------------------------------------------------------------
    // Transaction operations
    // -------------------------------------------------------------------------

    /**
     * Fetch a cursor-paginated page of transactions for the given account.
     *
     * @return array{
     *   data: list<array{id: string, type: string, amount: string, balance_after: string, description: string|null, currency: string, created_at: string}>,
     *   meta: array{has_more: bool, next_cursor: string|null}
     * }
     * @throws ProviderUnavailableException|ProviderAuthException|ProviderRateLimitException
     */
    public function fetchTransactions(string $externalId, ?string $cursor = null): array
    {
        $params = array_filter(['cursor' => $cursor, 'limit' => 100]);

        $response = $this->get(
            url:        "{$this->baseUrl}/accounts/{$externalId}/transactions",
            operation:  'fetchTransactions',
            externalId: $externalId,
            entityType: 'transaction',
            params:     $params,
        );

        return $response->json();
    }

    // -------------------------------------------------------------------------
    // Webhook signature verification
    // -------------------------------------------------------------------------

    /**
     * Verify the HMAC-SHA256 signature in the provider webhook header.
     *
     * The provider signs the raw request body with the shared webhook secret
     * and places the lowercase hex digest in `X-Webhook-Signature`.
     * Uses hash_equals to prevent timing attacks.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signatureHeader): bool
    {
        $expected = hash_hmac('sha256', $rawPayload, $this->webhookSecret);
        return hash_equals($expected, strtolower($signatureHeader));
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Execute a GET request, record the call in third_party_sync_logs,
     * emit structured log entries, and translate HTTP errors into typed exceptions.
     *
     * @param array<string, mixed> $params
     * @throws ProviderUnavailableException|ProviderAuthException|ProviderRateLimitException|ProviderValidationException
     */
    private function get(
        string  $url,
        string  $operation,
        ?string $externalId = null,
        ?string $entityType = null,
        array   $params = [],
    ): Response {
        $start = microtime(true);

        try {
            $response = $this->httpClient()
                ->get($url, $params);

            $durationMs = $this->elapsed($start);

            // Structured log on every call
            Log::info('provider.call', [
                'operation'   => $operation,
                'external_id' => $externalId,
                'status'      => $response->status(),
                'duration_ms' => $durationMs,
            ]);

            if ($durationMs > self::SLOW_CALL_THRESHOLD_MS) {
                Log::warning('provider.slow_call', [
                    'operation'   => $operation,
                    'external_id' => $externalId,
                    'duration_ms' => $durationMs,
                ]);
            }

            ThirdPartySyncLog::record(
                direction:       'outbound',
                operation:       $operation,
                entityType:      $entityType,
                externalId:      $externalId,
                requestPayload:  $params ?: null,
                responsePayload: $response->json(),
                status:          $response->successful() ? 'success' : 'failed',
                durationMs:      $durationMs,
                error:           $response->successful() ? null : "HTTP {$response->status()}",
            );

            $this->throwIfNotSuccessful($response);

            return $response;

        } catch (ConnectionException $e) {
            $durationMs = $this->elapsed($start);

            Log::error('provider.connection_error', [
                'operation'   => $operation,
                'external_id' => $externalId,
                'duration_ms' => $durationMs,
                'error'       => $e->getMessage(),
            ]);

            ThirdPartySyncLog::record(
                direction:       'outbound',
                operation:       $operation,
                entityType:      $entityType,
                externalId:      $externalId,
                requestPayload:  $params ?: null,
                responsePayload: null,
                status:          'failed',
                durationMs:      $durationMs,
                error:           $e->getMessage(),
            );

            throw new ProviderUnavailableException(
                "Connection error during {$operation}: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    /**
     * Build the HTTP client with correct auth, timeouts, and selective retry.
     * Retries up to 3 times on 5xx or network errors; never retries on 4xx.
     */
    private function httpClient(): PendingRequest
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->retry(
                times: 3,
                sleepMilliseconds: 500,
                when: function (Throwable $e): bool {
                    // Retry on transient network errors
                    if ($e instanceof ConnectionException) {
                        return true;
                    }
                    // Retry on 5xx only — 4xx means the request is wrong (our bug)
                    if ($e instanceof RequestException) {
                        return $e->response->status() >= 500;
                    }
                    return false;
                },
                throw: false,   // return the last response instead of throwing after exhausting retries
            );
    }

    /**
     * Map non-2xx status codes to typed exceptions so callers can react specifically.
     *
     * @throws ProviderAuthException|ProviderRateLimitException|ProviderValidationException|ProviderUnavailableException
     */
    private function throwIfNotSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $body = $response->body();

        match (true) {
            $response->unauthorized() || $response->forbidden()
                => throw new ProviderAuthException(
                    "Provider rejected our credentials: HTTP {$response->status()} — {$body}"
                ),

            $response->status() === 422
                => throw new ProviderValidationException(
                    "Provider rejected our request body: {$body}"
                ),

            $response->status() === 429
                => throw new ProviderRateLimitException(
                    "Provider rate limit exceeded: {$body}",
                    retryAfterSeconds: (int) ($response->header('Retry-After') ?: 60),
                ),

            $response->serverError()
                => throw new ProviderUnavailableException(
                    "Provider server error: HTTP {$response->status()} — {$body}"
                ),

            default
                => throw new ProviderUnavailableException(
                    "Unexpected provider response: HTTP {$response->status()} — {$body}"
                ),
        };
    }

    private function elapsed(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
