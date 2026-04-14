<?php

namespace App\Notifications;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StatementReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Document $document) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        $params = $this->document->parameters;
        return [
            'document_id' => $this->document->id,
            'type'        => 'statement_ready',
            'from'        => $params['from'] ?? null,
            'to'          => $params['to'] ?? null,
            'expires_at'  => $this->document->expires_at?->toIso8601String(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = $this->document->parameters;
        $from   = $params['from'] ?? '—';
        $to     = $params['to']   ?? '—';

        return (new MailMessage)
            ->subject('Your account statement is ready')
            ->greeting("Hello {$notifiable->name},")
            ->line("Your account statement for {$from} to {$to} has been generated and is ready to download.")
            ->line("The download link will expire on {$this->document->expires_at?->format('M j, Y')}.")
            ->action('Download Statement', url('/api/v1/documents/' . $this->document->id . '/download'))
            ->line('If you did not request this statement, you can ignore this message.');
    }
}
