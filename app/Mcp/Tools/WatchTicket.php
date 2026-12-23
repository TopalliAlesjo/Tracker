<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Segue un ticket (riceve le notifiche) o smette di seguirlo, per conto dell\'utente.')]
#[IsIdempotent]
final class WatchTicket extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'watch' => ['required', 'boolean']]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $this->tickets->setMonitor($user, $ticket, $user, (bool) $data['watch']);

        return Response::structured(['id' => $ticket->id, 'watching' => (bool) $data['watch']]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'watch' => $schema->boolean()->description('true per seguire, false per smettere.')->required(),
        ];
    }
}
