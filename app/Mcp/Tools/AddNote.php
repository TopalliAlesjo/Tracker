<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'MD'
    Aggiunge una nota a un ticket (Markdown, #123 per citare un ticket, @utente per menzionare).
    `private` la rende visibile solo ai ruoli autorizzati (se l'utente non può, resta pubblica).
    `time_minutes` registra il tempo impiegato, se il tracciamento è attivo.
    MD)]
final class AddNote extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'text' => ['required', 'string', 'max:65535'],
            'private' => ['sometimes', 'boolean'],
            'time_minutes' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $note = $this->tickets->batch(fn () => $this->tickets->addNote($user, $ticket, $data['text'], (bool) ($data['private'] ?? false), minutes: (int) ($data['time_minutes'] ?? 0)));

        $requested = (int) ($data['time_minutes'] ?? 0);

        return Response::structured([
            'note' => ['id' => $note->id, 'private' => $note->is_private, 'time_minutes' => $note->time_minutes, 'created_at' => TicketPresenter::date($note->created_at)],
            'warnings' => array_values(array_filter([
                ($data['private'] ?? false) && ! $note->is_private ? 'Non puoi scrivere note private in questo progetto: la nota è pubblica.' : null,
                $requested > 0 && $note->time_minutes === 0 ? 'Il tracciamento del tempo non è attivo: i minuti non sono stati registrati.' : null,
            ])),
            'url' => route('tickets.show', $ticket).'#c'.$note->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'text' => $schema->string()->description('Testo della nota (Markdown).')->required(),
            'private' => $schema->boolean()->description('Nota privata.'),
            'time_minutes' => $schema->integer()->min(0)->description('Minuti di lavoro da registrare.'),
        ];
    }
}
