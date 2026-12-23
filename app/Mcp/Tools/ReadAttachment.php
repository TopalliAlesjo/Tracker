<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Attachment;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Legge un allegato visibile all'utente: i file di testo e codice (log, txt, php, json…) come testo,
    le immagini (png, jpg, gif, webp fino a 5 MB) come immagine. Per gli altri tipi restituisce
    solo nome, tipo e dimensione. Gli id degli allegati sono in get-ticket → attachments.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class ReadAttachment extends TrackerTool
{
    private const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    public function handle(Request $request): Response
    {
        $data = $request->validate(['attachment_id' => ['required', 'integer']]);
        $user = $this->actor($request);
        $file = Attachment::query()->with(['ticket.project', 'note.ticket.project'])->find($data['attachment_id']);
        $visible = $file instanceof Attachment && $file->ticket !== null && ($file->note !== null
            ? ProjectPermissions::canViewNote($user, $file->note)
            : ProjectPermissions::canViewTicket($user, $file->ticket));
        if (! $visible) {
            throw self::fail('attachment_id', 'Allegato non trovato o non visibile.');
        }

        $kind = $file->previewKind();
        if ($kind === 'code') {
            $content = (string) Storage::disk(AttachmentStore::disk())->get($file->path);
            if (! str_contains($content, "\0")) {
                if (! mb_check_encoding($content, 'UTF-8')) {
                    $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
                }

                return Response::text(sprintf("File %s (%d byte, ticket #%d):\n\n%s", $file->filename, $file->size, $file->ticket_id, $content));
            }
        }
        if ($kind === 'image' && $file->size <= self::IMAGE_MAX_BYTES) {
            return Response::image((string) Storage::disk(AttachmentStore::disk())->get($file->path), (string) $file->mime);
        }

        return Response::text(sprintf('Il file %s (%s, %d byte, ticket #%d) non è leggibile come testo o immagine: si scarica da %s',
            $file->filename, $file->mime ?? 'tipo sconosciuto', $file->size, $file->ticket_id, route('attachments.download', $file)));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'attachment_id' => $schema->integer()->description('Id dell\'allegato.')->required(),
        ];
    }
}
