<?php

namespace App\Notifications;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TransactionAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Transaction $transaction,
        public readonly Account $account,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type'           => 'transaction_alert',
            'transaction_id' => $this->transaction->id,
            'account_number' => $this->account->account_number,
            'tx_type'        => $this->transaction->type,
            'amount'         => $this->transaction->amount,
            'balance_after'  => $this->transaction->balance_after,
            'currency'       => $this->transaction->currency,
            'description'    => $this->transaction->description,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sign    = $this->transaction->type === 'credit' ? '+' : '−';
        $amount  = number_format((float) $this->transaction->amount, 2);
        $balance = number_format((float) $this->transaction->balance_after, 2);

        return (new MailMessage)
            ->subject("Large {$this->transaction->type} on account {$this->account->account_number}")
            ->greeting("Hello {$notifiable->name},")
            ->line("A large transaction was recorded on your account {$this->account->account_number}.")
            ->line("**{$sign}{$this->transaction->currency} {$amount}** — {$this->transaction->description}")
            ->line("New balance: {$this->transaction->currency} {$balance}")
            ->line('If you did not authorise this transaction, please contact support immediately.');
    }
}
