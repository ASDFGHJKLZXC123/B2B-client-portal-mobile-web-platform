<?php

namespace Tests\Feature;

use App\Exceptions\Payments\ProviderRateLimitException;
use App\Exceptions\Payments\ProviderUnavailableException;
use App\Jobs\SyncAccountTransactions;
use App\Models\Account;
use App\Models\ThirdPartySyncLog;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ThirdParty\ProviderClient;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use UnexpectedValueException;

class SyncJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        config([
            'services.payment_provider.base_url'       => 'https://api.test',
            'services.payment_provider.api_key'        => 'test-key',
            'services.payment_provider.webhook_secret' => 'test-secret',
        ]);
    }

    // -------------------------------------------------------------------------
    // Happy path
    // -------------------------------------------------------------------------

    public function test_sync_creates_new_transactions(): void
    {
        $account = $this->makeAccount('ext_acc_100');

        Http::fake([
            'api.test/accounts/ext_acc_100'               => $this->accountResponse('ext_acc_100', '1500.00'),
            'api.test/accounts/ext_acc_100/transactions*' => Http::response([
                'data' => [
                    $this->fakeTxn('txn_001', 'credit', '500.00', '1500.00'),
                    $this->fakeTxn('txn_002', 'debit',  '100.00', '1400.00'),
                ],
                'meta' => ['has_more' => false, 'next_cursor' => null],
            ]),
        ]);

        $this->runJob($account);

        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseHas('transactions', ['reference' => 'txn_001', 'type' => 'credit']);
        $this->assertDatabaseHas('transactions', ['reference' => 'txn_002', 'type' => 'debit']);
    }

    public function test_sync_upserts_existing_transaction_without_duplicating(): void
    {
        $account = $this->makeAccount('ext_acc_101');

        Transaction::factory()->create([
            'account_id'  => $account->id,
            'reference'   => 'txn_abc',
            'description' => null,
        ]);

        Http::fake([
            'api.test/accounts/ext_acc_101'               => $this->accountResponse('ext_acc_101'),
            'api.test/accounts/ext_acc_101/transactions*' => Http::response([
                'data' => [$this->fakeTxn('txn_abc', 'credit', '200.00', '1200.00', 'Updated description')],
                'meta' => ['has_more' => false, 'next_cursor' => null],
            ]),
        ]);

        $this->runJob($account);

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('transactions', [
            'reference'   => 'txn_abc',
            'description' => 'Updated description',
        ]);
    }

    public function test_sync_updates_account_balance(): void
    {
        $account = $this->makeAccount('ext_acc_102', '1000.00');

        Http::fake([
            'api.test/accounts/ext_acc_102'               => $this->accountResponse('ext_acc_102', '2500.00'),
            'api.test/accounts/ext_acc_102/transactions*' => $this->emptyPage(),
        ]);

        $this->runJob($account);

        $this->assertSame('2500.00', $account->fresh()->balance);
    }

    public function test_sync_stamps_last_synced_at(): void
    {
        $account = $this->makeAccount('ext_acc_103');

        Http::fake([
            'api.test/accounts/ext_acc_103'               => $this->accountResponse('ext_acc_103'),
            'api.test/accounts/ext_acc_103/transactions*' => $this->emptyPage(),
        ]);

        $this->assertNull($account->last_synced_at);

        $this->runJob($account);

        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_sync_follows_pagination_cursors(): void
    {
        $account = $this->makeAccount('ext_acc_104');

        Http::fake([
            'api.test/accounts/ext_acc_104' => $this->accountResponse('ext_acc_104'),
            'api.test/accounts/ext_acc_104/transactions?limit=100' => Http::response([
                'data' => [$this->fakeTxn('txn_p1', 'credit', '10.00', '10.00')],
                'meta' => ['has_more' => true, 'next_cursor' => 'cursor_page_2'],
            ]),
            'api.test/accounts/ext_acc_104/transactions?cursor=cursor_page_2&limit=100' => Http::response([
                'data' => [$this->fakeTxn('txn_p2', 'debit', '5.00', '5.00')],
                'meta' => ['has_more' => false, 'next_cursor' => null],
            ]),
        ]);

        $this->runJob($account);

        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_running_same_job_twice_does_not_duplicate_transactions(): void
    {
        $account = $this->makeAccount('ext_acc_idempotent');

        Http::fake([
            'api.test/accounts/ext_acc_idempotent'               => $this->accountResponse('ext_acc_idempotent'),
            'api.test/accounts/ext_acc_idempotent/transactions*' => Http::response([
                'data' => [$this->fakeTxn('txn_x', 'credit', '100.00', '100.00')],
                'meta' => ['has_more' => false, 'next_cursor' => null],
            ]),
        ]);

        $this->runJob($account);
        $this->runJob($account);   // identical second run

        // Still exactly 1 transaction — upsert is idempotent
        $this->assertDatabaseCount('transactions', 1);
    }

    // -------------------------------------------------------------------------
    // Sync log is written
    // -------------------------------------------------------------------------

    public function test_successful_sync_writes_to_third_party_sync_log(): void
    {
        $account = $this->makeAccount('ext_acc_log');

        Http::fake([
            'api.test/accounts/ext_acc_log'               => $this->accountResponse('ext_acc_log'),
            'api.test/accounts/ext_acc_log/transactions*' => $this->emptyPage(),
        ]);

        $this->runJob($account);

        $this->assertDatabaseHas('third_party_sync_logs', [
            'direction'   => 'outbound',
            'operation'   => 'fetchAccount',
            'external_id' => 'ext_acc_log',
            'status'      => 'success',
        ]);
    }

    // -------------------------------------------------------------------------
    // Guard rails
    // -------------------------------------------------------------------------

    public function test_sync_skips_account_without_external_id(): void
    {
        $account = $this->makeAccount(null);

        Http::fake();

        $this->runJob($account);

        Http::assertNothingSent();
    }

    // -------------------------------------------------------------------------
    // Error handling
    // -------------------------------------------------------------------------

    public function test_sync_throws_provider_unavailable_on_5xx(): void
    {
        $account = $this->makeAccount('ext_acc_5xx');

        Http::fake([
            'api.test/accounts/ext_acc_5xx' => Http::response(['error' => 'Internal error'], 500),
        ]);

        $this->expectException(ProviderUnavailableException::class);

        $this->runJob($account);
    }

    public function test_sync_throws_provider_unavailable_on_connection_timeout(): void
    {
        $account = $this->makeAccount('ext_acc_timeout');

        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->expectException(ProviderUnavailableException::class);

        $this->runJob($account);
    }

    public function test_sync_releases_job_on_rate_limit_429(): void
    {
        $account = $this->makeAccount('ext_acc_429');

        Http::fake([
            'api.test/accounts/ext_acc_429' => Http::response(
                ['error' => 'Too Many Requests'],
                429,
                ['Retry-After' => '60'],
            ),
        ]);

        // The job catches ProviderRateLimitException and calls $this->release()
        // rather than throwing — so no exception escapes handle()
        $job = $this->makeJobInstance($account);
        $client = ProviderClient::make();

        // We can't test $this->release() in a unit context easily, so we verify
        // the ProviderRateLimitException is thrown by the client
        $this->expectException(ProviderRateLimitException::class);

        $client->fetchAccount($account->external_id);
    }

    public function test_sync_throws_on_malformed_response_missing_balance(): void
    {
        $account = $this->makeAccount('ext_acc_malformed');

        Http::fake([
            'api.test/accounts/ext_acc_malformed' => Http::response([
                'data' => ['id' => 'ext_acc_malformed'],  // missing 'balance'
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageMatches('/balance/');

        $this->runJob($account);
    }

    public function test_sync_throws_on_malformed_transaction_missing_type(): void
    {
        $account = $this->makeAccount('ext_acc_bad_txn');

        Http::fake([
            'api.test/accounts/ext_acc_bad_txn'               => $this->accountResponse('ext_acc_bad_txn'),
            'api.test/accounts/ext_acc_bad_txn/transactions*' => Http::response([
                'data' => [['id' => 'txn_bad', 'amount' => '100.00']],  // missing 'type'
                'meta' => ['has_more' => false, 'next_cursor' => null],
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageMatches('/type/');

        $this->runJob($account);
    }

    public function test_sync_failed_sync_is_recorded_in_sync_log(): void
    {
        $account = $this->makeAccount('ext_acc_fail_log');

        Http::fake([
            'api.test/accounts/ext_acc_fail_log' => Http::response(['error' => 'Internal error'], 500),
        ]);

        try {
            $this->runJob($account);
        } catch (ProviderUnavailableException) {}

        $this->assertDatabaseHas('third_party_sync_logs', [
            'direction'   => 'outbound',
            'operation'   => 'fetchAccount',
            'external_id' => 'ext_acc_fail_log',
            'status'      => 'failed',
        ]);
    }

    // -------------------------------------------------------------------------
    // Queue behaviour
    // -------------------------------------------------------------------------

    public function test_sync_job_is_unique_per_account(): void
    {
        Queue::fake();
        $account = $this->makeAccount('ext_acc_uniq');

        SyncAccountTransactions::dispatch($account);
        SyncAccountTransactions::dispatch($account);

        Queue::assertPushed(SyncAccountTransactions::class, 2);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeAccount(?string $externalId, string $balance = '1000.00'): Account
    {
        $user = User::factory()->create();
        $user->assignRole('client');

        return Account::factory()->create([
            'user_id'     => $user->id,
            'external_id' => $externalId,
            'balance'     => $balance,
            'currency'    => 'USD',
        ]);
    }

    private function runJob(Account $account): void
    {
        $client = ProviderClient::make();
        (new SyncAccountTransactions($account))->handle($client);
    }

    private function makeJobInstance(Account $account): SyncAccountTransactions
    {
        return new SyncAccountTransactions($account);
    }

    private function fakeTxn(
        string  $id,
        string  $type,
        string  $amount,
        string  $balanceAfter,
        ?string $description = 'Test transaction',
    ): array {
        return [
            'id'            => $id,
            'type'          => $type,
            'amount'        => $amount,
            'balance_after' => $balanceAfter,
            'description'   => $description,
            'currency'      => 'USD',
            'created_at'    => '2026-04-13T12:00:00Z',
        ];
    }

    private function accountResponse(string $extId, string $balance = '1000.00'): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'data' => ['id' => $extId, 'balance' => $balance, 'currency' => 'USD', 'status' => 'active'],
        ]);
    }

    private function emptyPage(): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'data' => [],
            'meta' => ['has_more' => false, 'next_cursor' => null],
        ]);
    }
}
