<?php

namespace Tests\Feature;

use App\Jobs\GenerateDailyTransactionReport;
use App\Jobs\GenerateMonthlyAccountSummaryReport;
use App\Models\Account;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Admin trigger
    // -------------------------------------------------------------------------

    public function test_admin_can_trigger_daily_report(): void
    {
        Queue::fake();

        $admin = $this->makeStaff('admin');

        $this->actingAs($admin)
             ->post(route('admin.reports.generate'), [
                 'type' => 'daily_transactions',
                 'date' => '2026-04-12',
             ])
             ->assertRedirect();

        Queue::assertPushed(GenerateDailyTransactionReport::class);
        $this->assertDatabaseHas('reports', [
            'type'         => 'daily_transactions',
            'status'       => 'pending',
            'generated_by' => $admin->id,
        ]);
    }

    public function test_admin_can_trigger_monthly_summary_report(): void
    {
        Queue::fake();

        $admin = $this->makeStaff('admin');

        $this->actingAs($admin)
             ->post(route('admin.reports.generate'), [
                 'type'  => 'monthly_summary',
                 'month' => '2026-03',
             ])
             ->assertRedirect();

        Queue::assertPushed(GenerateMonthlyAccountSummaryReport::class);
    }

    public function test_manager_can_trigger_report(): void
    {
        Queue::fake();

        $manager = $this->makeStaff('manager');

        $this->actingAs($manager)
             ->post(route('admin.reports.generate'), [
                 'type' => 'daily_transactions',
                 'date' => '2026-04-12',
             ])
             ->assertRedirect();

        Queue::assertPushed(GenerateDailyTransactionReport::class);
    }

    public function test_client_cannot_trigger_report(): void
    {
        Queue::fake();

        $client = User::factory()->create(['is_active' => true]);
        $client->assignRole('client');

        $this->actingAs($client)
             ->post(route('admin.reports.generate'), [
                 'type' => 'daily_transactions',
                 'date' => '2026-04-12',
             ])
             ->assertRedirect(route('admin.login'));
    }

    // -------------------------------------------------------------------------
    // GenerateDailyTransactionReport job
    // -------------------------------------------------------------------------

    public function test_daily_report_job_creates_csv_file(): void
    {
        Storage::fake('local');

        $this->seedTransactions('2026-04-12', 5);

        $report = $this->pendingReport('daily_transactions', ['date' => '2026-04-12']);

        (new GenerateDailyTransactionReport($report, Carbon::parse('2026-04-12')))->handle();

        $report->refresh();

        $this->assertEquals('ready', $report->status);
        $this->assertEquals(5, $report->row_count);
        $this->assertNotNull($report->file_path);
        Storage::disk('local')->assertExists($report->file_path);
    }

    public function test_daily_report_csv_contains_headers(): void
    {
        Storage::fake('local');

        $this->seedTransactions('2026-04-10', 2);
        $report = $this->pendingReport('daily_transactions', ['date' => '2026-04-10']);

        (new GenerateDailyTransactionReport($report, Carbon::parse('2026-04-10')))->handle();

        $content = Storage::disk('local')->get($report->fresh()->file_path);
        $this->assertStringContainsString('Account Number', $content);
        $this->assertStringContainsString('Type', $content);
        $this->assertStringContainsString('Amount', $content);
    }

    public function test_daily_report_with_no_transactions_produces_empty_csv(): void
    {
        Storage::fake('local');

        $report = $this->pendingReport('daily_transactions', ['date' => '2020-01-01']);

        (new GenerateDailyTransactionReport($report, Carbon::parse('2020-01-01')))->handle();

        $report->refresh();
        $this->assertEquals('ready', $report->status);
        $this->assertEquals(0, $report->row_count);
    }

    // -------------------------------------------------------------------------
    // GenerateMonthlyAccountSummaryReport job
    // -------------------------------------------------------------------------

    public function test_monthly_report_job_creates_csv_file(): void
    {
        Storage::fake('local');

        $this->seedTransactions('2026-03-15', 10);

        $report = $this->pendingReport('monthly_summary', ['month' => '2026-03']);
        $month  = Carbon::parse('2026-03-01');

        (new GenerateMonthlyAccountSummaryReport($report, $month))->handle();

        $report->refresh();

        $this->assertEquals('ready', $report->status);
        $this->assertNotNull($report->file_path);
        Storage::disk('local')->assertExists($report->file_path);
    }

    public function test_monthly_report_csv_contains_aggregated_totals(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $user->assignRole('client');
        $account = Account::factory()->create(['user_id' => $user->id]);

        Transaction::factory()->create([
            'account_id' => $account->id,
            'type'       => 'credit',
            'amount'     => '1000.00',
            'created_at' => '2026-03-10',
        ]);
        Transaction::factory()->create([
            'account_id' => $account->id,
            'type'       => 'debit',
            'amount'     => '250.00',
            'created_at' => '2026-03-20',
        ]);

        $report = $this->pendingReport('monthly_summary', ['month' => '2026-03']);
        $month  = Carbon::parse('2026-03-01');

        (new GenerateMonthlyAccountSummaryReport($report, $month))->handle();

        $content = Storage::disk('local')->get($report->fresh()->file_path);
        $this->assertStringContainsString('1000.00', $content);
        $this->assertStringContainsString('250.00', $content);
    }

    // -------------------------------------------------------------------------
    // Download
    // -------------------------------------------------------------------------

    public function test_admin_can_download_ready_report(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('reports/test.csv', "a,b,c\n1,2,3\n");

        $admin  = $this->makeStaff('admin');
        $report = Report::factory()->create([
            'type'      => 'daily_transactions',
            'status'    => 'ready',
            'file_disk' => 'local',
            'file_path' => 'reports/test.csv',
            'parameters'=> ['date' => '2026-04-12'],
        ]);

        $this->actingAs($admin)
             ->get(route('admin.reports.download', $report))
             ->assertOk()
             ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_download_of_pending_report_returns_409(): void
    {
        $admin  = $this->makeStaff('admin');
        $report = Report::factory()->create([
            'status' => 'pending',
            'parameters' => ['date' => '2026-04-12'],
        ]);

        $this->actingAs($admin)
             ->get(route('admin.reports.download', $report))
             ->assertStatus(409);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeStaff(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        return $user;
    }

    private function pendingReport(string $type, array $params): Report
    {
        return Report::factory()->create([
            'type'       => $type,
            'status'     => 'pending',
            'parameters' => $params,
        ]);
    }

    private function seedTransactions(string $date, int $count): void
    {
        $user    = User::factory()->create();
        $user->assignRole('client');
        $account = Account::factory()->create(['user_id' => $user->id]);

        Transaction::factory()->count($count)->create([
            'account_id' => $account->id,
            'created_at' => $date,
        ]);
    }
}
