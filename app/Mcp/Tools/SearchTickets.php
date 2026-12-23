<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Api\RestInput;
use App\Support\Fields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Cerca i ticket che l'utente vede, con gli stessi filtri dell'elenco anomalie.
    Senza filtri restituisce i ticket non chiusi di tutti i progetti, dai più recenti.
    - `status`: chiavi di stato (vedi list-statuses) oppure `open` (non risolti), `resolved`, `closed`, `not_closed`, `all`.
    - `assigned_to` / `reporter`: nome utente, `me`, oppure `none` (solo assigned_to).
    - `text`: cerca in riassunto, descrizione e note visibili; un numero cerca anche l'id.
    Restituisce al massimo `limit` ticket (max 50) e il totale, per paginare con `page`.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class SearchTickets extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'project' => ['sometimes', 'nullable'],
            'status' => ['sometimes', 'array'],
            'status.*' => ['string'],
            'assigned_to' => ['sometimes', 'nullable', 'string'],
            'reporter' => ['sometimes', 'nullable', 'string'],
            'priority' => ['sometimes', 'array'],
            'severity' => ['sometimes', 'array'],
            'text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tag' => ['sometimes', 'nullable', 'string', 'max:100'],
            'updated_since' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'updated_before' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'include_last_note' => ['sometimes', 'boolean'],
            'overdue' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'string', 'in:last_updated,date_submitted,id,priority,severity,status,due_date,summary'],
            'direction' => ['sometimes', 'string', 'in:asc,desc'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ], [
            'sort.in' => 'sort deve essere uno di: last_updated, date_submitted, id, priority, severity, status, due_date, summary.',
            'direction.in' => 'direction deve essere asc oppure desc.',
        ]);
        $user = $this->actor($request);

        $input = [
            'project_id' => isset($data['project']) && $data['project'] !== '' ? [$this->project($user, $data['project'])->id] : [IssueFilter::ANY],
            'status' => $this->statuses($data['status'] ?? ['not_closed']),
            'handler_id' => [$this->person($data['assigned_to'] ?? null, $user, 'assigned_to', true)],
            'reporter_id' => [$this->person($data['reporter'] ?? null, $user, 'reporter', false)],
            'priority' => array_map(fn ($p): int => RestInput::enum('priorities', 'priority', $p), $data['priority'] ?? []),
            'severity' => array_map(fn ($s): int => RestInput::enum('severities', 'severity', $s), $data['severity'] ?? []),
            'search' => (string) ($data['text'] ?? ''),
            'tag_string' => (string) ($data['tag'] ?? ''),
            'overdue' => (bool) ($data['overdue'] ?? false),
            'sort' => [$data['sort'] ?? 'last_updated'],
            'dir' => [strtoupper($data['direction'] ?? 'desc')],
        ];
        $filter = IssueFilter::normalize($input);

        $limit = (int) ($data['limit'] ?? 20);
        $page = (int) ($data['page'] ?? 1);
        $query = IssueFilter::query($user, $filter)
            ->when(isset($data['updated_since']), fn ($q) => $q->where('tickets.updated_at', '>=', LocalTime::parse($data['updated_since'].' 00:00')))
            ->when(isset($data['updated_before']), fn ($q) => $q->where('tickets.updated_at', '<', LocalTime::parse($data['updated_before'].' 00:00')));
        $total = (clone $query)->count();
        $tickets = $query->with(['project', 'category', 'status', 'handler', 'reporter'])->forPage($page, $limit)->get();

        return Response::structured([
            'total' => $total,
            'page' => $page,
            'pages' => (int) max(1, ceil($total / $limit)),
            'tickets' => $tickets->map(function (Ticket $t) use ($user, $data): array {
                $row = TicketPresenter::row($t);
                if ($data['include_last_note'] ?? false) {
                    $note = ProjectPermissions::visibleNotes($user, $t)->reorder()->latest('created_at')->latest('id')->with('user')->first();
                    $row['last_note'] = $note === null ? null : [
                        'author' => $note->user->username,
                        'date' => TicketPresenter::date($note->created_at),
                        'excerpt' => Str::limit(trim($note->body), 240),
                    ];
                }

                return $row;
            })->values()->all(),
        ]);
    }

    /**
     * @param  array<int, string>  $refs
     * @return list<int>
     */
    private function statuses(array $refs): array
    {
        $ids = [];
        foreach ($refs as $ref) {
            $ref = mb_strtolower(trim($ref));
            $group = match ($ref) {
                'all' => [IssueFilter::ANY],
                'not_closed' => [IssueFilter::NOT_CLOSED],
                'open', 'resolved', 'closed' => Status::query()->where('is_active', true)->where('type', $ref)->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                default => null,
            };
            $ids = [...$ids, ...($group ?? [RestInput::status($ref)->id])];
        }

        return $ids === [] ? [IssueFilter::NOT_CLOSED] : array_values(array_unique($ids));
    }

    private function person(?string $ref, User $me, string $field, bool $allowNone): int
    {
        $ref = trim((string) $ref);

        return match (true) {
            $ref === '' => IssueFilter::ANY,
            mb_strtolower($ref) === 'me' => IssueFilter::MYSELF,
            $allowNone && mb_strtolower($ref) === 'none' => IssueFilter::NONE,
            default => (int) RestInput::user($ref, $field),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Nome, codice o id del progetto. Vuoto: tutti i progetti visibili.'),
            'status' => $schema->array()->items($schema->string())->description('Chiavi di stato o gruppi: open, resolved, closed, not_closed (predefinito), all.'),
            'assigned_to' => $schema->string()->description('Nome utente dell\'assegnatario, "me" o "none" (non assegnati).'),
            'reporter' => $schema->string()->description('Nome utente di chi ha segnalato, oppure "me".'),
            'priority' => $schema->array()->items($schema->string())->description('Priorità per nome: '.implode(', ', Fields::priorities()).'.'),
            'severity' => $schema->array()->items($schema->string())->description('Gravità per nome: '.implode(', ', Fields::severities()).'.'),
            'text' => $schema->string()->description('Testo da cercare in riassunto, descrizione e note.'),
            'tag' => $schema->string()->description('Nome di un\'etichetta.'),
            'updated_since' => $schema->string()->description('Solo ticket aggiornati da questa data compresa (AAAA-MM-GG).'),
            'updated_before' => $schema->string()->description('Solo ticket NON aggiornati da questa data (AAAA-MM-GG): utile per trovare quelli fermi.'),
            'include_last_note' => $schema->boolean()->description('Aggiungi a ogni ticket l\'ultima nota visibile (autore, data, estratto).'),
            'overdue' => $schema->boolean()->description('Solo ticket con scadenza superata.'),
            'sort' => $schema->string()->enum(['last_updated', 'date_submitted', 'id', 'priority', 'severity', 'status', 'due_date', 'summary'])->description('Ordinamento. Predefinito: last_updated.'),
            'direction' => $schema->string()->enum(['asc', 'desc'])->description('Direzione. Predefinito: desc.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Ticket per pagina (max 50). Predefinito: 20.'),
            'page' => $schema->integer()->min(1)->max(1000000)->description('Pagina. Predefinito: 1.'),
        ];
    }
}
