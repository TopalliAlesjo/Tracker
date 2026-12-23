<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Elenca gli utenti di un progetto: per default quelli a cui si può assegnare un ticket.
    Restituisce il nome utente (da usare in assign_to, reporter…), il nome e se è assente.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class ListUsers extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'project' => ['required'],
            'assignable_only' => ['sometimes', 'boolean'],
        ]);
        $user = $this->actor($request);
        $project = $this->project($user, $data['project']);

        $users = ProjectPermissions::usersAllowedIn([$project->id], ($data['assignable_only'] ?? true) ? 'tickets.assign' : null)
            ->sortBy(fn (User $u): string => mb_strtolower($u->name ?: $u->username));

        return Response::structured([
            'project' => $project->name,
            'users' => $users->map(fn (User $u): array => [
                'username' => $u->username,
                'name' => $u->name,
                'role' => ProjectPermissions::roleIn($u, $project),
                'absent_until' => $u->isAbsent() ? $u->absent_until?->toDateString() : null,
            ])->values()->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Nome, codice o id del progetto (vedi list-projects).')->required(),
            'assignable_only' => $schema->boolean()->description('Solo chi può essere assegnatario. Predefinito: true.'),
        ];
    }
}
