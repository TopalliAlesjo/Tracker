<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\StatusType;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\Locales;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Situazione ticket (cruscotto dei manager): i ticket aperti divisi per quanto
 * serve un intervento. Soglie e testi in config/tracker/dashboard.php.
 *
 * - now: urgente o immediato, e fermo oltre la soglia o scaduto;
 * - soon: urgente, oppure scaduto, oppure importante e fermo oltre la soglia;
 * - watch: fermo oltre la soglia, oppure importante e senza assegnatario;
 * - ok: tutto il resto.
 *
 * Ordine: livello, priorità (urgente e immediata insieme), prima chi aspetta
 * solo il rilascio, poi priorità esatta, gravità e giorni di attesa.
 *
 * @phpstan-type Row array{id: int, project_id: int, handler_id: int, status_id: int, level: string, days: int, late: bool, overdue: int|null, release: bool}
 * @phpstan-type FullRow array{id: int, project_id: int, handler_id: int, status_id: int, level: string, days: int, late: bool, overdue: int|null, release: bool, ticket: Ticket, next: string}
 */
final class Situation
{
    public const LEVELS = [
        'now' => ['Da sbloccare subito', 'Urgenti, fermi da troppo tempo o già scaduti'],
        'soon' => ['Richiedono attenzione', 'Urgenti appena arrivati, scaduti o importanti ma fermi'],
        'watch' => ['Da tenere d\'occhio', 'Fermi da un po\', oppure importanti e senza nessuno che li segua'],
        'ok' => ['In regola', 'Procedono nei tempi'],
    ];

    /** Viste apribili dai riquadri in alto. */
    public const VIEWS = ['subito', 'attenzione', 'rilascio', 'scaduti', 'liberi', 'tutti'];

    /** @var Collection<int, Row> */
    private Collection $rows;

    /** @var array<int, Status> */
    private array $statuses;

    private Carbon $now;

    /**
     * @param  list<int>  $projectIds
     */
    public function __construct(private readonly User $user, private readonly array $projectIds, ?Carbon $now = null)
    {
        $this->now = $now ?? now();
        $this->statuses = Status::query()->get()->keyBy('id')->all();
        $open = array_keys(array_filter($this->statuses, fn (Status $s): bool => $s->type === StatusType::Open));

        $rows = [];
        $order = [];
        // Qui servono tutti i ticket aperti insieme: solo i campi che contano, a blocchi.
        $tickets = ProjectPermissions::visibleTickets($user)->toBase()
            ->select(['tickets.id', 'tickets.project_id', 'tickets.handler_id', 'tickets.status_id', 'tickets.priority', 'tickets.severity', 'tickets.due_date', 'tickets.created_at'])
            ->selectSub(Recap::lastStatusChange(), 'status_changed')
            ->whereIn('tickets.project_id', $projectIds)
            ->whereIn('tickets.status_id', $open)
            ->lazyById(5000, 'tickets.id', 'id');
        foreach ($tickets as $ticket) {
            $row = $this->row($ticket);
            $order[] = self::rank($row, (int) $ticket->priority, (int) $ticket->severity);
            $rows[] = $row;
        }
        asort($order, SORT_STRING);
        $this->rows = collect(array_keys($order))->map(fn (int $i): array => $rows[$i]);
    }

    /**
     * Righe da mostrare, con l'anomalia completa e il prossimo passo.
     *
     * @param  Collection<int, Row>  $rows
     * @return Collection<int, FullRow>
     */
    public function withTickets(Collection $rows): Collection
    {
        $tickets = ProjectPermissions::visibleTickets($this->user)->whereIn('tickets.id', $rows->pluck('id'))
            ->with(['status', 'project', 'handler'])->get()->keyBy('id');

        $full = [];
        foreach ($rows as $row) {
            $ticket = $tickets->get($row['id']);
            if ($ticket !== null) {
                $full[] = [...$row, 'ticket' => $ticket, 'next' => (string) __((string) config('tracker.dashboard.next_steps.'.$ticket->status->key, 'Da portare avanti'))];
            }
        }

        return collect($full);
    }

