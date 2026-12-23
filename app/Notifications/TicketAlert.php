<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Notifications\Notification;

/**
 * Avviso nella campanella di Tracker (notifiche in app), indipendente dalle email.
 */
final class TicketAlert extends Notification
{
    public function __construct(
        private readonly Ticket $ticket,
        private readonly string $event,
        private readonly string $summary,
        private readonly ?int $noteId = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'ticket_id' => $this->ticket->id,
            'ticket' => $this->ticket->displayId().': '.$this->ticket->summary,
            'event' => $this->event,
            'text' => $this->summary,
            'note_id' => $this->noteId,
        ];
    }
}
