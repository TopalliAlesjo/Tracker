<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Listeners\NotifyTicketParticipants;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Mail\MailContent;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email immediata su un ticket. Va in coda (QUEUE_CONNECTION): il worker la invia.
 */
final class TicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Ticket eliminato prima dell'invio: l'email si scarta, senza un lavoro fallito. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Ticket $ticket,
        public string $event,
        public string $summary,
        public string $actorName,
        public ?int $noteId = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Controllo ripetuto all'invio: nel frattempo l'utente può aver perso l'accesso.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        $notifiable->refresh();

        if (! $notifiable->is_active) {
            return false;
        }

        $note = $this->noteId !== null ? TicketNote::query()->find($this->noteId) : null;

        return $note !== null
            ? ProjectPermissions::canViewNote($notifiable, $note)
            : ProjectPermissions::canViewTicket($notifiable, $this->ticket);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $note = $this->noteId !== null ? TicketNote::query()->find($this->noteId) : null;
        $url = $this->ticket->url().($note !== null ? '#c'.$note->id : '');

        $ticket = $this->ticket->loadMissing(['project', 'status', 'handler']);
        // Di un'anomalia nuova serve subito la descrizione; negli altri casi basta la nota.
        $body = $note !== null ? $note->body : ($this->event === 'ticket_created' ? $ticket->description : '');

        return (new MailMessage)
            ->subject(sprintf('[%s #%d] %s', $ticket->project->name, $ticket->id, $ticket->summary))
            ->action(__('Apri l\'anomalia'), $url)
            ->view(['mail.ticket', 'mail.text'], [
                'headline' => $this->summary,
                'ticket' => $ticket,
                'handler' => $ticket->handler !== null ? NotifyTicketParticipants::displayName($ticket->handler) : null,
                'body' => $body === '' ? null : MailContent::html($body),
                'bodyLabel' => $note === null ? __('Descrizione') : ($note->is_private ? __('Nota privata') : __('Nota')),
                'textLines' => array_values(array_filter([
                    $this->summary, $ticket->displayId().' '.$ticket->summary,
                    __('Stato: :status', ['status' => $ticket->status->label()]), MailContent::excerpt($body),
                ])),
            ]);
    }
}
