<?php

namespace Tests\Feature;

use App\Jobs\GenerateAccountStatement;
use App\Models\Account;
use App\Models\Document;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\StatementReady;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Request statement
    // -------------------------------------------------------------------------

    public function test_client_can_request_a_statement(): void
    {
        Queue::fake();
        $user = $this->makeUser();

        $this->actingAs($user, 'api')
             ->postJson('/api/v1/documents/statements', [
                 'from' => '2026-01-01',
                 'to'   => '2026-01-31',
             ])
             ->assertStatus(202)
             ->assertJsonPath('data.status', 'pending')
             ->assertJsonPath('data.type', 'statement');

        Queue::assertPushed(GenerateAccountStatement::class);
    }

    public function test_statement_request_requires_valid_date_range(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user, 'api')
             ->postJson('/api/v1/documents/statements', [
                 'from' => '2026-02-01',
                 'to'   => '2026-01-01',   // to before from
             ])
             ->assertUnprocessable();
    }

    public function test_user_without_account_gets_422(): void
    {
        Queue::fake();
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('client');

        $this->actingAs($user, 'api')
             ->postJson('/api/v1/documents/statements', [
                 'from' => '2026-01-01',
                 'to'   => '2026-01-31',
             ])
             ->assertUnprocessable();
    }

    // -------------------------------------------------------------------------
    // List documents
    // -------------------------------------------------------------------------

    public function test_client_sees_only_their_own_documents(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();

        Document::factory()->count(3)->create(['user_id' => $userA->id, 'account_id' => $userA->account->id]);
        Document::factory()->count(2)->create(['user_id' => $userB->id, 'account_id' => $userB->account->id]);

        $this->actingAs($userA, 'api')
             ->getJson('/api/v1/documents')
             ->assertOk()
             ->assertJsonCount(3, 'data');
    }

    // -------------------------------------------------------------------------
    // Download
    // -------------------------------------------------------------------------

    public function test_download_returns_409_when_document_not_ready(): void
    {
        $user = $this->makeUser();
        $doc  = Document::factory()->create([
            'user_id'    => $user->id,
            'account_id' => $user->account->id,
            'status'     => 'pending',
        ]);

        $this->actingAs($user, 'api')
             ->get("/api/v1/documents/{$doc->id}/download")
             ->assertStatus(409);
    }

    public function test_download_returns_410_when_document_expired(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/1/test.pdf', 'dummy');

        $user = $this->makeUser();
        $doc  = Document::factory()->create([
            'user_id'         => $user->id,
            'account_id'      => $user->account->id,
            'status'          => 'ready',
            'file_disk'       => 'local',
            'file_path'       => 'documents/1/test.pdf',
            'expires_at'      => now()->subDay(),
        ]);

        $this->actingAs($user, 'api')
             ->get("/api/v1/documents/{$doc->id}/download")
             ->assertStatus(410);
    }

    public function test_other_user_cannot_download_document(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/1/doc.pdf', 'dummy');

        $owner   = $this->makeUser();
        $intruder = $this->makeUser();

        $doc = Document::factory()->create([
            'user_id'    => $owner->id,
            'account_id' => $owner->account->id,
            'status'     => 'ready',
            'file_disk'  => 'local',
            'file_path'  => 'documents/1/doc.pdf',
            'expires_at' => now()->addDays(30),
        ]);

        $this->actingAs($intruder, 'api')
             ->get("/api/v1/documents/{$doc->id}/download")
             ->assertForbidden();
    }

    // -------------------------------------------------------------------------
    // GenerateAccountStatement job
    // -------------------------------------------------------------------------

    public function test_job_marks_document_ready_and_stores_file(): void
    {
        Storage::fake('local');
        Notification::fake();

        $user = $this->makeUser();

        // Seed some transactions in the date range
        Transaction::factory()->count(3)->create([
            'account_id' => $user->account->id,
            'created_at' => '2026-01-15',
        ]);

        $doc = Document::factory()->create([
            'user_id'    => $user->id,
            'account_id' => $user->account->id,
            'status'     => 'pending',
            'parameters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        ]);

        (new GenerateAccountStatement($doc))->handle();

        $doc->refresh();

        $this->assertEquals('ready', $doc->status);
        $this->assertNotNull($doc->file_path);
        $this->assertNotNull($doc->expires_at);
        Storage::disk('local')->assertExists($doc->file_path);
    }

    public function test_job_sends_statement_ready_notification(): void
    {
        Storage::fake('local');
        Notification::fake();

        $user = $this->makeUser();

        $doc = Document::factory()->create([
            'user_id'    => $user->id,
            'account_id' => $user->account->id,
            'status'     => 'pending',
            'parameters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        ]);

        (new GenerateAccountStatement($doc))->handle();

        Notification::assertSentTo($user, StatementReady::class);
    }

    public function test_job_marks_document_failed_on_error(): void
    {
        Notification::fake();

        $user = $this->makeUser();

        // Document with an account that has been deleted — will cause the job to fail
        $doc = Document::factory()->create([
            'user_id'    => $user->id,
            'account_id' => null,           // will cause null access in the job
            'status'     => 'pending',
            'parameters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        ]);

        // Force a failure by setting invalid parameters
        $doc->parameters = ['from' => 'not-a-date', 'to' => 'also-not-a-date'];
        $doc->save();

        try {
            (new GenerateAccountStatement($doc))->handle();
        } catch (\Throwable) {}

        $this->assertEquals('failed', $doc->fresh()->status);
        $this->assertNotNull($doc->fresh()->error);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('client');
        Account::factory()->create(['user_id' => $user->id]);
        return $user;
    }
}
