<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\StatusType;
use App\Mcp\Support\TicketPresenter;
use App\Support\Api\RestInput;
use App\Support\CustomFields\CustomFields;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'MD'
    Porta un ticket in un altro stato (chiave o nome), rispettando il workflow e i permessi del ruolo.
    Gli stati possibili per il ticket sono in get-ticket → you_can.change_status_to.
    `note` aggiunge una nota insieme al cambio (consigliata quando si risolve o si chiude);
    `resolution` imposta la motivazione (es. "risolta", "duplicata");
    `custom_fields` compila i campi personalizzati chiesti per risolvere o chiudere.
    MD)]
final class ChangeStatus extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'status' => ['required', 'string'],
            'note' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'private_note' => ['sometimes', 'boolean'],
            'resolution' => ['sometimes', 'nullable', 'string'],
            'custom_fields' => ['sometimes', 'array', 'max:100'],
            'custom_fields.*.name' => ['required', 'string'],
            'custom_fields.*.value' => ['present', 'nullable', 'string'],
        ]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $to = RestInput::status($data['status']);
        $from = $ticket->status->key;
        $allowed = TicketPresenter::allowed($user, $ticket);
        /** @var list<array{key: string, label: string, type: string}> $reachable */
        $reachable = $allowed['change_status_to'];
        $targets = collect($reachable)->pluck('key');
        if ($to->key !== $from && ! $targets->contains($to->key)) {
            $path = $allowed['path_to_resolved'];
            throw self::fail('status', sprintf('Da «%s» non puoi andare in «%s». Stati raggiungibili ora: %s.%s',
                $ticket->status->label(), $to->label(), $targets->isEmpty() ? 'nessuno' : $targets->implode(', '),
                is_array($path) && $path !== [] ? ' Percorso verso uno stato risolto: '.implode(' → ', $path).'.' : ''));
        }

        $custom = [];
        if (($data['custom_fields'] ?? []) !== []) {
            $context = CustomFields::statusContext($to) ?? 'update';
            $input = RestInput::customFields($ticket->project, array_map(static fn (array $f): array => ['field' => ['name' => $f['name']], 'value' => $f['value']], $data['custom_fields']));
            $fields = CustomFields::editable($user, $ticket->project, $context);
            $unknown = array_diff(array_keys($input), $fields->map(CustomFields::inputName(...))->all());
            if ($unknown !== []) {
                throw self::fail('custom_fields', 'Con questo cambio di stato puoi compilare solo: '.($fields->pluck('name')->implode(', ') ?: 'nessun campo').'.');
            }
            $custom = CustomFields::validate($fields, $input, $context, CustomFields::values($ticket));
        }

        $ticket = $this->tickets->batch(function () use ($user, $ticket, $to, $data, $custom) {
            $resolution = isset($data['resolution']) && $data['resolution'] !== '' ? ['resolution' => RestInput::enum('resolutions', 'resolution', $data['resolution'])] : [];
            // Verso uno stato risolto o chiuso prima la motivazione: poi il ticket può essere in sola lettura.
            if ($to->type !== StatusType::Open) {
                $ticket = $this->tickets->setCustomFields($user, $this->tickets->update($user, $ticket, $resolution), $custom);
            }
            $ticket = $this->tickets->changeStatus($user, $ticket, $to);
            if ($to->type === StatusType::Open) {
                $ticket = $this->tickets->setCustomFields($user, $this->tickets->update($user, $ticket, $resolution), $custom);
            }
            if (isset($data['note']) && trim($data['note']) !== '') {
                $this->tickets->addNote($user, $ticket->refresh(), $data['note'], (bool) ($data['private_note'] ?? false), withStatusChange: true);
            }

            return $ticket;
        });

        return Response::structured(['from' => $from, 'to' => $to->key, 'ticket' => TicketPresenter::row($ticket->fresh(['project', 'category', 'status', 'handler', 'reporter']) ?? $ticket)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'status' => $schema->string()->description('Chiave dello stato di arrivo (es. "resolved") o il suo nome.')->required(),
            'note' => $schema->string()->description('Nota da aggiungere con il cambio di stato.'),
            'private_note' => $schema->boolean()->description('La nota è privata.'),
            'resolution' => $schema->string()->description('Motivazione: '.implode(', ', (array) config('tracker.fields.resolutions')).'.'),
            'custom_fields' => $schema->array()->items($schema->object(['name' => $schema->string()->required(), 'value' => $schema->string()->required()]))
                ->description('Campi personalizzati da compilare insieme al cambio di stato (scelta multipla: «a|b»).'),
        ];
    }
}
