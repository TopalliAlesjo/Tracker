<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Models\Ticket;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Collection;

/**
 * «Esaminate di recente» nella barra sotto il menu (last_visited_api.php):
 * le ultime 5 anomalie aperte dall'utente, la più recente per prima.
 */
final class RecentlyVisited
{
    public const COUNT = 5;

    public static function add(User $user, int $ticketId): void
    {
        // Ricaricando la stessa anomalia non c'è nulla da scrivere.
        if ((int) (((array) ($user->preferences['recent'] ?? []))[0] ?? 0) === $ticketId) {
            return;
        }
        $user->updatePreferences(function (array $preferences) use ($ticketId): array {
            $ids = array_values(array_diff((array) ($preferences['recent'] ?? []), [$ticketId]));
            array_unshift($ids, $ticketId);
            $preferences['recent'] = array_slice(array_map('intval', $ids), 0, self::COUNT);

            return $preferences;
        });
    }

    /**
     * Solo quelle che l'utente può ancora vedere, nell'ordine di visita.
     *
     * @return Collection<int, Ticket>
     */
    public static function tickets(User $user): Collection
    {
        $ids = array_map('intval', (array) ($user->preferences['recent'] ?? []));
        if ($ids === []) {
            return collect();
        }

        $tickets = ProjectPermissions::visibleTickets($user)->whereIn('tickets.id', $ids)->with('status')->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $tickets->get($id))->filter()->values();
    }
}
