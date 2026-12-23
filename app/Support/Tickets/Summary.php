<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\StatusType;
use App\Models\Category;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\Fields;
use App\Support\Locales;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabelle di summary_page.php (core/summary_api.php) calcolate sulle anomalie
 * visibili all'utente nel filtro dato.
 */
final class Summary
{
    /** $g_severity_multipliers */
    private const SEVERITY_MULTIPLIERS = [10 => 1, 20 => 2, 30 => 3, 40 => 2, 50 => 5, 60 => 8, 70 => 8, 80 => 10];

    /** $g_resolution_multipliers */
    private const RESOLUTION_MULTIPLIERS = [40 => 2, 50 => 1, 60 => 3, 70 => 5];

    /** Giorni della tabella «Per data» ($g_date_partitions). */
    public const DATE_PARTITIONS = [1, 2, 3, 7, 30, 60, 90, 180, 365];

    /** @var array<int, string> id dello stato => open, resolved o closed */
    private array $states = [];

    private ?int $total = null;

    /** @var list<int> */
    private array $openIds = [];

    /** @var list<string> chiavi degli stati risolti o chiusi (come in cronologia) */
    private array $resolvedKeys = [];

    /**
     * I conteggi li fa il database: in memoria arrivano solo i totali, anche con
     * centinaia di migliaia di anomalie.
     *
     * @param  array<string, mixed>  $filter
     */
    public function __construct(private readonly User $user, private readonly array $filter)
    {
        foreach (Status::query()->get() as $status) {
            $this->states[$status->id] = $status->type->value;
            if ($status->type === StatusType::Open) {
                $this->openIds[] = $status->id;
            } else {
                $this->resolvedKeys[] = $status->key;
            }
        }
    }

    /** @return Builder<Ticket> */
    private function tickets(): Builder
    {
        return IssueFilter::query($this->user, $this->filter)->reorder();
    }

    public function total(): int
    {
        return $this->total ??= $this->tickets()->count();
    }

    /**
     * Cambi di stato verso uno risolto o chiuso delle anomalie del filtro.
     */
    private function resolutions(): \Illuminate\Database\Query\Builder
    {
        return TicketHistory::query()->toBase()->where('ticket_history.field', 'status')->whereIn('ticket_history.new_value', $this->resolvedKeys)
            ->whereIn('ticket_history.ticket_id', $this->tickets()->select('tickets.id')->toBase());
    }

    /**
     * Numero di anomalie per valore di $columns (es. gravità e stato).
     *
     * @return Collection<int, \stdClass> righe con le colonne richieste e «total»
     */
    private function counts(string ...$columns): Collection
    {
        $names = array_map(static fn (string $column): string => 'tickets.'.$column, $columns);

        return $this->tickets()->toBase()->select([...$names, DB::raw('COUNT(*) as total')])->groupBy($names)->get();
    }

    /**
     * Righe [etichetta, criteri, aperto, risolto, chiuso, totale] per ogni valore di $column.
     *
     * @param  callable(int): string  $label
     * @param  callable(int): array<string, mixed>  $criteria
     * @return list<array<string, mixed>>
     */
    private function groupBy(string $column, callable $label, callable $criteria): array
    {
        $rows = [];
        foreach ($this->counts($column, 'status_id')->whereNotNull($column)->groupBy($column) as $value => $group) {
            $rows[] = ['label' => $label((int) $value), 'criteria' => $criteria((int) $value)] + $this->byState($group);
        }

        return $rows;
    }

    /**
     * @param  Collection<int, \stdClass>  $group
     * @return array{open: int, resolved: int, closed: int, total: int}
     */
    private function byState(Collection $group): array
    {
        $counts = ['open' => 0, 'resolved' => 0, 'closed' => 0, 'total' => 0];
        foreach ($group as $row) {
            $total = (int) $row->total;
            match ($this->states[(int) $row->status_id]) {
                'open' => $counts['open'] += $total,
                'resolved' => $counts['resolved'] += $total,
                default => $counts['closed'] += $total,
            };
            $counts['total'] += $total;
        }

        return $counts;
    }

    /** @return list<array<string, mixed>> */
    public function byProject(): array
    {
        $names = Project::query()->pluck('name', 'id');

        return $this->sorted($this->groupBy('project_id', fn (int $id) => (string) $names->get($id), fn (int $id) => ['project_id' => [$id]]));
    }

