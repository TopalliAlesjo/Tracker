<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Support\Api\RestInput;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description(<<<'MD'
    Assegna un ticket a un utente (nome utente o "me") oppure lo toglie con "none".
    Gli assegnatari possibili sono in list-users. Se il ticket è ancora «nuovo» passa ad «assegnato»,
    come nell'interfaccia; se l'utente è assente con un sostituto, va al sostituto.
    MD)]
#[IsIdempotent]
final class AssignTicket extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'assign_to' => ['required', 'string']]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $ref = mb_strtolower(trim($data['assign_to']));
        $handler = match ($ref) {
            'none', '' => null,
            'me' => $user->id,
            default => RestInput::user($data['assign_to'], 'assign_to'),
        };
        if ($handler !== null && ! ProjectPermissions::usersAllowedIn([$ticket->project_id], 'tickets.assign')->contains('id', $handler)) {
            throw self::fail('assign_to', 'Questo utente non può essere assegnatario nel progetto (vedi list-users).');
        }

        $ticket = $this->tickets->assign($user, $ticket, $handler);

        return Response::structured(['ticket' => TicketPresenter::row($ticket->fresh(['project', 'category', 'status', 'handler', 'reporter']) ?? $ticket)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'assign_to' => $schema->string()->description('Nome utente, "me" oppure "none" per togliere l\'assegnazione.')->required(),
        ];
    }
}
