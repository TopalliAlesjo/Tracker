<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketActivity;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAlert;
use App\Notifications\TicketNotification;
use App\Support\Formatting\Mentions;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;

/**
 * Decide chi avvisare e come (subito, nel riepilogo giornaliero o mai), secondo
 * le preferenze di ciascuno. Non avvisa chi ha fatto la modifica, gli utenti
 * disattivati né chi non può vedere il ticket o la nota.
 */
final class NotifyTicketParticipants
{
    use Localizable;

    public function handle(TicketActivity $activity): void
    {
        if (! config('tracker.notifications.enabled')) {
            return;
        }

        $ticket = $activity->ticket->fresh(['project', 'status']) ?? $activity->ticket;
        $events = $this->events($activity, $ticket);
        // Chi non può leggere la nota privata riceve comunque l'avviso delle modifiche salvate insieme.
        $withoutNote = $activity->note !== null && $activity->note->is_private && $activity->changes !== []
            ? $this->events($activity->withoutNote(), $ticket) : [];

        $users = User::query()->whereIn('id', array_keys($events + $withoutNote))->where('is_active', true)->get();

        foreach ($users as $user) {
            $note = $activity->note;
            $event = $events[$user->id] ?? null;
            if ($note !== null && ! ProjectPermissions::canViewNote($user, $note)) {
                $note = null;
                $event = $withoutNote[$user->id] ?? null;
            }

            if ($event === null || $user->notificationMode($event) === 'never' || ! ProjectPermissions::canViewTicket($user, $ticket)) {
                continue;
            }

            // L'avviso è scritto nella lingua di chi lo riceve.
            $summary = $this->withLocale($user->preferredLocale(), fn (): string => $this->summary($event, $activity));
            self::deliver($user, $ticket, $event, $summary, self::displayName($activity->actor), $note?->id);
        }
    }

    /**
     * Chi avvisare e per quale evento, prima dei controlli di visibilità.
     *
     * @return array<int, string>
     */
    private function events(TicketActivity $activity, Ticket $ticket): array
    {
        /** @var array<int, string> $events user id => evento (il primo vince: menzione > assegnazione > altri) */
        $events = [];

        // Menzioni nuove: tutto il testo del ticket appena creato, la nota, e della
        // descrizione modificata solo chi prima non era menzionato.
        $usernames = [];
        if ($activity->event === 'ticket_created') {
            $usernames = Mentions::usernames($ticket->description."\n".$ticket->steps_to_reproduce."\n".$ticket->additional_info);
        } elseif (isset($activity->changes['description'])) {
            [$before, $after] = $activity->changes['description'];
            $usernames = array_values(array_diff(Mentions::usernames((string) $after), Mentions::usernames((string) $before)));
        }
        if ($activity->note !== null) {
            $usernames = [...$usernames, ...Mentions::usernames($activity->note->body)];
        }
        foreach ($this->mentioned(array_values(array_unique($usernames))) as $user) {
            $events[$user->id] ??= 'mentioned';
        }

        if (isset($activity->changes['handler_id']) && $ticket->handler_id !== null) {
            $events[$ticket->handler_id] ??= 'assigned';
        }
        // Chi diventa collaboratore riceve l'avviso come un'assegnazione.
        if (isset($activity->changes['collaborator']) && is_int($activity->changes['collaborator'][1])) {
            $events[$activity->changes['collaborator'][1]] ??= 'assigned';
        }
        if ($activity->event === 'ticket_created' && $ticket->handler_id !== null) {
            $events[$ticket->handler_id] ??= 'assigned';
        }

        $participants = $this->participants($ticket);

        if ($activity->note !== null) {
            foreach ($participants as $id) {
                $events[$id] ??= 'note_added';
            }
        }

        // Alla creazione il passaggio automatico in «assegnata» non è una novità a parte.
        if (isset($activity->changes['status_id']) && $activity->event !== 'ticket_created') {
            foreach ($participants as $id) {
                $events[$id] ??= 'status_changed';
            }
        }

        // Altri campi modificati (riassunto, priorità, campi personalizzati…).
        if ($activity->event === 'ticket_updated' && array_diff(array_keys($activity->changes), ['status_id', 'handler_id', 'collaborator']) !== []) {
            foreach ($participants as $id) {
                $events[$id] ??= 'ticket_updated';
            }
        }

        if ($activity->event === 'ticket_created') {
            foreach (ProjectPermissions::usersWithAccessTo($ticket->project)->pluck('id') as $id) {
                $events[(int) $id] ??= 'ticket_created';
            }
        }

        unset($events[$activity->actor->id]);

        return $events;
    }

    /**
     * Un avviso a un utente secondo la sua scelta per l'evento: campanella
     * sempre (salvo «mai»), email subito o nel riepilogo giornaliero.
     */
    public static function deliver(User $user, Ticket $ticket, string $event, string $summary, string $actorName, ?int $noteId = null): void
    {
        $mode = $user->notificationMode($event);
        if ($mode === 'never') {
            return;
        }

        $user->notify(new TicketAlert($ticket, $event, $summary, $noteId));

        if ($mode === 'digest') {
            DB::table('notification_digest_items')->insert([
                'user_id' => $user->id,
                'ticket_id' => $ticket->id,
                'event' => $event,
                'summary' => mb_substr($summary, 0, 255),
                'created_at' => now(),
            ]);
        } elseif ($mode === 'immediate') {
            $user->notify(new TicketNotification($ticket, $event, $summary, $actorName, $noteId));
        }
    }

    /**
     * @return list<int>
     */
    private function participants(Ticket $ticket): array
    {
        $ids = $ticket->watchers()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $ids[] = $ticket->reporter_id;

        if ($ticket->handler_id !== null) {
            $ids[] = $ticket->handler_id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<string>  $usernames
     * @return iterable<User>
     */
    private function mentioned(array $usernames): iterable
    {
        return $usernames === [] ? [] : User::query()->whereIn('username', $usernames)->get();
    }

    private function summary(string $event, TicketActivity $activity): string
    {
        $actor = self::displayName($activity->actor);

        return match ($event) {
            'mentioned' => __(':actor ti ha menzionato', ['actor' => $actor]),
            'assigned' => __(':actor ti ha assegnato il ticket', ['actor' => $actor]),
            'note_added' => __(':actor ha aggiunto una nota', ['actor' => $actor]),
            'status_changed' => __(':actor ha portato il ticket in «:status»', ['actor' => $actor, 'status' => $activity->ticket->status->label()]),
            'ticket_created' => __(':actor ha aperto un nuovo ticket', ['actor' => $actor]),
            'ticket_updated' => __(':actor ha modificato il ticket', ['actor' => $actor]),
            default => $event,
        };
    }

    /**
     * Nome mostrato nelle email: il nome, o il nome utente se è vuoto.
     */
    public static function displayName(User $user): string
    {
        return $user->name !== '' ? $user->name : $user->username;
    }
}