    /** @return list<array<string, mixed>> */
    public function byStatus(): array
    {
        $statuses = Status::query()->ordered()->get()->keyBy('id');
        $order = $statuses->keys()->flip();
        // Ogni stato ha un solo tipo: le altre due colonne restano vuote.
        $rows = array_map(function (array $row): array {
            $own = $this->states[$row['criteria']['status'][0]];

            return array_merge($row, array_fill_keys(array_diff(['open', 'resolved', 'closed'], [$own]), null));
        }, $this->groupBy('status_id', fn (int $id) => (string) $statuses->get($id)?->label(), fn (int $id) => ['status' => [$id]]));
        usort($rows, fn ($a, $b) => ($order[$a['criteria']['status'][0]] ?? 0) <=> ($order[$b['criteria']['status'][0]] ?? 0));

        return $rows;
    }

    /**
     * @param  array<int, string>  $labels
     * @return list<array<string, mixed>>
     */
    public function byEnum(string $field, array $labels): array
    {
        $rows = $this->groupBy($field, fn (int $v) => (string) ($labels[$v] ?? $v), fn (int $v) => [$field => [$v]]);
        usort($rows, fn ($a, $b) => $a['criteria'][$field][0] <=> $b['criteria'][$field][0]);

        return $rows;
    }

    /**
     * Per nome: progetti diversi possono avere categorie con lo stesso nome.
     *
     * @return list<array<string, mixed>>
     */
    public function byCategory(): array
    {
        $names = Category::query()->pluck('name', 'id');
        $rows = [];
        foreach ($this->counts('category_id', 'status_id')->whereNotNull('category_id')->groupBy(fn (\stdClass $row): string => (string) $names->get($row->category_id)) as $name => $group) {
            $rows[] = ['label' => (string) $name, 'criteria' => ['category_id' => [(string) $name]]] + $this->byState($group);
        }

        return $this->sorted($rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function byHandler(): array
    {
        $names = $this->names('handler_id');
        $rows = $this->groupBy('handler_id', fn (int $id) => $names[$id] ?? '', fn (int $id) => ['handler_id' => [$id]]);

        return $this->sorted(array_map(fn (array $row): array => $row + ['user_id' => (int) $row['criteria']['handler_id'][0]], $rows));
    }

    /**
     * Prime dieci righe per segnalatore, per numero di anomalie.
     *
     * @return list<array<string, mixed>>
     */
    public function byReporter(): array
    {
        $names = $this->names('reporter_id');
        $rows = $this->groupBy('reporter_id', fn (int $id) => $names[$id] ?? '', fn (int $id) => ['reporter_id' => [$id]]);
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['label'], $b['label']));

        return array_slice($rows, 0, 10);
    }

    /**
     * Statistiche in giorni sulla risoluzione delle anomalie risolte o chiuse.
     *
     * @return array{longest: Ticket|null, max: int, average: int, total: int}
     */
    public function timeStats(): array
    {
        $count = 0;
        $total = 0;
        $longest = null;
        $max = 0;
        $rows = $this->tickets()->toBase()->whereNotIn('tickets.status_id', $this->openIds)
            ->select(['tickets.id', 'tickets.created_at', DB::raw('COALESCE(tickets.status_changed_at, tickets.updated_at) as ended_at')])
            ->lazyById(5000, 'tickets.id', 'id');
        foreach ($rows as $row) {
            $value = intdiv(max(0, (int) strtotime($row->ended_at.' UTC') - (int) strtotime($row->created_at.' UTC')), 86400);
            $count++;
            $total += $value;
            if ($value >= $max) {
                $max = $value;
                $longest = (int) $row->id;
            }
        }

        return [
            'longest' => $longest === null ? null : Ticket::query()->find($longest),
            'max' => $max,
            'average' => $count === 0 ? 0 : (int) round($total / $count),
            'total' => $total,
        ];
    }

    /**
     * Anomalie aperte e risolte negli ultimi N giorni.
     *
     * @return list<array{days: int, opened: int, resolved: int, criteria: array<string, mixed>}>
     */
    public function byDate(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->setTimezone(LocalTime::zone());
        $starts = array_map(fn (int $days): Carbon => $now->copy()->subDays($days), self::DATE_PARTITIONS);
        $opened = $this->openedBetween(array_map(fn (Carbon $from): array => [$from, null], $starts));

        $query = $this->resolutions()->where('ticket_history.created_at', '>=', $starts[count($starts) - 1]->copy()->utc());
        foreach ($starts as $i => $from) {
            $query->selectRaw('COUNT(DISTINCT CASE WHEN ticket_history.created_at >= ? THEN ticket_history.ticket_id END) as c'.$i, [$from->copy()->utc()->toDateTimeString()]);
        }
        $resolved = (array) $query->first();

        return array_map(fn (int $days, Carbon $from, int $i): array => [
            'days' => $days,
            'opened' => $opened[$i],
            'resolved' => (int) ($resolved['c'.$i] ?? 0),
            'criteria' => ['status' => [IssueFilter::ANY], 'filter_by_date' => true, 'start_date' => $from->toDateString(), 'end_date' => $now->toDateString()],
        ], self::DATE_PARTITIONS, $starts, array_keys($starts));
    }

