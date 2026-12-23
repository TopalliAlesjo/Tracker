<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Events\TicketActivity;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Raccoglie gli eventi sui ticket durante un salvataggio (batch()) e alla fine
 * ne lancia uno solo per ticket: «modifica + assegnazione + cambio stato +
 * nota» dallo stesso modulo diventa una sola email per destinatario.
 *
 * Fuori da batch() gli eventi partono subito (dopo il commit, vedi TicketActivity).
 * Vive quanto la richiesta (binding «scoped»).
 */
final class ActivityRecorder
{
    private int $depth = 0;

    /** @var list<TicketActivity> */
    private array $pending = [];

    public function record(TicketActivity $activity): void
    {
        if ($this->depth === 0) {
            event($activity);

            return;
        }

        $this->pending[] = $activity;
    }

    /**
     * Esegue $work in una transazione; gli eventi registrati partono uniti alla fine,
     * e solo se la transazione va a buon fine.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function batch(Closure $work): mixed
    {
        $this->depth++;

        try {
            $result = DB::transaction($work);
        } catch (Throwable $e) {
            $this->depth--;
            if ($this->depth === 0) {
                $this->pending = [];
            }

            throw $e;
        }

        $this->depth--;
        if ($this->depth === 0) {
            $pending = $this->pending;
            $this->pending = [];
            foreach (self::merge($pending) as $activity) {
                event($activity);
            }
        }

        return $result;
    }

    /**
     * Un evento per ticket: creato se è stato creato, altrimenti «nota» se c'è una
     * nota, altrimenti «modificato»; campi cambiati uniti (primo valore vecchio,
     * ultimo valore nuovo).
     *
     * @param  list<TicketActivity>  $activities
     * @return list<TicketActivity>
     */
    public static function merge(array $activities): array
    {
        /** @var array<int, list<TicketActivity>> $byTicket */
        $byTicket = [];
        foreach ($activities as $activity) {
            $byTicket[$activity->ticket->id][] = $activity;
        }

        $merged = [];
        foreach ($byTicket as $group) {
            $last = $group[count($group) - 1];
            $created = false;
            $note = null;
            $changes = [];

            foreach ($group as $activity) {
                $created = $created || $activity->event === 'ticket_created';
                $note = $activity->note ?? $note;
                foreach ($activity->changes as $field => [$old, $new]) {
                    $changes[$field] = [array_key_exists($field, $changes) ? $changes[$field][0] : $old, $new];
                }
            }

            $event = $created ? 'ticket_created' : ($note !== null ? 'note_added' : 'ticket_updated');
            $merged[] = new TicketActivity($event, $last->ticket, $group[0]->actor, $changes, $note);
        }

        return $merged;
    }
}
