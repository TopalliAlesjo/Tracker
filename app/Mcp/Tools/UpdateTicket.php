<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Support\Api\RestInput;
use App\Support\Fields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description(<<<'MD'
    Modifica i campi di un ticket: passa solo quelli da cambiare. Per stato e assegnatario
    usa change-status e assign-ticket. Ogni modifica finisce nella cronologia e nelle notifiche.
    Un campo testo vuoto ("") svuota il campo; `due_date` vuoto toglie la scadenza.
    MD)]
#[IsIdempotent]
final class UpdateTicket extends TrackerTool
{
    /** Parametro dello strumento → colonna del ticket. */
    public const FIELDS = [
        'summary' => 'summary', 'description' => 'description', 'steps_to_reproduce' => 'steps_to_reproduce',
        'additional_info' => 'additional_info', 'category' => 'category_id', 'priority' => 'priority', 'severity' => 'severity',
        'reproducibility' => 'reproducibility', 'resolution' => 'resolution', 'due_date' => 'due_date', 'version' => 'version_id',
        'target_version' => 'target_version_id', 'fixed_in_version' => 'fixed_in_version_id', 'private' => 'is_private', 'sticky' => 'is_sticky',
    ];

    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'summary' => ['sometimes', 'string', 'max:128'],
            'description' => ['sometimes', 'required', 'string', 'max:65535'],
            'steps_to_reproduce' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'additional_info' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'category' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'string'],
            'severity' => ['sometimes', 'string'],
            'reproducibility' => ['sometimes', 'string'],
            'resolution' => ['sometimes', 'string'],
            'due_date' => ['sometimes', 'nullable', 'string'],
            'version' => ['sometimes', 'nullable', 'string'],
            'target_version' => ['sometimes', 'nullable', 'string'],
            'fixed_in_version' => ['sometimes', 'nullable', 'string'],
            'private' => ['sometimes', 'boolean'],
            'sticky' => ['sometimes', 'boolean'],
        ]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $project = $ticket->project;
        $unknown = array_diff(array_keys($request->all()), ['id', ...array_keys(self::FIELDS)]);
        if ($unknown !== []) {
            $editable = TicketPresenter::allowed($user, $ticket)['editable_fields'];
            throw self::fail('id', 'Parametri sconosciuti: '.implode(', ', $unknown).'. Su questo ticket puoi modificare: '.(is_array($editable) && $editable !== [] ? implode(', ', $editable) : 'nessun campo').'. Per stato e assegnatario usa change-status e assign-ticket.');
        }

        $changes = [];
        foreach (['summary', 'description', 'steps_to_reproduce'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = (string) $data[$field];
            }
        }
        if (array_key_exists('additional_info', $data)) {
            $changes['additional_info'] = (string) $data['additional_info'];
        }
        if (array_key_exists('category', $data)) {
            $changes['category_id'] = RestInput::category($project, $data['category']);
        }
        foreach (['priority' => 'priorities', 'severity' => 'severities', 'reproducibility' => 'reproducibilities', 'resolution' => 'resolutions'] as $field => $list) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = RestInput::enum($list, $field, $data[$field]);
            }
        }
        if (array_key_exists('due_date', $data)) {
            $changes['due_date'] = self::dueDate($data['due_date']);
        }
        foreach (['version' => 'version_id', 'target_version' => 'target_version_id', 'fixed_in_version' => 'fixed_in_version_id'] as $field => $column) {
            if (array_key_exists($field, $data)) {
                $changes[$column] = RestInput::version($project, $data[$field], $field);
            }
        }
        if (array_key_exists('private', $data)) {
            $changes['is_private'] = (bool) $data['private'];
        }
        if (array_key_exists('sticky', $data)) {
            $changes['is_sticky'] = (bool) $data['sticky'];
        }
        if ($changes === []) {
            throw self::fail('id', 'Nessun campo da modificare.');
        }

        // Prima di modificare: un messaggio chiaro per ogni campo che l'utente non può toccare.
        $denied = array_keys(array_filter($changes, fn ($value, string $field): bool => ! ProjectPermissions::can($user, $project, (string) TicketService::fieldPermission($field)), ARRAY_FILTER_USE_BOTH));
        if ($denied !== []) {
            $params = array_map(fn (string $column): string => (string) array_search($column, self::FIELDS, true), $denied);
            throw self::fail('id', 'Non hai il permesso di modificare: '.implode(', ', $params).'. Nessun campo è stato cambiato (vedi get-ticket → you_can.editable_fields).');
        }
        if (TicketService::isReadOnly($user, $ticket)) {
            throw self::fail('id', 'Il ticket è in sola lettura (risolto o chiuso): va riaperto con change-status prima di modificarlo.');
        }

        $ticket = $this->tickets->batch(fn () => $this->tickets->update($user, $ticket, $changes));

        return Response::structured(['updated' => array_keys($changes), 'ticket' => TicketPresenter::row($ticket->fresh(['project', 'category', 'status', 'handler', 'reporter']) ?? $ticket)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'summary' => $schema->string()->max(128)->description('Nuovo riassunto.'),
            'description' => $schema->string()->description('Nuova descrizione (Markdown).'),
            'steps_to_reproduce' => $schema->string()->description('Passaggi per riprodurre.'),
            'additional_info' => $schema->string()->description('Ulteriori informazioni.'),
            'category' => $schema->string()->description('Categoria (nome).'),
            'priority' => $schema->string()->description('Priorità: '.implode(', ', Fields::priorities()).'.'),
            'severity' => $schema->string()->description('Gravità: '.implode(', ', Fields::severities()).'.'),
            'reproducibility' => $schema->string()->description('Riproducibilità.'),
            'resolution' => $schema->string()->description('Motivazione: '.implode(', ', (array) config('tracker.fields.resolutions')).'.'),
            'due_date' => $schema->string()->description('Scadenza «AAAA-MM-GG HH:MM»; vuoto per toglierla.'),
            'version' => $schema->string()->description('Versione del prodotto.'),
            'target_version' => $schema->string()->description('Versione in cui risolverlo.'),
            'fixed_in_version' => $schema->string()->description('Versione in cui è stato risolto.'),
            'private' => $schema->boolean()->description('Privato.'),
            'sticky' => $schema->boolean()->description('In primo piano.'),
        ];
    }
}
