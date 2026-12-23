<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Tickets\TimeTracking;
use Illuminate\Support\Collection;

/**
 * Voci della barra laterale e del selettore progetti, con le stesse regole
 * di layout_print_sidebar() e layout_navbar_projects_list() del vecchio tracker.
 */
final class Navigation
{
    /**
     * @return list<array{route: string, title: string, icon: string, active: list<string>}>
     */
    public static function sidebar(User $user): array
    {
        $items = [
            ['route' => 'home', 'title' => __('Riepilogo personale'), 'icon' => 'fa-home', 'active' => ['home']],
            ['route' => 'tickets.index', 'title' => __('Visualizza anomalie'), 'icon' => 'fa-list-alt', 'active' => ['tickets.index', 'tickets.show', 'tickets.edit', 'tickets.status']],
        ];

        if (CurrentProject::canAny($user, 'recap.view')) {
            array_splice($items, 1, 0, [['route' => 'situation', 'title' => __('Situazione ticket'), 'icon' => 'fa-tachometer', 'active' => ['situation']]]);
            $items[] = ['route' => 'recap', 'title' => __('Recap ticket'), 'icon' => 'fa-hourglass-half', 'active' => ['recap']];
        }

        if (CurrentProject::canAny($user, 'tickets.report')) {
            $items[] = ['route' => 'tickets.create', 'title' => __('Nuova anomalia'), 'icon' => 'fa-edit', 'active' => ['tickets.create']];
        }

        $items[] = ['route' => 'changelog', 'title' => __('Registro modifiche'), 'icon' => 'fa-retweet', 'active' => ['changelog']];
        $items[] = ['route' => 'roadmap', 'title' => __('Rilasci'), 'icon' => 'fa-road', 'active' => ['roadmap']];

        if (CurrentProject::can($user, 'summary.view')) {
            $items[] = ['route' => 'summary', 'title' => __('Sommario'), 'icon' => 'fa-bar-chart-o', 'active' => ['summary']];
        }

        if (TimeTracking::enabled() && CurrentProject::canAny($user, 'time.report')) {
            $items[] = ['route' => 'time.report', 'title' => __('Tempo impiegato'), 'icon' => 'fa-clock-o', 'active' => ['time.report']];
        }

        if (Roles::allows($user->role, 'mcp.use')) {
            $items[] = ['route' => 'account.ai', 'title' => __('Assistenti AI'), 'icon' => 'fa-magic', 'active' => ['account.ai']];
        }

        if (self::manageRoute($user) !== null) {
            $items[] = ['route' => (string) self::manageRoute($user), 'title' => __('Gestisci'), 'icon' => 'fa-gears', 'active' => ['manage', 'manage.*', 'admin.*']];
        }

        return $items;
    }

    /**
     * Pagina di Gestisci da aprire (layout_manage_menu_link): la panoramica per
     * chi gestisce il sito, i progetti per chi gestisce solo quelli.
     */
    public static function manageRoute(User $user): ?string
    {
        if (Roles::allows($user->role, 'manage.view')) {
            return 'manage';
        }

        return CurrentProject::canAny($user, 'manage.view') ? 'admin.projects' : null;
    }

    /**
     * Progetti visibili in ordine ad albero: [progetto, profondità].
     *
     * @return list<array{0: Project, 1: int}>
     */
    public static function projectTree(User $user): array
    {
        /** @var Collection<int, Project> $projects */
        $projects = ProjectPermissions::visibleProjectList($user);
        $ids = $projects->pluck('id')->all();
        $byParent = $projects->groupBy(fn (Project $p): int => $p->parent_id !== null && in_array($p->parent_id, $ids, true) ? $p->parent_id : 0);

        $tree = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$tree, $byParent): void {
            foreach ($byParent->get($parent, collect()) as $project) {
                $tree[] = [$project, $depth];
                $walk($project->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $tree;
    }
}
