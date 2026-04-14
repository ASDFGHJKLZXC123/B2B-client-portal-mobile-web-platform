<?php

namespace App\Jobs;

use App\Models\Account;
use App\Models\Report;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateMonthlyAccountSummaryReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public array $backoff = [60, 300];

    public function __construct(
        public readonly Report $report,
        public readonly Carbon $month,  // first day of the target month
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new WithoutOverlapping("monthly-report:{$this->month->format('Y-m')}")];
    }

    public function handle(): void
    {
        $this->report->update(['status' => 'processing']);

        try {
            $start = $this->month->copy()->startOfMonth();
            $end   = $this->month->copy()->endOfMonth();

            // Aggregate per account using a single query
            $aggregates = DB::table('transactions')
                ->join('accounts', 'transactions.account_id', '=', 'accounts.id')
                ->leftJoin('users', 'accounts.user_id', '=', 'users.id')
                ->whereBetween('transactions.created_at', [$start, $end])
                ->selectRaw("
                    accounts.id              as account_id,
                    accounts.account_number,
                    accounts.balance         as current_balance,
                    accounts.currency,
                    accounts.status,
                    users.name               as user_name,
                    users.email              as user_email,
                    COUNT(transactions.id)   as tx_count,
                    SUM(CASE WHEN transactions.type = 'credit' THEN transactions.amount ELSE 0 END) as total_credits,
                    SUM(CASE WHEN transactions.type = 'debit'  THEN transactions.amount ELSE 0 END) as total_debits
                ")
                ->groupBy('accounts.id', 'accounts.account_number', 'accounts.balance', 'accounts.currency', 'accounts.status', 'users.name', 'users.email')
                ->orderBy('accounts.account_number')
                ->get();

            $path = "reports/monthly/{$this->month->format('Y/m')}/{$this->report->id}.csv";
            $csv  = $this->buildCsv($aggregates, $start, $end);

            Storage::disk('local')->put($path, $csv);

            $this->report->update([
                'status'          => 'ready',
                'file_disk'       => 'local',
                'file_path'       => $path,
                'file_size_bytes' => strlen($csv),
                'row_count'       => $aggregates->count(),
                'error'           => null,
            ]);

        } catch (Throwable $e) {
            $this->report->update([
                'status' => 'failed',
                'error'  => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function buildCsv(\Illuminate\Support\Collection $rows, Carbon $start, Carbon $end): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, ["Monthly Account Summary — {$start->format('F Y')}"]);
        fputcsv($handle, ["Generated: " . now()->toIso8601String()]);
        fputcsv($handle, []);   // blank separator row

        fputcsv($handle, [
            'Account Number', 'User Name', 'User Email', 'Status', 'Currency',
            'Total Credits', 'Total Debits', 'Net Movement', 'Transaction Count', 'Current Balance',
        ]);

        foreach ($rows as $row) {
            $net = (float) $row->total_credits - (float) $row->total_debits;
            fputcsv($handle, [
                $row->account_number,
                $row->user_name  ?? '',
                $row->user_email ?? '',
                $row->status,
                $row->currency,
                number_format((float) $row->total_credits, 2, '.', ''),
                number_format((float) $row->total_debits,  2, '.', ''),
                number_format($net, 2, '.', ''),
                $row->tx_count,
                number_format((float) $row->current_balance, 2, '.', ''),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
