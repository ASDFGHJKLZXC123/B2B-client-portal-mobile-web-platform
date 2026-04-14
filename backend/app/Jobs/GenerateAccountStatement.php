<?php

namespace App\Jobs;

use App\Models\Document;
use App\Notifications\StatementReady;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateAccountStatement implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly Document $document) {}

    public function handle(): void
    {
        $this->document->update(['status' => 'processing']);

        try {
            $params  = $this->document->parameters;
            $from    = Carbon::parse($params['from'])->startOfDay();
            $to      = Carbon::parse($params['to'])->endOfDay();

            $user    = $this->document->user;
            $account = $this->document->account;

            $transactions = $account->transactions()
                ->whereBetween('created_at', [$from, $to])
                ->orderBy('created_at')
                ->get();

            $pdf = Pdf::loadView('documents.statement', [
                'document'     => $this->document,
                'user'         => $user,
                'account'      => $account,
                'transactions' => $transactions,
                'from'         => $from->format('M j, Y'),
                'to'           => $to->format('M j, Y'),
            ]);

            $path    = "documents/{$user->id}/{$this->document->id}.pdf";
            $content = $pdf->output();

            Storage::disk('local')->put($path, $content);

            $this->document->update([
                'status'          => 'ready',
                'file_disk'       => 'local',
                'file_path'       => $path,
                'file_size_bytes' => strlen($content),
                'expires_at'      => now()->addDays(30),
                'error'           => null,
            ]);

            $user->notify(new StatementReady($this->document->fresh()));

        } catch (Throwable $e) {
            $this->document->update([
                'status' => 'failed',
                'error'  => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
