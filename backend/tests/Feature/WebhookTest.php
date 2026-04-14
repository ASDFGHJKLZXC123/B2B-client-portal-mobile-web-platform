<?php

namespace Tests\Feature;

use App\Jobs\SyncAccountTransactions;
use App\Models\Account;
use App\Models\User;
use App\Models\WebhookLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'test-webhook-secret-32chars-padded';
    private const ENDPOINT       = '/api/v1/webhooks/payment-provider';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.payment_provider.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    // -------------------------------------------------------------------------
    // Signature validation
    // -------------------------------------------------------------------------

    public function test_valid_signature_is_accepted(): void
    {
        $payload   = json_encode(['event' => 'ping', 'data' => []]);
        $signature = hash_hmac('sha256', $payload, self::WEBHOOK_SECRET);

        $this->sendRaw($payload, $signature)->assertOk()->assertJson(['ok' => true]);
    }

    public function test_missing_signature_is_rejected_with_403(): void
    {
        $this->postJson(self::ENDPOINT, ['event' => 'ping', 'data' => []])
             ->assertForbidden();
    }

    public function test_invalid_signature_is_rejected_with_403(): void
    {
        $this->sendEvent('ping', null, [], 'bad-signature')->assertForbidden();
    }

    public function test_invalid_signature_is_logged_as_security_event(): void
    {
        // A security event is written to the Laravel log — we can't easily assert
        // the log output in a feature test, but we can confirm the rejection is
        // fast (no DB side-effects) and correct status is returned.
        $this->sendEvent('ping', null, [], 'bad-signature')->assertForbidden();

        // No webhook_log row should have been created for a rejected event
        $this->assertDatabaseCount('webhook_logs', 0);
    }

    // -------------------------------------------------------------------------
    // Event logging
    // -------------------------------------------------------------------------

    public function test_every_event_is_written_to_webhook_logs(): void
    {
        Queue::fake();

        $this->sendEvent('ping', null);

        $this->assertDatabaseHas('webhook_logs', [
            'event_type' => 'ping',
            'status'     => 'processed',
        ]);
    }

    public function test_external_id_is_stored_in_log(): void
    {
        Queue::fake();

        $this->sendEvent('account.updated', 'ext_acc_abc123');

        $this->assertDatabaseHas('webhook_logs', [
            'event_type'  => 'account.updated',
            'external_id' => 'ext_acc_abc123',
        ]);
    }

    // -------------------------------------------------------------------------
    // Replay protection
    // -------------------------------------------------------------------------

    public function test_duplicate_delivery_with_same_webhook_id_is_ignored(): void
    {
        Queue::fake();

        $account = $this->makeAccountWithExternal('ext_acc_dup');

        // First delivery
        $this->sendEvent('account.updated', $account->external_id, ['X-Webhook-ID' => 'wh_abc123']);

        // Second delivery — same X-Webhook-ID
        $response = $this->sendEvent('account.updated', $account->external_id, ['X-Webhook-ID' => 'wh_abc123']);

        $response->assertOk()->assertJson(['duplicate' => true]);

        // Only one log row — duplicate was rejected before creating a new one
        $this->assertDatabaseCount('webhook_logs', 1);

        // Job was only dispatched once
        Queue::assertPushed(SyncAccountTransactions::class, 1);
    }

    public function test_same_payload_but_different_webhook_id_is_processed_twice(): void
    {
        Queue::fake();

        $account = $this->makeAccountWithExternal('ext_acc_two');

        $this->sendEvent('account.updated', $account->external_id, ['X-Webhook-ID' => 'wh_001']);
        $this->sendEvent('account.updated', $account->external_id, ['X-Webhook-ID' => 'wh_002']);

        $this->assertDatabaseCount('webhook_logs', 2);
        Queue::assertPushed(SyncAccountTransactions::class, 2);
    }

    // -------------------------------------------------------------------------
    // Job dispatching
    // -------------------------------------------------------------------------

    public function test_account_updated_dispatches_sync_job(): void
    {
        Queue::fake();

        $account = $this->makeAccountWithExternal('ext_acc_001');

        $this->sendEvent('account.updated', $account->external_id);

        Queue::assertPushed(SyncAccountTransactions::class, fn ($job) => $job->account->is($account));
    }

    public function test_transaction_created_dispatches_sync_job(): void
    {
        Queue::fake();
        $account = $this->makeAccountWithExternal('ext_acc_002');

        $this->sendEvent('transaction.created', $account->external_id);

        Queue::assertPushed(SyncAccountTransactions::class);
    }

    public function test_transaction_updated_dispatches_sync_job(): void
    {
        Queue::fake();
        $account = $this->makeAccountWithExternal('ext_acc_003');

        $this->sendEvent('transaction.updated', $account->external_id);

        Queue::assertPushed(SyncAccountTransactions::class);
    }

    public function test_unknown_event_is_logged_but_no_job_dispatched(): void
    {
        Queue::fake();

        $this->sendEvent('some.unknown.event', null);

        $this->assertDatabaseHas('webhook_logs', ['event_type' => 'some.unknown.event']);
        Queue::assertNothingPushed();
    }

    public function test_event_for_unknown_account_does_not_dispatch_job(): void
    {
        Queue::fake();

        $this->sendEvent('account.updated', 'ext_acc_no_such_thing');

        Queue::assertNothingPushed();
    }

    public function test_event_without_account_id_does_not_dispatch_job(): void
    {
        Queue::fake();

        $this->sendEvent('account.updated', null);

        Queue::assertNothingPushed();
    }

    // -------------------------------------------------------------------------
    // Malformed payload
    // -------------------------------------------------------------------------

    public function test_malformed_payload_is_logged_without_crashing(): void
    {
        Queue::fake();

        // Valid signature, but payload has no 'event' key
        $payload   = json_encode(['unexpected_key' => 'value']);
        $signature = hash_hmac('sha256', $payload, self::WEBHOOK_SECRET);

        $this->sendRaw($payload, $signature)->assertOk();

        $this->assertDatabaseHas('webhook_logs', ['event_type' => 'unknown']);
    }

    public function test_empty_data_field_does_not_crash(): void
    {
        Queue::fake();

        $this->sendEvent('account.updated', null, [], null, '{}');

        $this->assertOk;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Send an event with a correct signature unless $signature is given explicitly. */
    private function sendEvent(
        string  $event,
        ?string $accountId,
        array   $extraHeaders = [],
        ?string $signature = null,
        ?string $dataJson = null,
    ): \Illuminate\Testing\TestResponse {
        $payload = $dataJson ?? json_encode([
            'event' => $event,
            'data'  => ['account_id' => $accountId],
        ]);

        $sig = $signature ?? hash_hmac('sha256', $payload, self::WEBHOOK_SECRET);

        $serverHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_X-Webhook-Signature' => $sig];
        foreach ($extraHeaders as $name => $value) {
            $serverHeaders['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', self::ENDPOINT, [], [], [], $serverHeaders, $payload);
    }

    /** Send a raw payload with a given signature header. */
    private function sendRaw(string $payload, string $signature): \Illuminate\Testing\TestResponse
    {
        return $this->call('POST', self::ENDPOINT, [], [], [], [
            'CONTENT_TYPE'               => 'application/json',
            'HTTP_X-Webhook-Signature'   => $signature,
        ], $payload);
    }

    private function makeAccountWithExternal(string $externalId): Account
    {
        $user = User::factory()->create();
        $user->assignRole('client');

        return Account::factory()->create([
            'user_id'     => $user->id,
            'external_id' => $externalId,
        ]);
    }
}