    /**
     * @return Collection<int, Row>
     */
    public function rows(): Collection
    {
        return $this->rows;
    }

    /**
     * Righe di una vista, di uno stato, di una persona (0 = nessuno) o di un progetto.
     *
     * @return Collection<int, Row>
     */
    public function filtered(?string $view, ?int $status = null, ?int $person = null, ?int $project = null): Collection
    {
        return $this->rows->filter(fn (array $row): bool => match ($view) {
            'subito' => $row['level'] === 'now',
            'attenzione' => $row['level'] === 'soon',
            'rilascio' => $row['release'],
            'scaduti' => $row['overdue'] !== null,
            'liberi' => $row['handler_id'] === 0,
            default => true,
        }
            && ($status === null || $row['status_id'] === $status)
            && ($person === null || $row['handler_id'] === $person)
            && ($project === null || $row['project_id'] === $project))->values();
    }

    /**
     * Numeri in alto: vista => quanti.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = [];
        foreach (self::VIEWS as $view) {
            $counts[$view] = $this->filtered($view)->count();
        }

        return $counts;
    }

    /**
     * Stati con ticket aperti, nell'ordine del workflow.
     *
     * @return Collection<int, array{status: Status, total: int, late: int}>
     */
    public function byStatus(): Collection
    {
        return $this->rows->groupBy('status_id')
            ->map(fn (Collection $g, int $id): array => ['status' => $this->statuses[$id], 'total' => $g->count(), 'late' => $g->where('late', true)->count()])
            ->sortBy(fn (array $r): array => [$r['status']->position, $r['status']->id])->values();
    }

    /**
     * Persone con ticket aperti: prima chi ne ha di più da sbloccare; «nessuno» in fondo.
     *
     * @return Collection<int, array{user: User|null, total: int, hot: int}>
     */
    public function byPerson(): Collection
    {
        $users = User::query()->whereIn('id', $this->rows->pluck('handler_id')->unique())->get()->keyBy('id');

        return $this->rows->groupBy('handler_id')
            ->map(fn (Collection $g, int $id): array => ['user' => $users->get($id), 'total' => $g->count(), 'hot' => self::hot($g)])
            ->sortBy(fn (array $r): array => [$r['user'] === null ? 1 : 0, -$r['hot'], -$r['total'], $r['user']->name ?? ''])->values();
    }

    /**
     * @return Collection<int, array{id: int, name: string, total: int, hot: int}>
     */
    public function byProject(): Collection
    {
        $names = Project::query()->whereIn('id', $this->projectIds)->pluck('name', 'id');

        return $this->rows->groupBy('project_id')
            ->map(fn (Collection $g, int $id): array => ['id' => $id, 'name' => (string) $names->get($id), 'total' => $g->count(), 'hot' => self::hot($g)])
            ->sortBy(fn (array $r): array => [-$r['hot'], -$r['total'], $r['name']])->values();
    }

