<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Status;
use App\Models\Ticket;
use App\Support\Fields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Panoramica dei ticket visibili (di un progetto o di tutti). `total` conta tutti i ticket, chiusi compresi;
    `by_type` li divide in open (in lavorazione), resolved (risolti o sospesi) e closed. Le voci «not_closed_*»
    contano i ticket non chiusi per priorità, gravità, progetto e assegnatario; poi ritardi, ticket senza
    scadenza o senza assegnatario, creati negli ultimi 7 e 30 giorni e il più vecchio ancora aperto.
    Utile per rispondere a domande come «come siamo messi?» senza scorrere gli elenchi.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class TrackerSummary extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['project' => ['sometimes', 'nullable']]);
        $user = $this->actor($request);
        $project = isset($data['project']) && $data['project'] !== '' ? $this->project($user, $data['project']) : null;

        $projectIds = $project !== null ? [$project->id, ...IssueFilter::descendants($project->id)] : null;
        $base = fn () => ProjectPermissions::visibleTickets($user)
            ->when($projectIds !== null, fn ($q) => $q->whereIn('tickets.project_id', (array) $projectIds));

        $statuses = Status::query()->ordered()->get()->keyBy('id');
        $closedIds = $statuses->filter(fn (Status $s): bool => $s->type->value === 'closed')->keys()->all();
        $byStatus = $base()->selectRaw('tickets.status_id, count(*) as n')->groupBy('tickets.status_id')->pluck('n', 'status_id');
        $openQuery = fn () => $base()->whereNotIn('tickets.status_id', $closedIds);

        return Response::structured([
            'scope' => $project !== null ? $project->name : 'tutti i progetti visibili',
            'total' => (int) $byStatus->sum(),
            // Per tipo di stato: open = in lavorazione, resolved = risolti o sospesi, closed = chiusi.
            'by_type' => collect(['open', 'resolved', 'closed'])->mapWithKeys(fn (string $type): array => [$type => (int) $statuses
                ->filter(fn (Status $s): bool => $s->type->value === $type && isset($byStatus[$s->id]))->sum(fn (Status $s): int => (int) $byStatus[$s->id])])->all(),
            'not_closed_by_project' => $openQuery()->join('projects as p', 'p.id', '=', 'tickets.project_id')
                ->selectRaw('p.name as project, count(*) as n')->groupBy('p.name')->orderByDesc('n')->pluck('n', 'project')->map(fn ($n): int => (int) $n)->all(),
            'not_closed_by_severity' => $openQuery()->selectRaw('tickets.severity, count(*) as n')->groupBy('tickets.severity')->pluck('n', 'severity')
                ->mapWithKeys(fn ($n, $s): array => [Fields::severityLabel((int) $s) => (int) $n])->all(),
            'not_closed_without_due_date' => $openQuery()->whereNull('tickets.due_date')->count(),
            'by_status' => $statuses->filter(fn (Status $s): bool => isset($byStatus[$s->id]))
                ->map(fn (Status $s): array => ['key' => $s->key, 'label' => $s->label(), 'count' => (int) $byStatus[$s->id]])->values()->all(),
            'not_closed_by_priority' => $openQuery()->selectRaw('tickets.priority, count(*) as n')->groupBy('tickets.priority')->pluck('n', 'priority')
                ->mapWithKeys(fn ($n, $p): array => [Fields::priorityLabel((int) $p) => (int) $n])->all(),
            'not_closed_by_assignee' => $openQuery()->leftJoin('users as h', 'h.id', '=', 'tickets.handler_id')
                ->selectRaw("coalesce(h.username, '(non assegnati)') as who, count(*) as n")->groupBy('who')->orderByDesc('n')->limit(30)->pluck('n', 'who')
                ->map(fn ($n): int => (int) $n)->all(),
            'overdue' => $openQuery()->whereNotNull('tickets.due_date')->where('tickets.due_date', '<', now())->count(),
            'created_last_7_days' => $base()->where('tickets.created_at', '>=', now()->subDays(7))->count(),
            'created_last_30_days' => $base()->where('tickets.created_at', '>=', now()->subDays(30))->count(),
            'unassigned_not_closed' => $openQuery()->whereNull('tickets.handler_id')->count(),
            'oldest_not_closed' => ($oldest = $openQuery()->with('status')->oldest('tickets.created_at')->first()) instanceof Ticket
                ? ['id' => $oldest->id, 'summary' => $oldest->summary, 'created_at' => LocalTime::format($oldest->created_at, 'Y-m-d')] : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Nome, codice o id del progetto. Vuoto: tutti i progetti visibili.'),
        ];
    }
}
