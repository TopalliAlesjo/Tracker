<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\TicketNote;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description(<<<'MD'
    Modifica il testo di una nota (le proprie, o di altri con il permesso). La versione
    precedente resta consultabile nelle versioni della nota.
    MD)]
#[IsIdempotent]
final class UpdateNote extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['note_id' => ['required', 'integer'], 'text' => ['required', 'string', 'max:65535']]);
        $user = $this->actor($request);
        $note = TicketNote::query()->with('ticket.project')->find($data['note_id']);
        if (! $note instanceof TicketNote || ! ProjectPermissions::canViewNote($user, $note)) {
            throw self::fail('note_id', 'Nota non trovata o non visibile.');
        }
        $note = $this->tickets->batch(fn () => $this->tickets->updateNote($user, $note, $data['text'], $note->is_private));

        return Response::structured(['note' => ['id' => $note->id, 'ticket' => $note->ticket_id, 'versions' => $note->revisions()->count()]]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'note_id' => $schema->integer()->description('Id della nota (in get-ticket → notes).')->required(),
            'text' => $schema->string()->description('Nuovo testo (Markdown).')->required(),
        ];
    }
}
