<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Models\Category;
use App\Support\Api\RestInput;
use App\Support\Fields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'MD'
    Crea un ticket nel progetto indicato, come «Nuova anomalia» dell'interfaccia.
    Obbligatori: project, summary (max 128 caratteri), description; `category` è obbligatoria
    se il progetto ha categorie (vedi list-projects). I testi accettano Markdown, #123 e @utente.
    Se non indichi `private` vale l'impostazione di Tracker (vedi `private_default` in list-projects):
    i ticket privati li vedono solo il segnalatore e i ruoli autorizzati.
    Restituisce il ticket creato con il suo id e link.
    MD)]
final class CreateTicket extends TrackerTool
{
    public function __construct(private readonly TicketService $tickets) {}

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'project' => ['required'],
            'summary' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:65535'],
            'category' => ['sometimes', 'nullable', 'string'],
            'steps_to_reproduce' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'additional_info' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'priority' => ['sometimes', 'nullable', 'string'],
            'severity' => ['sometimes', 'nullable', 'string'],
            'reproducibility' => ['sometimes', 'nullable', 'string'],
            'assign_to' => ['sometimes', 'nullable', 'string'],
            'due_date' => ['sometimes', 'nullable', 'string'],
            'version' => ['sometimes', 'nullable', 'string'],
            'target_version' => ['sometimes', 'nullable', 'string'],
            'private' => ['sometimes', 'boolean'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:100'],
        ]);
        $user = $this->actor($request);
        $project = $this->project($user, $data['project']);
        if (! ProjectPermissions::can($user, $project, 'tickets.report')) {
            throw self::fail('project', 'Non puoi segnalare ticket in questo progetto.');
        }
        $category = RestInput::category($project, $data['category'] ?? null);
        if ($category === null && Category::query()->forProject($project->id)->exists()) {
            throw self::fail('category', 'Indica la categoria: '.Category::query()->forProject($project->id)->orderBy('name')->pluck('name')->unique()->implode(', ').'.');
        }

        $ticket = $this->tickets->batch(function () use ($user, $project, $data, $category) {
            $assignee = isset($data['assign_to']) && $data['assign_to'] !== '' ? (mb_strtolower($data['assign_to']) === 'me' ? $user->id : RestInput::user($data['assign_to'], 'assign_to')) : null;
            $ticket = $this->tickets->create($user, array_filter([
                'project_id' => $project->id,
                'category_id' => $category,
                'summary' => $data['summary'],
                'description' => $data['description'],
                'steps_to_reproduce' => $data['steps_to_reproduce'] ?? null,
                'additional_info' => $data['additional_info'] ?? null,
                'priority' => isset($data['priority']) ? RestInput::enum('priorities', 'priority', $data['priority']) : null,
                'severity' => isset($data['severity']) ? RestInput::enum('severities', 'severity', $data['severity']) : null,
                'reproducibility' => isset($data['reproducibility']) ? RestInput::enum('reproducibilities', 'reproducibility', $data['reproducibility']) : null,
                'due_date' => self::dueDate($data['due_date'] ?? null),
                'version_id' => RestInput::version($project, $data['version'] ?? null, 'version'),
                'target_version_id' => RestInput::version($project, $data['target_version'] ?? null, 'target_version'),
                'is_private' => $data['private'] ?? null,
            ], fn ($v): bool => $v !== null));
            if (($data['tags'] ?? []) !== []) {
                $this->tickets->attachTags($user, $ticket, implode(',', $data['tags']));
            }
            if ($assignee !== null) {
                $ticket = $this->tickets->assign($user, $ticket, $assignee);
            }

            return $ticket;
        });

        return Response::structured(['created' => true, 'ticket' => TicketPresenter::row($ticket->fresh(['project', 'category', 'status', 'handler', 'reporter']) ?? $ticket)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Nome, codice o id del progetto.')->required(),
            'summary' => $schema->string()->max(128)->description('Riassunto (titolo), max 128 caratteri.')->required(),
            'description' => $schema->string()->description('Descrizione (Markdown).')->required(),
            'category' => $schema->string()->description('Nome della categoria del progetto.'),
            'steps_to_reproduce' => $schema->string()->description('Passaggi per riprodurre.'),
            'additional_info' => $schema->string()->description('Ulteriori informazioni.'),
            'priority' => $schema->string()->description('Priorità: '.implode(', ', Fields::priorities()).'.'),
            'severity' => $schema->string()->description('Gravità: '.implode(', ', Fields::severities()).'.'),
            'reproducibility' => $schema->string()->description('Riproducibilità: '.implode(', ', (array) config('tracker.fields.reproducibilities')).'.'),
            'assign_to' => $schema->string()->description('Nome utente dell\'assegnatario o "me".'),
            'due_date' => $schema->string()->description('Scadenza «AAAA-MM-GG HH:MM» o «AAAA-MM-GG».'),
            'version' => $schema->string()->description('Versione del prodotto (nome).'),
            'target_version' => $schema->string()->description('Versione in cui risolverlo (nome).'),
            'private' => $schema->boolean()->description('Ticket privato.'),
            'tags' => $schema->array()->items($schema->string())->description('Etichette da assegnare.'),
        ];
    }
}
