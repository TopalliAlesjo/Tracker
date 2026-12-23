<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use App\Support\Ui\CurrentProject;
use App\Support\Ui\Navigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * changelog_page.php (versioni rilasciate, anomalie risolte nella versione) e
 * roadmap_page.php (versioni future, anomalie assegnate alla versione).
 */
final class ChangelogController extends Controller
{
    /** Anomalie elencate al massimo per versione e in tutta la pagina. */
    private const PER_VERSION = 500;

    private const PER_PAGE = 3000;

    public function changelog(Request $request): View
    {
        return $this->page($request, 'changelog');
    }

    public function roadmap(Request $request): View
    {
        return $this->page($request, 'roadmap');
    }

    private function page(Request $request, string $mode): View
    {
        $user = $request->user();
        assert($user instanceof User);

        // Come il vecchio tracker le versioni obsolete restano fuori, ma si possono mostrare.
        $showObsolete = $mode === 'changelog' && $request->boolean('show_obsolete');
        $versionId = $request->integer('version_id');
        $onlyVersion = $versionId > 0 ? ProjectVersion::query()->findOrFail($versionId) : null;
        $projectId = $onlyVersion !== null ? $onlyVersion->project_id : ($request->integer('project_id') ?: CurrentProject::id($user));

        $projects = $projectId !== null && $projectId > 0
            ? Project::query()->whereIn('id', [$projectId, ...IssueFilter::descendants($projectId)])->get()->filter(fn (Project $p) => ProjectPermissions::canAccess($user, $p))
            : collect(Navigation::projectTree($user))->map(fn (array $p) => $p[0]);

        $room = self::PER_PAGE;
        $sections = [];
        foreach ($projects as $project) {
            $versions = $project->versions()->getQuery()->reorder()
                ->when($onlyVersion !== null, fn ($q) => $q->whereKey($onlyVersion?->id))
                // VERSION_ALL: anche quelle non ancora rilasciate, se hanno anomalie risolte.
                ->when($mode === 'changelog', fn ($q) => $q->when(! $showObsolete && $onlyVersion === null, fn ($q) => $q->where('is_obsolete', false))->orderByDesc('released_at'))
                ->when($mode === 'roadmap', fn ($q) => $q->where('is_released', false)->where('is_obsolete', false)->orderBy('released_at'))
                ->orderBy('name')->get();

            $blocks = [];
            foreach ($versions as $version) {
                $column = $mode === 'changelog' ? 'fixed_in_version_id' : 'target_version_id';
                $query = ProjectPermissions::visibleTickets($user)->where('tickets.project_id', $project->id)->where($column, $version->id)
                    ->join('statuses', 'statuses.id', '=', 'tickets.status_id')
                    ->when($mode === 'changelog', fn ($q) => $q->where('statuses.type', '!=', StatusType::Open->value));
                $total = (clone $query)->count();
                if ($total === 0) {
                    continue;
                }

                // Una versione enorme non blocca la pagina: le altre si aprono con «Visualizza anomalie».
                $tickets = (clone $query)->select(['tickets.id', 'tickets.project_id', 'tickets.category_id', 'tickets.handler_id', 'tickets.status_id', 'tickets.summary', 'tickets.updated_at'])
                    ->orderByRaw('COALESCE(statuses.legacy_id, 999)')->orderByDesc('tickets.updated_at')->orderBy('tickets.id')
                    ->limit(min(self::PER_VERSION, $room))->with(['status', 'category', 'handler'])->get();
                $room -= $tickets->count();

                $blocks[] = [
                    'version' => $version,
                    'tickets' => $tickets,
                    'total' => $total,
                    'resolved' => $mode === 'changelog' ? $total : (clone $query)->where('statuses.type', '!=', StatusType::Open->value)->count(),
                ];
            }

            if ($blocks !== []) {
                $sections[] = ['project' => $project, 'blocks' => $blocks];
            }
        }

        $current = $projectId !== null && $projectId > 0 ? Project::query()->find($projectId) : null;

        return view($mode === 'changelog' ? 'changelog.changelog' : 'changelog.roadmap', [
            'title' => $mode === 'changelog' ? __('Registro modifiche') : __('Rilasci'),
            'sections' => $sections,
            'showObsolete' => $showObsolete,
            'projectId' => $projectId,
            'isManager' => $current !== null ? ProjectPermissions::can($user, $current, 'manage.view') : $user->hasPermission('manage.view'),
        ]);
    }
}
