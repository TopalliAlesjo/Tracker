<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Riepilogo giornaliero: un'email con tutte le novità, raggruppate per ticket.
 */
final class DailyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{ticket_id: int, ticket_summary: string, project: string, lines: list<string>}>  $tickets
     */
    public function __construct(public array $tickets) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $count = count($this->tickets);
        $headline = trans_choice('{1} Un\'anomalia aggiornata|[2,*] :count anomalie aggiornate', $count);
        $lines = [__('Ciao :name,', ['name' => $notifiable->name]).' '.__('ecco cosa è cambiato dall\'ultimo riepilogo.')];
        foreach ($this->tickets as $ticket) {
            $lines[] = '['.$ticket['project'].' #'.$ticket['ticket_id'].'] '.$ticket['ticket_summary']."\n- ".implode("\n- ", $ticket['lines'])."\n".route('tickets.show', $ticket['ticket_id']);
        }

        return (new MailMessage)
            ->subject(__('Riepilogo di :app: :what', ['app' => config('app.name'), 'what' => mb_lcfirst($headline)]))
            ->action(__('Apri Tracker'), route('home'))
            ->view(['mail.digest', 'mail.text'], ['headline' => $headline, 'name' => $notifiable->name, 'tickets' => $this->tickets, 'textLines' => $lines]);
    }
}
