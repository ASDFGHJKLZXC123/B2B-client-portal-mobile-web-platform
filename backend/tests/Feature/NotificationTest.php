<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionNotification;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AccountStatusChanged;
use App\Notifications\TransactionAlert;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Listing notifications
    // -------------------------------------------------------------------------

    public function test_authenticated_user_can_list_their_notifications(): void
    {
        $user = $this->makeUser();
        $user->notify(new TransactionAlert(
            Transaction::factory()->create(['account_id' => $user->account->id]),
            $user->account,
        ));

        $this->actingAs($user, 'api')
             ->getJson('/api/v1/notifications')
             ->assertOk()
             ->assertJsonCount(1, 'data')
             ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_user_only_sees_their_own_notifications(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();

        $userA->notify(new AccountStatusChanged($userA->account, 'active'));
        $userA->notify(new AccountStatusChanged($userA->account, 'frozen'));
        $userB->notify(new AccountStatusChanged($userB->account, 'active'));

        $this->actingAs($userA, 'api')
             ->getJson('/api/v1/notifications')
             ->assertOk()
             ->assertJsonCount(2, 'data');
    }

    public function test_unread_count_is_correct(): void
    {
        $user = $this->makeUser();

        $user->notify(new AccountStatusChanged($user->account, 'active'));
        $user->notify(new AccountStatusChanged($user->account, 'active'));

        $notification = $user->notifications->first();
        $notification->markAsRead();

        $this->actingAs($user, 'api')
             ->getJson('/api/v1/notifications')
             ->assertJsonPath('meta.unread_count', 1);
    }

    // -------------------------------------------------------------------------
    // Mark as read
    // -------------------------------------------------------------------------

    public function test_user_can_mark_notification_as_read(): void
    {
        $user = $this->makeUser();
        $user->notify(new AccountStatusChanged($user->account, 'active'));

        $notification = $user->notifications->first();
        $this->assertNull($notification->read_at);

        $this->actingAs($user, 'api')
             ->postJson("/api/v1/notifications/{$notification->id}/read")
             ->assertOk();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_cannot_read_another_users_notification(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();

        $userA->notify(new AccountStatusChanged($userA->account, 'active'));
        $notification = $userA->notifications->first();

        $this->actingAs($userB, 'api')
             ->postJson("/api/v1/notifications/{$notification->id}/read")
             ->assertForbidden();
    }

    public function test_mark_all_read_clears_unread_count(): void
    {
        $user = $this->makeUser();
        $user->notify(new AccountStatusChanged($user->account, 'active'));
        $user->notify(new AccountStatusChanged($user->account, 'active'));

        $this->actingAs($user, 'api')
             ->postJson('/api/v1/notifications/read-all')
             ->assertOk();

        $this->actingAs($user, 'api')
             ->getJson('/api/v1/notifications')
             ->assertJsonPath('meta.unread_count', 0);
    }

    // -------------------------------------------------------------------------
    // Delete / dismiss
    // -------------------------------------------------------------------------

    public function test_user_can_delete_their_notification(): void
    {
        $user = $this->makeUser();
        $user->notify(new AccountStatusChanged($user->account, 'active'));

        $notification = $user->notifications->first();

        $this->actingAs($user, 'api')
             ->deleteJson("/api/v1/notifications/{$notification->id}")
             ->assertOk();

        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    // -------------------------------------------------------------------------
    // SendTransactionNotification job
    // -------------------------------------------------------------------------

    public function test_job_sends_transaction_alert_to_account_owner(): void
    {
        Notification::fake();

        $user        = $this->makeUser();
        $transaction = Transaction::factory()->create([
            'account_id' => $user->account->id,
            'amount'     => '5000.00',
        ]);

        (new SendTransactionNotification($user->account, $transaction))->handle();

        Notification::assertSentTo($user, TransactionAlert::class);
    }

    public function test_job_is_skipped_when_account_has_no_user(): void
    {
        Notification::fake();

        $account     = Account::factory()->create(['user_id' => null]);
        $transaction = Transaction::factory()->create(['account_id' => $account->id]);

        (new SendTransactionNotification($account, $transaction))->handle();

        Notification::assertNothingSent();
    }

    // -------------------------------------------------------------------------
    // Transaction alert threshold in SyncAccountTransactions context
    // -------------------------------------------------------------------------

    public function test_transaction_above_threshold_sets_alert_sent(): void
    {
        Queue::fake();

        config(['app.transaction_alert_threshold' => 100]);

        $user = $this->makeUser();
        Transaction::factory()->create([
            'account_id' => $user->account->id,
            'amount'     => '500.00',
            'alert_sent' => false,
        ]);

        // The dispatching happens in SyncAccountTransactions::dispatchTransactionAlerts()
        // We test that method's effect by calling it via the job
        $job = new \App\Jobs\SyncAccountTransactions($user->account);
        $this->invokePrivateMethod($job, 'dispatchTransactionAlerts');

        Queue::assertPushed(SendTransactionNotification::class);
        $this->assertDatabaseHas('transactions', [
            'account_id' => $user->account->id,
            'alert_sent' => true,
        ]);
    }

    public function test_transaction_below_threshold_does_not_dispatch_alert(): void
    {
        Queue::fake();

        config(['app.transaction_alert_threshold' => 10000]);

        $user = $this->makeUser();
        Transaction::factory()->create([
            'account_id' => $user->account->id,
            'amount'     => '50.00',
            'alert_sent' => false,
        ]);

        $job = new \App\Jobs\SyncAccountTransactions($user->account);
        $this->invokePrivateMethod($job, 'dispatchTransactionAlerts');

        Queue::assertNothingPushed();
    }

    public function test_already_alerted_transaction_is_not_alerted_again(): void
    {
        Queue::fake();

        config(['app.transaction_alert_threshold' => 100]);

        $user = $this->makeUser();
        Transaction::factory()->create([
            'account_id' => $user->account->id,
            'amount'     => '500.00',
            'alert_sent' => true,   // already sent
        ]);

        $job = new \App\Jobs\SyncAccountTransactions($user->account);
        $this->invokePrivateMethod($job, 'dispatchTransactionAlerts');

        Queue::assertNothingPushed();
    }

    // -------------------------------------------------------------------------
    // AccountStatusChanged notification
    // -------------------------------------------------------------------------

    public function test_notification_stores_correct_data(): void
    {
        Notification::fake();

        $user    = $this->makeUser();
        $account = $user->account;
        $account->status = 'frozen';

        $user->notify(new AccountStatusChanged($account, 'active'));

        Notification::assertSentTo($user, AccountStatusChanged::class, function ($notification) {
            return $notification->oldStatus === 'active'
                && $notification->account->status === 'frozen';
        });
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('client');
        Account::factory()->create(['user_id' => $user->id]);
        $user->load('account');
        return $user;
    }

    private function invokePrivateMethod(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);
        return $reflection->invoke($object, ...$args);
    }
}
