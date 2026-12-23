<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Qualcosa è successo su un ticket. Usato dalle notifiche; parte solo dopo il
 * commit della transazione (niente email per modifiche annullate).
 *
 * $event: ticket_created | ticket_updated | note_added.
 * $changes: per ticket_updated, campo => [vecchio, nuovo] (id o valori grezzi).
 */
final readonly class TicketActivity implements ShouldDispatchAfterCommit
{
    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    public function __construct(
        public string $event,
        public Ticket $ticket,
        public User $actor,
        public array $changes = [],
        public ?TicketNote $note = null,
    ) {}

    /** Le stesse modifiche senza la nota, per chi non può leggerla. */
    public function withoutNote(): self
    {
        return new self($this->event === 'ticket_created' ? 'ticket_created' : 'ticket_updated', $this->ticket, $this->actor, $this->changes);
    }
}