    /**
     * Ticket aperti e risolti per settimana (lunedì), l'ultima è quella in corso.
     *
     * @return list<array{label: string, opened: int, resolved: int}>
     */
    public function trend(int $weeks = 8): array
    {
        // Le settimane iniziano il lunedì a mezzanotte dell'utente, non in UTC.
        $start = $this->now->copy()->setTimezone(LocalTime::zone())->startOfWeek()->subWeeks($weeks - 1);
        $visible = fn () => ProjectPermissions::visibleTickets($this->user)->whereIn('tickets.project_id', $this->projectIds);
        $done = array_values(array_map(fn (Status $s): string => $s->key, array_filter($this->statuses, fn (Status $s): bool => $s->type !== StatusType::Open)));
        $since = $start->copy()->utc()->toDateTimeString();

        $ends = array_map(fn (int $i): int => $start->copy()->addWeeks($i + 1)->getTimestamp(), range(0, $weeks - 1));
        $perWeek = static function (Collection $dates) use ($ends): array {
            $counts = array_fill(0, count($ends), 0);
            foreach ($dates as $date) {
                $at = self::timestamp((string) $date);
                $week = array_find_key($ends, static fn (int $end): bool => $at < $end);
                if ($week !== null) {
                    $counts[$week]++;
                }
            }

            return $counts;
        };

        $opened = $perWeek($visible()->toBase()->where('tickets.created_at', '>=', $since)->pluck('tickets.created_at'));
        // Un ticket chiuso dopo essere stato risolto conta una volta sola, dalla prima risoluzione.
        $resolved = $perWeek(TicketHistory::query()->toBase()->where('field', 'status')->whereIn('new_value', $done)
            ->whereIn('ticket_id', $visible()->select('tickets.id')->toBase())
            ->groupBy('ticket_id')->havingRaw('MIN(created_at) >= ?', [$since])->selectRaw('MIN(created_at) as resolved_at')->pluck('resolved_at'));

        return array_map(fn (int $i): array => ['label' => Locales::date($start->copy()->addWeeks($i), 'd/m'), 'opened' => $opened[$i], 'resolved' => $resolved[$i]], range(0, $weeks - 1));
    }

    /** Giorni nello stesso stato oltre i quali un ticket di questa priorità è fermo. */
    public static function maxDays(int $priority): int
    {
        /** @var array<int, int> $limits */
        $limits = config('tracker.dashboard.max_days', []);
        krsort($limits);
        foreach ($limits as $from => $days) {
            if ($priority >= $from) {
                return max(1, $days);
            }
        }

        return 7;
    }

    /**
     * @return Row
     */
    private function row(\stdClass $ticket): array
    {
        $now = $this->now->getTimestamp();
        $days = self::days(self::timestamp((string) ($ticket->status_changed ?? $ticket->created_at)), $now);
        $priority = (int) $ticket->priority;
        $late = $days >= self::maxDays($priority);
        $due = $ticket->due_date !== null ? self::timestamp((string) $ticket->due_date) : null;
        $overdue = $due !== null && $due < $now ? self::days($due, $now) : null;
        $urgent = $priority >= (int) config('tracker.fields.urgent_priority', 50);
        $important = $priority >= (int) config('tracker.fields.high_priority', 40)
            || (int) $ticket->severity >= (int) config('tracker.fields.significant_severity', 60);
        $status = $this->statuses[(int) $ticket->status_id];

        return [
            'id' => (int) $ticket->id,
            'project_id' => (int) $ticket->project_id,
            'handler_id' => (int) $ticket->handler_id,
            'status_id' => $status->id,
            'level' => match (true) {
                $urgent && ($late || $overdue !== null) => 'now',
                $urgent || $overdue !== null || ($important && $late) => 'soon',
                $late || ($important && $ticket->handler_id === null) => 'watch',
                default => 'ok',
            },
            'days' => $days,
            'late' => $late,
            'overdue' => $overdue,
            'release' => in_array($status->key, (array) config('tracker.dashboard.release_statuses', []), true),
        ];
    }

    /**
     * Chiave di ordinamento: il valore più basso viene prima.
     *
     * @param  Row  $row
     */
    private static function rank(array $row, int $priority, int $severity): string
    {
        return sprintf('%d|%05d|%d|%05d|%05d|%07d|%012d',
            (int) array_search($row['level'], array_keys(self::LEVELS), true),
            10000 - min($priority, (int) config('tracker.fields.urgent_priority', 50)),
            $row['release'] ? 0 : 1,
            10000 - $priority,
            10000 - $severity,
            max(0, 9999999 - $row['days']),
            $row['id'],
        );
    }

    private static function timestamp(string $utc): int
    {
        return (int) strtotime($utc.' UTC');
    }

    private static function days(int $since, int $now): int
    {
        return max(0, intdiv($now - $since, 86400));
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private static function hot(Collection $rows): int
    {
        return $rows->where('level', 'now')->count();
    }
}
