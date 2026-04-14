<?php

namespace App\Jobs;

use App\Models\Report;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateDailyTransactionReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public array $backoff = [60, 300];

    public function __construct(
        public readonly Report $report,
        public readonly Carbon $date,
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new WithoutOverlapping("daily-report:{$this->date->format('Y-m-d')}")];
    }

    public function handle(): void
    {
        $this->report->update(['status' => 'processing']);

        try {
            $start = $this->date->copy()->startOfDay();
            $end   = $this->date->copy()->endOfDay();

            $rows = Transaction::with('account.user')
                ->whereBetween('created_at', [$start, $end])
                ->orderBy('created_at')
                ->get();

            $path = "reports/daily/{$this->date->format('Y/m/d')}/{$this->report->id}.csv";
            $csv  = $this->buildCsv($rows);

            Storage::disk('local')->put($path, $csv);

            $this->report->update([
                'status'          => 'ready',
                'file_disk'       => 'local',
                'file_path'       => $path,
                'file_size_bytes' => strlen($csv),
                'row_count'       => $rows->count(),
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

    private function buildCsv(\Illuminate\Support\Collection $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Date/Time', 'Account Number', 'User Name', 'User Email',
            'Type', 'Amount', 'Balance After', 'Currency', 'Reference', 'Description',
        ]);

        foreach ($rows as $tx) {
            fputcsv($handle, [
                $tx->created_at->toIso8601String(),
                $tx->account->account_number  ?? '',
                $tx->account->user->name      ?? '',
                $tx->account->user->email     ?? '',
                $tx->type,
                $tx->amount,
                $tx->balance_after,
                $tx->currency,
                $tx->reference ?? '',
                $tx->description ?? '',
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
