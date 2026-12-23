<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recap ticket (core/recap_api.php della versione personale del vecchio tracker):
 * anomalie negli stati del recap, ordinate per attesa nello stato.
 *
 * L'attesa parte dall'ultimo cambio di stato effettivo in cronologia (vecchio
 * diverso da nuovo); senza cambi registrati si stima dalla creazione.
 */
final class Recap
{
    public const PAGE_SIZE = 50;

    /**
     * Progetti del recap: il progetto corrente con i sottoprogetti (o tutti i
     * visibili) dove l'utente ha recap.view.
     *
     * @return list<int>
     */
    public static function projectIds(User $user, ?Project $current): array
    {
        $visible = ProjectPermissions::visibleProjectList($user);
        if ($current !== null) {
            $scope = [$current->id, ...IssueFilter::descendants($current->id)];
            $visible = $visible->whereIn('id', $scope);
        }

        return array_values($visible->filter(fn (Project $p) => ProjectPermissions::can($user, $p, 'recap.view'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Stati del recap (config/tracker/recap.php) nell'ordine configurato.
     *
     * @return Collection<int, Status>
     */
    public static function statuses(): Collection
    {
        /** @var list<string> $keys */
        $keys = config('tracker.recap.statuses', []);
        $statuses = Status::query()->whereIn('key', $keys)->where('is_active', true)->get()->keyBy('key');

        return collect($keys)->map(fn (string $key) => $statuses->get($key))->filter()->values();
    }

    /** Sottoquery: ultimo cambio di stato effettivo del ticket (null se non registrato). */
    public static function lastStatusChange(): Builder
    {
        return DB::table('ticket_history')->selectRaw('MAX(created_at)')
            ->whereColumn('ticket_history.ticket_id', 'tickets.id')
            ->where('field', 'status')
            ->whereColumn('old_value', '<>', 'new_value');
    }

    public static function ageDays(Carbon $since, Carbon $now): int
    {
        return max(0, (int) floor(($now->getTimestamp() - $since->getTimestamp()) / 86400));
    }

    /**
     * @param  list<int>  $projectIds
     * @return array{rows: list<array{ticket: Ticket, age: int, stale: bool, estimated: bool}>, total: int, urgent: int, stale: int, oldest: int, page: int, pages: int}
     */
    public static function report(User $user, array $projectIds, int $status, int $days, int $priority, int $page, ?Carbon $now = null): array
    {
        $now ??= now();
        $report = ['rows' => [], 'total' => 0, 'urgent' => 0, 'stale' => 0, 'oldest' => 0, 'page' => 1, 'pages' => 1];
        $statusIds = self::statuses()->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($status > 0) {
            $statusIds = array_values(array_intersect($statusIds, [$status]));
        }
        if ($projectIds === [] || $statusIds === []) {
            return $report;
        }

        // Tutte le anomalie in attesa contano per i totali: si leggono solo le date, i testi solo per la pagina.
        $candidates = [];
        $order = [];
        $tickets = ProjectPermissions::visibleTickets($user)->toBase()
            ->select(['tickets.id', 'tickets.created_at', 'tickets.priority'])
            ->selectSub(self::lastStatusChange(), 'status_changed')
            ->whereIn('tickets.project_id', $projectIds)
            ->whereIn('tickets.status_id', $statusIds)
            ->where('tickets.priority', '>=', $priority)
            ->lazyById(5000, 'tickets.id', 'id');
        foreach ($tickets as $ticket) {
            $since = (int) strtotime(($ticket->status_changed ?? $ticket->created_at).' UTC');
            $age = max(0, intdiv($now->getTimestamp() - $since, 86400));
            if ($age >= $days) {
                $id = (int) $ticket->id;
                $candidates[$id] = ['age' => $age, 'estimated' => $ticket->status_changed === null];
                $order[$id] = $since;
                $report['urgent'] += (int) $ticket->priority >= (int) config('tracker.fields.urgent_priority', 50) ? 1 : 0;
            }
        }
        // Lette per numero crescente e ordinate mantenendo l'ordine: a parità di attesa prima la più vecchia.
        asort($order);

        $staleDays = max(1, (int) config('tracker.recap.stale_days', 7));
        $report['total'] = count($candidates);
        $report['stale'] = count(array_filter($candidates, fn (array $row): bool => $row['age'] >= $staleDays));
        $report['oldest'] = $candidates === [] ? 0 : max(array_column($candidates, 'age'));
        $report['pages'] = max(1, (int) ceil($report['total'] / self::PAGE_SIZE));
        $report['page'] = min(max(1, $page), $report['pages']);

        $ids = array_slice(array_keys($order), ($report['page'] - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        $shown = ProjectPermissions::visibleTickets($user)->whereIn('tickets.id', $ids)->with(['status', 'project', 'handler', 'category'])->get()->keyBy('id');
        foreach ($ids as $id) {
            if ($shown->has($id)) {
                $report['rows'][] = ['ticket' => $shown->findOrFail($id), 'age' => $candidates[$id]['age'], 'stale' => $candidates[$id]['age'] >= $staleDays, 'estimated' => $candidates[$id]['estimated']];
            }
        }

        return $report;
    }
}