    /**
     * Anomalie inserite in ciascun intervallo (fine esclusa; null = fino a ora).
     *
     * @param  list<array{0: Carbon, 1: Carbon|null}>  $ranges
     * @return list<int>
     */
    private function openedBetween(array $ranges): array
    {
        $query = $this->tickets()->toBase()->select([]);
        foreach ($ranges as $i => [$from, $to]) {
            $bounds = [$from->copy()->utc()->toDateTimeString(), $to?->copy()->utc()->toDateTimeString() ?? '9999-12-31 00:00:00'];
            // @phpstan-ignore argument.type ($i è la posizione nell'elenco, mai un valore dell'utente)
            $query->selectRaw('SUM(CASE WHEN tickets.created_at >= ? AND tickets.created_at < ? THEN 1 ELSE 0 END) as c'.$i, $bounds);
        }
        $counts = (array) $query->first();

        return array_map(fn (int $i): int => (int) ($counts['c'.$i] ?? 0), array_keys($ranges));
    }

    /**
     * Grafico: anomalie aperte e risolte per settimana (ultime $weeks settimane).
     *
     * @return list<array{label: string, opened: int, resolved: int}>
     */
    public function weeklyTrend(int $weeks = 12, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->setTimezone(LocalTime::zone());
        $start = $now->copy()->startOfWeek()->subWeeks($weeks - 1);
        $ranges = array_map(fn (int $i): array => [$start->copy()->addWeeks($i), $start->copy()->addWeeks($i + 1)], range(0, $weeks - 1));
        $opened = $this->openedBetween($ranges);

        // Prima risoluzione di ogni anomalia nel periodo.
        $resolved = array_fill(0, $weeks, 0);
        $rows = $this->resolutions()->where('ticket_history.created_at', '>=', $start->copy()->utc())
            ->groupBy('ticket_history.ticket_id')->selectRaw('MIN(ticket_history.created_at) as resolved_at')->get();
        foreach ($rows as $row) {
            $index = self::rangeOf($ranges, (string) $row->resolved_at);
            if ($index !== null) {
                $resolved[$index]++;
            }
        }

        return array_map(fn (array $range, int $i): array => ['label' => Locales::date($range[0], 'd/m'), 'opened' => $opened[$i], 'resolved' => $resolved[$i]], $ranges, array_keys($ranges));
    }

    /**
     * Grafico: giorni medi dall'apertura alla prima risoluzione, per mese.
     *
     * @return list<array{label: string, days: float|null, count: int}>
     */
    public function monthlyResolutionTime(int $months = 6, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->setTimezone(LocalTime::zone());
        $start = $now->copy()->startOfMonth()->subMonths($months - 1);
        $ranges = array_map(fn (int $i): array => [$start->copy()->addMonths($i), $start->copy()->addMonths($i + 1)], range(0, $months - 1));

        $days = array_fill(0, $months, 0.0);
        $counts = array_fill(0, $months, 0);
        $rows = $this->resolutions()->join('tickets', 'tickets.id', '=', 'ticket_history.ticket_id')
            ->groupBy('ticket_history.ticket_id', 'tickets.created_at')->havingRaw('MIN(ticket_history.created_at) >= ?', [$start->copy()->utc()->toDateTimeString()])
            ->selectRaw('MIN(ticket_history.created_at) as resolved_at, tickets.created_at as opened_at')->get();
        foreach ($rows as $row) {
            $index = self::rangeOf($ranges, (string) $row->resolved_at);
            if ($index !== null) {
                $counts[$index]++;
                $days[$index] += max(0, (int) strtotime($row->resolved_at.' UTC') - (int) strtotime($row->opened_at.' UTC')) / 86400;
            }
        }

        return array_map(fn (array $range, int $i): array => [
            'label' => $range[0]->translatedFormat('M y'),
            'days' => $counts[$i] === 0 ? null : round($days[$i] / $counts[$i], 1),
            'count' => $counts[$i],
        ], $ranges, array_keys($ranges));
    }

