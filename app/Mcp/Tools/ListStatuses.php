<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Status;
use App\Models\User;
use App\Support\Roles;
use App\Support\Statuses\Workflow;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Elenca gli stati dei ticket nell'ordine configurato, con nome, colore e tipo (open, resolved, closed).
    Per ogni stato: `next` sono gli stati attivi raggiungibili secondo il workflow;
    `you_can_move_to` sono quelli in cui l'utente corrente può effettivamente portare un ticket.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class ListStatuses extends TrackerTool
{
    public function __construct(private readonly Workflow $workflow) {}

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate(['include_inactive' => ['sometimes', 'boolean'], 'compact' => ['sometimes', 'boolean']]);
        $compact = (bool) ($validated['compact'] ?? false);

        /** @var User $user */
        $user = $request->user();

        $statuses = Status::query()
            ->ordered()
            ->when(! ($validated['include_inactive'] ?? false), fn ($query) => $query->where('is_active', true))
            ->with(['nextStatuses' => fn ($query) => $query->where('statuses.is_active', true)->orderBy('statuses.position'), 'roles'])
            ->get();

        if ($compact) {
            return Response::structured([
                'initial' => $statuses->firstWhere('is_initial', true)?->key,
                'statuses' => $statuses->map(fn (Status $status): array => [
                    'key' => $status->key,
                    'label' => $status->label(),
                    'type' => $status->type->value,
                    'you_can_move_to' => $this->workflow->targetsFor($user, $status)->pluck('key')->values()->all(),
                ])->values()->all(),
            ]);
        }

        return Response::structured([
            'initial' => $statuses->firstWhere('is_initial', true)?->key,
            'types' => ['open' => 'in lavorazione (anche «completato» o «da testare»)', 'resolved' => 'risolto o sospeso: il lavoro è fermo', 'closed' => 'chiuso definitivamente'],
            'statuses' => $statuses->map(fn (Status $status): array => [
                'key' => $status->key,
                'label' => $status->label(),
                'labels' => $status->labels,
                'color' => $status->color,
                'type' => $status->type->value,
                'is_initial' => $status->is_initial,
                'is_active' => $status->is_active,
                // Nell'ordine di roles.php, così la risposta è stabile.
                'roles' => array_values(array_intersect(Roles::keys(), $status->roles->pluck('role')->all())),
                'next' => $status->nextStatuses->pluck('key')->values()->all(),
                'you_can_move_to' => $this->workflow->targetsFor($user, $status)->pluck('key')->values()->all(),
            ])->values()->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'include_inactive' => $schema->boolean()->description('Includi anche gli stati disattivati. Predefinito: false.'),
            'compact' => $schema->boolean()->description('Solo chiave, nome, tipo e stati raggiungibili. Predefinito: false.'),
        ];
    }
}
