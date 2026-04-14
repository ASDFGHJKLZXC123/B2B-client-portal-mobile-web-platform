<?php

namespace App\Notifications;

use App\Models\Account;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Account $account,
        public readonly string $oldStatus,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type'           => 'account_status_changed',
            'account_number' => $this->account->account_number,
            'old_status'     => $this->oldStatus,
            'new_status'     => $this->account->status,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $newStatus = ucfirst($this->account->status);

        $message = (new MailMessage)
            ->subject("Account {$this->account->account_number} status changed to {$newStatus}")
            ->greeting("Hello {$notifiable->name},")
            ->line("The status of account {$this->account->account_number} has changed from **{$this->oldStatus}** to **{$newStatus}**.");

        if ($this->account->status === 'frozen') {
            $message->line('Your account has been temporarily frozen. No transactions can be processed. Please contact support for assistance.');
        } elseif ($this->account->status === 'closed') {
            $message->line('Your account has been permanently closed.');
        } else {
            $message->line('Your account is now active and available for transactions.');
        }

        return $message;
    }
}