    /**
     * @param  list<array{0: Carbon, 1: Carbon}>  $ranges
     */
    private static function rangeOf(array $ranges, string $utc): ?int
    {
        $at = (int) strtotime($utc.' UTC');
        foreach ($ranges as $i => [$from, $to]) {
            if ($at >= $from->getTimestamp() && $at < $to->getTimestamp()) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Le dieci anomalie aperte con più modifiche in cronologia.
     *
     * @return list<array{ticket: Ticket, score: int}>
     */
    public function mostActive(): array
    {
        $scores = $this->tickets()->toBase()->whereIn('tickets.status_id', $this->openIds)
            ->select(['tickets.id', DB::raw('(SELECT COUNT(*) FROM ticket_history WHERE ticket_history.ticket_id = tickets.id) as score')])
            ->orderByDesc('score')->orderBy('tickets.id')->limit(10)->pluck('score', 'id');
        $tickets = Ticket::query()->whereKey($scores->keys())->get()->keyBy('id');

        return array_values($scores->map(fn ($score, $id): array => ['ticket' => $tickets->findOrFail($id), 'score' => (int) $score])->all());
    }

    /**
     * Le dieci anomalie aperte da più giorni.
     *
     * @return list<array{ticket: Ticket, days: int}>
     */
    public function longestOpen(?Carbon $now = null): array
    {
        $now ??= now();
        $tickets = $this->tickets()->whereIn('tickets.status_id', $this->openIds)->orderBy('tickets.created_at')->orderBy('tickets.id')->limit(10)->get();

        return array_values($tickets->map(fn (Ticket $t): array => ['ticket' => $t, 'days' => intdiv(max(0, $now->getTimestamp() - $t->created_at->getTimestamp()), 86400)])->all());
    }

    /**
     * «Segnalatore per efficacia»: gravità pesata, falsi positivi e totale.
     *
     * @return list<array{label: string, severity: int, errors: int, total: int}>
     */
    public function reporterEffectiveness(): array
    {
        $names = $this->names('reporter_id');
        $rows = [];
        foreach ($this->counts('reporter_id', 'severity', 'resolution', 'status_id')->groupBy('reporter_id') as $id => $group) {
            $severity = 0;
            $errors = 0;
            foreach ($group as $row) {
                $weight = (self::SEVERITY_MULTIPLIERS[(int) $row->severity] ?? 1) * (int) $row->total;
                $severity += $weight;
                if ($this->states[(int) $row->status_id] !== StatusType::Open->value) {
                    $errors += $weight * (self::RESOLUTION_MULTIPLIERS[(int) $row->resolution] ?? 0);
                }
            }
            $rows[] = ['label' => $names[$id] ?? '', 'severity' => $severity, 'errors' => $errors, 'total' => $severity - $errors];
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return array_slice($rows, 0, 10);
    }

    /**
     * Righe per utente con il conteggio per ogni motivazione.
     *
     * @return list<array{label: string, user_id: int, counts: array<int|string, int>, total: int, percent: int}>
     */
    public function byResolution(string $userField, bool $developer): array
    {
        $names = $this->names($userField);
        $rows = [];
        foreach ($this->counts($userField, 'resolution')->whereNotNull($userField)->groupBy($userField) as $userId => $group) {
            $counts = array_fill_keys(array_keys(config('tracker.fields.resolutions')), 0);
            foreach ($group as $row) {
                $counts[(int) $row->resolution] = (int) $row->total;
            }
            $total = array_sum($counts);
            // Sviluppatore: % corrette (risolta); segnalatore: % false (da «incapace di riprodurla» in su, tranne «sospesa»).
            $hits = $developer ? ($counts[20] ?? 0) : collect($counts)->filter(fn ($c, $res) => $res >= 40 && $res !== 80)->sum();
            $rows[] = ['label' => $names[$userId] ?? '', 'user_id' => (int) $userId, 'counts' => $counts, 'total' => $total, 'percent' => $total > 0 ? (int) round($hits * 100 / $total) : 0];
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sorted(array $rows): array
    {
        usort($rows, fn ($a, $b) => strcasecmp((string) $a['label'], (string) $b['label']));

        return $rows;
    }

    /**
     * Nomi degli utenti che compaiono in $column.
     *
     * @return array<int, string>
     */
    private function names(string $column): array
    {
        return User::query()->whereIn('id', $this->tickets()->select('tickets.'.$column)->toBase())->get(['id', 'name', 'username'])
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name !== '' ? $user->name : $user->username])->all();
    }

    /** @return array<int, string> */
    public static function priorities(): array
    {
        return Fields::priorities();
    }
}
