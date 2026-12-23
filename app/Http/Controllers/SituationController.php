<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Status;
use App\Models\User;
use App\Support\Tickets\Recap;
use App\Support\Tickets\Situation;
use App\Support\Ui\CurrentProject;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Situazione ticket: cosa sbloccare per primo, per chi coordina il lavoro. */
final class SituationController extends Controller
{
    /** Oltre questo numero l'elenco anomalie è lo strumento giusto. */
    private const MAX_ROWS = 200;

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        assert($user instanceof User);

        $current = CurrentProject::get($user);
        $projectIds = Recap::projectIds($user, $current);
        abort_if($projectIds === [] && ! CurrentProject::canAny($user, 'recap.view'), 403);

        $situation = new Situation($user, $projectIds);
        $view = $request->query('vista');
        $view = in_array($view, Situation::VIEWS, true) ? $view : null;
        $id = static function (string $key) use ($request): ?int {
            $value = $request->query($key);

            return is_string($value) && ctype_digit($value) ? (int) $value : null;
        };
        $status = $id('stato');
        $person = $id('persona');
        $project = $id('progetto');

        $byStatus = $situation->byStatus();
        $byPerson = $situation->byPerson();
        $byProject = $situation->byProject();
        $isFiltered = $view !== null || $status !== null || $person !== null || $project !== null;
        $rows = $situation->filtered($view, $status, $person, $project);
        // Senza filtri la prima fila: ciò che è in regola si vede solo su richiesta.
        if (! $isFiltered) {
            $rows = $rows->where('level', '!=', 'ok')->values();
        }
        $limit = $request->boolean('tutti') ? self::MAX_ROWS : max(1, (int) config('tracker.dashboard.rows', 12));

        return view('situation.index', [
            'title' => __('Situazione ticket'),
            'autoRefresh' => AccountController::prefs($user)['refresh_delay'],
            'project' => $current,
            'counts' => $situation->counts(),
            'first' => $situation->withTickets($situation->rows()->take(1))->first(),
            'groups' => $situation->withTickets($rows->take($limit))->groupBy('level'),
            'levelTotals' => $rows->countBy('level'),
            'shown' => min($limit, $rows->count()),
            'found' => $rows->count(),
            'canExpand' => ! $request->boolean('tutti') && $rows->count() > $limit,
            'isFiltered' => $isFiltered,
            'view' => $view,
            'filterLabel' => $this->filterLabel($status, $person, $project, $byStatus, $byPerson, $byProject),
            'status' => $status,
            'person' => $person,
            'projectFilter' => $project,
            'params' => array_filter(['vista' => $view, 'stato' => $status, 'persona' => $person, 'progetto' => $project], fn ($v): bool => $v !== null),
            'byStatus' => $byStatus,
            'byPerson' => $byPerson,
            'byProject' => $byProject,
            'trend' => $situation->trend(),
        ]);
    }

    /**
     * @param  Collection<int, array{status: Status, total: int, late: int}>  $statuses
     * @param  Collection<int, array{user: User|null, total: int, hot: int}>  $people
     * @param  Collection<int, array{id: int, name: string, total: int, hot: int}>  $projects
     */
    private function filterLabel(?int $status, ?int $person, ?int $project, $statuses, $people, $projects): ?string
    {
        $labels = [];
        if ($status !== null) {
            $match = $statuses->first(fn (array $r): bool => $r['status']->id === $status);
            $labels[] = $match !== null ? $match['status']->label() : __('Stato senza ticket');
        }
        if ($person !== null) {
            $user = $people->first(fn (array $r): bool => (int) $r['user']?->id === $person)['user'] ?? null;
            $labels[] = $user !== null ? ($user->name ?: $user->username) : __('Senza assegnatario');
        }
        if ($project !== null) {
            $labels[] = $projects->firstWhere('id', $project)['name'] ?? __('Progetto senza ticket');
        }

        return $labels === [] ? null : implode(' · ', $labels);
    }
}
