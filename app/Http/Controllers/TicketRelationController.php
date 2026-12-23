<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * bug_relationship_add.php e bug_relationship_delete.php.
 */
final class TicketRelationController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function store(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        [$type, $isSource] = TicketRelation::LEGACY_TYPES[$request->integer('rel_type', 1)] ?? TicketRelation::LEGACY_TYPES[1];

        $ids = array_filter(array_map('intval', preg_split('/[\s,|]+/', $request->string('dest_bug_id')->toString()) ?: []));
        if ($ids === []) {
            throw ValidationException::withMessages(['dest_bug_id' => __('Inserisci il numero dell\'anomalia da collegare.')]);
        }

        // Tutte o nessuna: un numero sbagliato non lascia collegate solo le precedenti.
        $this->tickets->batch(function () use ($user, $issue, $ids, $type, $isSource): void {
            foreach (array_unique($ids) as $id) {
                $other = ProjectPermissions::visibleTickets($user)->whereKey($id)->first()
                    ?? throw ValidationException::withMessages(['dest_bug_id' => __('Anomalia :id non trovata.', ['id' => $id])]);
                $isSource
                    ? $this->tickets->addRelation($user, $issue, $other, $type)
                    : $this->tickets->addRelation($user, $other, $issue, $type, $issue);
            }
        });

        return redirect()->to(route('tickets.show', $issue).'#relationships');
    }

    public function destroy(Request $request, int $ticket, TicketRelation $relation): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->removeRelation($user, $issue, $relation);

        return redirect()->to(route('tickets.show', $issue).'#relationships');
    }

    private function visible(User $user, int $id): Ticket
    {
        /** @var Ticket */
        return ProjectPermissions::visibleTickets($user)->whereKey($id)->with('project')->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
