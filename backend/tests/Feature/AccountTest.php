<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function client(): User
    {
        $user = User::factory()->create();
        $user->assignRole('client');
        return $user;
    }

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('manager');
        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        return $user;
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/account
    // -------------------------------------------------------------------------

    public function test_unauthenticated_cannot_get_account_summary(): void
    {
        $this->getJson('/api/v1/account')->assertStatus(401);
    }

    public function test_client_can_view_own_account_summary(): void
    {
        $user    = $this->client();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'api')->getJson('/api/v1/account');

        $response->assertOk()->assertJsonStructure([
            'data' => ['id', 'account_number', 'balance', 'currency', 'status', 'created_at'],
        ]);
        $this->assertEquals($account->account_number, $response->json('data.account_number'));
    }

    public function test_client_cannot_read_another_users_account_via_user_id_param(): void
    {
        $clientA = $this->client();
        $clientB = $this->client();
        Account::factory()->create(['user_id' => $clientB->id]);

        // Clients are silently routed to their own account — no 403, but wrong data
        // (they have no account, so 404)
        $this->actingAs($clientA, 'api')
            ->getJson("/api/v1/account?user_id={$clientB->id}")
            ->assertStatus(404);
    }

    public function test_manager_can_view_any_account_via_user_id_param(): void
    {
        $manager = $this->manager();
        $client  = $this->client();
        Account::factory()->create(['user_id' => $client->id]);

        $this->actingAs($manager, 'api')
            ->getJson("/api/v1/account?user_id={$client->id}")
            ->assertOk();
    }

    public function test_admin_can_view_any_account_via_user_id_param(): void
    {
        $admin  = $this->admin();
        $client = $this->client();
        Account::factory()->create(['user_id' => $client->id]);

        $this->actingAs($admin, 'api')
            ->getJson("/api/v1/account?user_id={$client->id}")
            ->assertOk();
    }

    public function test_account_response_omits_sensitive_fields(): void
    {
        $user = $this->client();
        Account::factory()->create(['user_id' => $user->id]);

        $data = $this->actingAs($user, 'api')->getJson('/api/v1/account')->json('data');

        $this->assertArrayNotHasKey('user_id', $data);
        $this->assertArrayNotHasKey('updated_at', $data);
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/account/transactions
    // -------------------------------------------------------------------------

    public function test_unauthenticated_cannot_get_transactions(): void
    {
        $this->getJson('/api/v1/account/transactions')->assertStatus(401);
    }

    public function test_client_can_view_own_transactions(): void
    {
        $user    = $this->client();
        $account = Account::factory()->create(['user_id' => $user->id]);
        Transaction::factory()->count(5)->create(['account_id' => $account->id]);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/account/transactions')
            ->assertOk()
            ->assertJsonCount(5, 'data');
    }

    public function test_client_cannot_view_another_users_transactions(): void
    {
        $clientA = $this->client();  // has no account
        $clientB = $this->client();
        $account = Account::factory()->create(['user_id' => $clientB->id]);
        Transaction::factory()->count(3)->create(['account_id' => $account->id]);

        $this->actingAs($clientA, 'api')
            ->getJson("/api/v1/account/transactions?user_id={$clientB->id}")
            ->assertStatus(404); // clientA has no account; user_id param ignored for clients
    }

    public function test_transactions_are_paginated(): void
    {
        $user    = $this->client();
        $account = Account::factory()->create(['user_id' => $user->id]);
        Transaction::factory()->count(25)->create(['account_id' => $account->id]);

        $response = $this->actingAs($user, 'api')
            ->getJson('/api/v1/account/transactions')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->assertEquals(20, count($response->json('data')));
        $this->assertEquals(25, $response->json('meta.total'));
        $this->assertEquals(2, $response->json('meta.last_page'));
    }

    public function test_transactions_empty_state_returns_empty_array_not_null(): void
    {
        $user = $this->client();
        Account::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'api')
            ->getJson('/api/v1/account/transactions')
            ->assertOk();

        $this->assertIsArray($response->json('data'));
        $this->assertEmpty($response->json('data'));
    }

    public function test_manager_can_view_any_transactions_via_user_id_param(): void
    {
        $manager = $this->manager();
        $client  = $this->client();
        $account = Account::factory()->create(['user_id' => $client->id]);
        Transaction::factory()->count(3)->create(['account_id' => $account->id]);

        $this->actingAs($manager, 'api')
            ->getJson("/api/v1/account/transactions?user_id={$client->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/account/transactions/{id}
    // -------------------------------------------------------------------------

    public function test_unauthenticated_cannot_get_transaction_detail(): void
    {
        $account     = Account::factory()->create(['user_id' => $this->client()->id]);
        $transaction = Transaction::factory()->create(['account_id' => $account->id]);

        $this->getJson("/api/v1/account/transactions/{$transaction->id}")->assertStatus(401);
    }

    public function test_client_can_view_own_transaction(): void
    {
        $user        = $this->client();
        $account     = Account::factory()->create(['user_id' => $user->id]);
        $transaction = Transaction::factory()->create(['account_id' => $account->id]);

        $this->actingAs($user, 'api')
            ->getJson("/api/v1/account/transactions/{$transaction->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'type', 'amount', 'balance_after', 'currency', 'description', 'reference', 'created_at'],
            ]);
    }

    public function test_client_cannot_view_another_users_transaction(): void
    {
        $clientA     = $this->client();
        $clientB     = $this->client();
        $account     = Account::factory()->create(['user_id' => $clientB->id]);
        $transaction = Transaction::factory()->create(['account_id' => $account->id]);

        $this->actingAs($clientA, 'api')
            ->getJson("/api/v1/account/transactions/{$transaction->id}")
            ->assertStatus(403);
    }

    public function test_transaction_response_omits_account_id(): void
    {
        $user        = $this->client();
        $account     = Account::factory()->create(['user_id' => $user->id]);
        $transaction = Transaction::factory()->create(['account_id' => $account->id]);

        $data = $this->actingAs($user, 'api')
            ->getJson("/api/v1/account/transactions/{$transaction->id}")
            ->json('data');

        $this->assertArrayNotHasKey('account_id', $data);
        $this->assertArrayNotHasKey('updated_at', $data);
    }
}
