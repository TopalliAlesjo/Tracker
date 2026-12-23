<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Models\NoteRevision;
use App\Models\TicketNote;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Restituisce tutte le versioni del testo di una nota, dalla prima (originale) all'attuale,
    con autore e data. Serve per vedere cosa è cambiato o per recuperare un testo sovrascritto
    (per ripristinarlo usa update-note con il testo della versione voluta).
    Le vede chi ha il permesso «notes.revisions» o l'autore della nota.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class GetNoteVersions extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['note_id' => ['required', 'integer']]);
        $user = $this->actor($request);
        $note = TicketNote::query()->with('ticket.project')->find($data['note_id']);
        if (! $note instanceof TicketNote || ! ProjectPermissions::canViewNote($user, $note)) {
            throw self::fail('note_id', 'Nota non trovata o non visibile.');
        }
        if (! ProjectPermissions::canViewNoteRevisions($user, $note)) {
            throw self::fail('note_id', 'Non puoi vedere le versioni di questa nota (serve il permesso «notes.revisions»).');
        }

        $versions = $note->revisions()->with('user')->get();

        return Response::structured([
            'note_id' => $note->id,
            'ticket' => $note->ticket_id,
            'current_text' => $note->body,
            'versions' => $versions->isEmpty()
                ? [['number' => 1, 'author' => $note->user->username, 'date' => TicketPresenter::date($note->created_at), 'text' => $note->body, 'current' => true]]
                : $versions->values()->map(fn (NoteRevision $r, int $i): array => [
                    'number' => $i + 1,
                    'author' => $r->user?->username,
                    'date' => TicketPresenter::date($r->created_at),
                    'text' => $r->body,
                    'current' => $i === $versions->count() - 1,
                ])->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'note_id' => $schema->integer()->description('Id della nota (in get-ticket → notes).')->required(),
        ];
    }
}
