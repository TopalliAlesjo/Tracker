<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Elenca i progetti che l'utente vede, con codice, sottoprogetti, categorie e versioni.
    Per ognuno indica il ruolo dell'utente e cosa può fare (segnalare, modificare, assegnare).
    Usa i nomi o gli id restituiti qui negli altri strumenti (project, category, version).
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class ListProjects extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $user = $this->actor($request);
        $projects = ProjectPermissions::visibleProjectList($user);
        $categories = Category::query()->orderBy('name')->get();
        $versions = ProjectVersion::query()->whereIn('project_id', $projects->pluck('id'))->orderBy('name')->get()->groupBy('project_id');

        return Response::structured([
            'private_default' => (bool) config('tracker.fields.private_by_default'),
            'projects' => $projects->map(function (Project $project) use ($user, $categories, $versions): array {
                $role = ProjectPermissions::roleIn($user, $project);

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'code' => $project->code,
                    'parent_id' => $project->parent_id,
                    'private' => (bool) $project->is_private,
                    'your_role' => $role,
                    'your_role_label' => Roles::label($role),
                    'you_can' => [
                        'report' => ProjectPermissions::can($user, $project, 'tickets.report'),
                        'update' => ProjectPermissions::can($user, $project, 'tickets.update'),
                        'assign' => ProjectPermissions::can($user, $project, 'tickets.assign'),
                        'private_notes' => ProjectPermissions::canViewPrivateNotes($user, $project),
                    ],
                    'categories' => $categories
                        ->filter(fn (Category $c): bool => $c->project_id === $project->id || ($c->project_id === null && $project->inherit_global_categories))
                        ->pluck('name')->unique()->values()->all(),
                    'versions' => collect($versions->get($project->id, []))->map(fn (ProjectVersion $v): array => [
                        'name' => $v->name, 'released' => $v->is_released, 'obsolete' => $v->is_obsolete,
                    ])->values()->all(),
                ];
            })->values()->all(),
        ]);
    }

    /**
     * @return array<string, never>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
