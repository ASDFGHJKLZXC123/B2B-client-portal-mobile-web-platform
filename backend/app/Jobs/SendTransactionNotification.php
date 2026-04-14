<?php

namespace App\Jobs;

use App\Models\Account;
use App\Models\Transaction;
use App\Notifications\TransactionAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTransactionNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries  = 3;
    public array $backoff = [30, 120];

    public function __construct(
        public readonly Account $account,
        public readonly Transaction $transaction,
    ) {}

    public function handle(): void
    {
        $user = $this->account->user;

        if (! $user) {
            return;
        }

        $user->notify(new TransactionAlert($this->transaction, $this->account));
    }
}
