<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\TicketRelation;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'MD'
    Collega due ticket o toglie il collegamento. Tipi: `related` (in relazione), `duplicate_of`
    (id è duplicato di other_id), `has_duplicate`, `parent_of` (id è madre di other_id), `child_of`.
    Con `remove: true` toglie qualsiasi collegamento tra i due.
    MD)]
final class LinkTickets extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'other_id' => ['required', 'integer'],
            'type' => ['sometimes', 'string', 'in:related,duplicate_of,has_duplicate,parent_of,child_of'],
            'remove' => ['sometimes', 'boolean'],
            'mark_resolution' => ['sometimes', 'boolean'],
        ], ['type.in' => 'type deve essere uno di: related, duplicate_of, has_duplicate, parent_of, child_of.']);
        if ((int) $data['id'] === (int) $data['other_id']) {
            throw self::fail('other_id', 'Un ticket non può essere collegato a sé stesso: indica in other_id un altro ticket.');
        }
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $other = $this->ticket($user, $data['other_id']);

        if ($data['remove'] ?? false) {
            $relation = TicketRelation::query()
                ->where(fn ($q) => $q->where('source_id', $ticket->id)->where('target_id', $other->id))
                ->orWhere(fn ($q) => $q->where('source_id', $other->id)->where('target_id', $ticket->id))
                ->first();
            if (! $relation instanceof TicketRelation) {
                throw self::fail('other_id', 'I due ticket non sono collegati.');
            }
            $this->tickets->batch(fn () => $this->tickets->removeRelation($user, $ticket, $relation));

            return Response::structured(['removed' => true]);
        }

        $type = $data['type'] ?? 'related';
        [$source, $target, $stored] = match ($type) {
            'has_duplicate' => [$other, $ticket, 'duplicate_of'],
            'child_of' => [$other, $ticket, 'parent_of'],
            default => [$ticket, $other, $type],
        };
        $marked = false;
        $this->tickets->batch(function () use ($user, $source, $target, $stored, $ticket, $data, &$marked): void {
            $this->tickets->addRelation($user, $source, $target, $stored, $ticket);
            // Il duplicato prende la motivazione «duplicata», come nell'interfaccia del vecchio tracker.
            if ($stored === 'duplicate_of' && ($data['mark_resolution'] ?? true)) {
                $duplicate = (int) array_search('duplicata', (array) config('tracker.fields.resolutions'), true);
                if ($duplicate > 0 && ProjectPermissions::can($user, $source->project, 'tickets.update') && $source->resolution !== $duplicate
                    && ! TicketService::isReadOnly($user, $source)) {
                    $this->tickets->update($user, $source, ['resolution' => $duplicate]);
                    $marked = true;
                }
            }
        });

        return Response::structured(['linked' => true, 'source' => $source->id, 'type' => $stored, 'target' => $target->id, 'resolution_set_to_duplicate' => $marked,
            'hint' => $stored === 'duplicate_of' ? 'Per chiudere il duplicato usa change-status: get-ticket → you_can dice se puoi farlo.' : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'other_id' => $schema->integer()->description('Numero dell\'altro ticket.')->required(),
            'type' => $schema->string()->enum(['related', 'duplicate_of', 'has_duplicate', 'parent_of', 'child_of'])->description('Tipo di collegamento. Predefinito: related.'),
            'remove' => $schema->boolean()->description('Togli il collegamento invece di crearlo.'),
            'mark_resolution' => $schema->boolean()->description('Con duplicate_of/has_duplicate imposta la motivazione «duplicata» sul duplicato. Predefinito: true.'),
        ];
    }
}
