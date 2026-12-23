<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Tag;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description(<<<'MD'
    Aggiunge o toglie etichette a un ticket. Le etichette nuove si creano se l'utente può farlo.
    Restituisce le etichette del ticket dopo la modifica.
    MD)]
#[IsIdempotent]
final class ManageTags extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'add' => ['sometimes', 'array'],
            'add.*' => ['string', 'max:100', 'not_regex:/,/'],
            'remove' => ['sometimes', 'array'],
            'remove.*' => ['string'],
        ]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);

        $this->tickets->batch(function () use ($user, $ticket, $data): void {
            if (($data['add'] ?? []) !== []) {
                $this->tickets->attachTags($user, $ticket, implode(',', $data['add']));
            }
            foreach ($data['remove'] ?? [] as $name) {
                $tag = $ticket->tags()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->first();
                if (! $tag instanceof Tag) {
                    throw self::fail('remove', sprintf('Il ticket non ha l\'etichetta «%s».', $name));
                }
                $this->tickets->detachTag($user, $ticket, $tag);
            }
        });

        return Response::structured(['id' => $ticket->id, 'tags' => $ticket->tags()->orderBy('name')->pluck('name')->all()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'add' => $schema->array()->items($schema->string())->description('Etichette da aggiungere.'),
            'remove' => $schema->array()->items($schema->string())->description('Etichette da togliere.'),
        ];
    }
}
