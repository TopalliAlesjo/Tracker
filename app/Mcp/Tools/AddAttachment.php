<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'MD'
    Allega un file a un ticket: `text` per contenuti testuali (log, codice, csv) oppure
    `content_base64` per file binari. Valgono le stesse regole dei caricamenti (estensioni
    vietate e dimensione massima).
    MD)]
final class AddAttachment extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets, private readonly AttachmentStore $store) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:200'],
            'text' => ['required_without:content_base64', 'nullable', 'string'],
            'content_base64' => ['required_without:text', 'nullable', 'string'],
        ], [
            'text.required_without' => 'Indica il contenuto del file: text per i file di testo oppure content_base64 per quelli binari.',
            'content_base64.required_without' => 'Indica il contenuto del file: text per i file di testo oppure content_base64 per quelli binari.',
        ]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        if (! ProjectPermissions::can($user, $ticket->project, 'attachments.upload')) {
            throw self::fail('id', 'Non puoi allegare file in questo progetto.');
        }
        $content = isset($data['content_base64']) && $data['content_base64'] !== '' ? base64_decode($data['content_base64'], true) : (string) ($data['text'] ?? '');
        if ($content === false) {
            throw self::fail('content_base64', 'Il contenuto non è base64 valido.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'mcp');
        file_put_contents($path, $content);
        try {
            $file = new UploadedFile($path, $data['filename'], null, null, true);
            $attachment = $this->tickets->batch(fn () => $this->tickets->attach($user, $ticket, $file, $this->store));
        } finally {
            @unlink($path);
        }

        return Response::structured(['attachment' => ['id' => $attachment->id, 'filename' => $attachment->filename, 'size' => $attachment->size]]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'filename' => $schema->string()->description('Nome del file con estensione (es. errore.log).')->required(),
            'text' => $schema->string()->description('Contenuto testuale del file.'),
            'content_base64' => $schema->string()->description('Contenuto binario in base64.'),
        ];
    }
}
