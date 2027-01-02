<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Projects\AccessCache;
use App\Support\Projects\ProjectPermissions;
use App\Support\Ui\CurrentProject;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Filtro dell'elenco anomalie con gli stessi campi e valori speciali del
 * filtro del vecchio tracker (core/filter_api.php): 0 = [qualsiasi], -1 = [me stesso],
 * -2 = [nessuno], -3 = [attuale] (solo per il progetto).
 *
 * Il filtro è un array semplice: si salva così com'è nelle preferenze
 * (filtro corrente) e nei filtri salvati, e si passa nell'indirizzo.
 */
final class IssueFilter
{
    public const ANY = 0;

    public const MYSELF = -1;

    public const NONE = -2;

    public const CURRENT = -3;

    /**
     * Stato: «tutti tranne i chiusi», salvato così e non come elenco di id, così
     * uno stato aggiunto dopo compare anche nei filtri già salvati.
     */
    public const NOT_CLOSED = -4;

    /** Valori accettati per campo: oltre, il filtro servirebbe solo a rallentare le pagine. */
    public const MAX_VALUES = 1000;

    /** Campi a scelta multipla di interi. */
    private const INT_LISTS = ['project_id', 'status', 'handler_id', 'reporter_id', 'priority', 'severity', 'resolution', 'reproducibility', 'monitor_user_id', 'note_user_id', 'collaborator_id'];

    /** Campi a scelta multipla di nomi (uguali tra progetti, come nel vecchio tracker). */
    private const NAME_LISTS = ['category_id', 'version', 'fixed_in_version', 'target_version'];

    /** Ordinamenti disponibili: chiave del filtro => colonna. */
    public const SORTS = [
        'priority' => 'tickets.priority',
        'id' => 'tickets.id',
        'category_id' => 'category_name',
        'severity' => 'tickets.severity',
        'status' => 'status_position',
        'last_updated' => 'tickets.updated_at',
        'summary' => 'tickets.summary',
        'project_id' => 'project_name',
        'handler_id' => 'handler_name',
        'reporter_id' => 'reporter_name',
        'date_submitted' => 'tickets.created_at',
        'due_date' => 'tickets.due_date',
        'resolution' => 'tickets.resolution',
        'reproducibility' => 'tickets.reproducibility',
        'view_state' => 'tickets.is_private',
    ];

    /** Etichette per la scelta dell'ordinamento nel filtro. */
    public const SORT_LABELS = [
        'priority' => 'Priorità',
        'id' => 'ID anomalia',
        'category_id' => 'Categoria',
        'severity' => 'Gravità',
        'status' => 'Stato',
        'last_updated' => 'Ultima modifica',
        'summary' => 'Riassunto',
    ];

    /**
     * Filtro predefinito: tutti gli stati tranne i chiusi, ordinati per ultima
     * modifica (come il filtro di default del vecchio tracker, hide_status = closed).
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'project_id' => [self::CURRENT],
            'status' => self::notClosedStatusIds(),
            'handler_id' => [self::ANY],
            'reporter_id' => [self::ANY],
            'category_id' => [],
            'priority' => [self::ANY],
            'severity' => [self::ANY],
            'view_state' => 0,
            'resolution' => [self::ANY],
            'reproducibility' => [self::ANY],
            'monitor_user_id' => [self::ANY],
            'note_user_id' => [self::ANY],
            'collaborator_id' => [self::ANY],
            'sticky' => true,
            'match_type' => 0,
            'tag_string' => '',
            'relationship_type' => -1,
            'relationship_bug' => 0,
            'filter_by_date' => false,
            'start_date' => null,
            'end_date' => null,
            'filter_by_last_updated_date' => false,
            'last_updated_start_date' => null,
            'last_updated_end_date' => null,
            'version' => [],
            'fixed_in_version' => [],
            'target_version' => [],
            'per_page' => (int) config('tracker.fields.per_page', 50),
            'highlight_changed' => 6,
            'sort' => ['last_updated'],
            'dir' => ['DESC'],
            'search' => '',
            'overdue' => false,
        ];
    }

    /**
     * Filtro corrente dell'utente (nel vecchio tracker resta salvato tra le sessioni).
     *
     * @return array<string, mixed>
     */
    public static function current(User $user): array
    {
        $saved = $user->preferences['filter'] ?? null;

        return is_array($saved) ? self::normalize($saved) : self::defaults();
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    public static function saveCurrent(User $user, array $filter): void
    {
        $stored = self::forStorage(self::normalize($filter));
        $user->updatePreferences(static fn (array $preferences): array => ['filter' => $stored] + $preferences);
    }

    /**
     * Filtro da salvare (filtro corrente o filtro memorizzato): «tutti gli stati
     * tranne i chiusi» diventa NOT_CLOSED.
     *
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public static function forStorage(array $filter): array
    {
        $status = array_map('intval', (array) ($filter['status'] ?? []));
        $notClosed = self::notClosedStatusIds();
        sort($status);
        sort($notClosed);
        if ($status !== [] && $status === $notClosed && $notClosed !== [self::ANY]) {
            $filter['status'] = [self::NOT_CLOSED];
        }

        return $filter;
    }

    /**
     * Ripulisce un filtro arrivato da un modulo, da un indirizzo o dal database:
     * campi sconosciuti scartati, tipi forzati, «qualsiasi» esclusivo.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $base  valori di partenza (default: filtro predefinito)
     * @return array<string, mixed>
     */
    public static function normalize(array $input, ?array $base = null): array
    {
        $filter = $base ?? self::defaults();

        foreach (self::INT_LISTS as $field) {
            if (array_key_exists($field, $input)) {
                $values = array_values(array_unique(array_map('intval', array_filter((array) $input[$field], 'is_scalar'))));
                // [qualsiasi] esclude gli altri valori; nessun valore vale [qualsiasi].
                $filter[$field] = $values === [] || in_array(self::ANY, $values, true) ? [self::ANY] : array_slice($values, 0, self::MAX_VALUES);
            }
        }
        if (in_array(self::NOT_CLOSED, (array) ($filter['status'] ?? []), true)) {
            $filter['status'] = self::notClosedStatusIds();
        }
        if (($filter['project_id'] ?? []) === [self::ANY] && array_key_exists('project_id', $input) && ! in_array('0', array_map('strval', array_filter((array) $input['project_id'], 'is_scalar')), true)) {
            $filter['project_id'] = [self::CURRENT];
        }

        foreach (self::NAME_LISTS as $field) {
            if (array_key_exists($field, $input)) {
                $values = array_values(array_unique(array_map('strval', array_filter((array) $input[$field], 'is_scalar'))));
                $filter[$field] = in_array('0', $values, true) ? [] : array_slice(array_values(array_filter($values, fn (string $v): bool => $v !== '')), 0, self::MAX_VALUES);
            }
        }

        foreach (['view_state', 'match_type', 'relationship_type', 'relationship_bug', 'per_page', 'highlight_changed'] as $field) {
            if (array_key_exists($field, $input) && is_scalar($input[$field])) {
                $filter[$field] = (int) $input[$field];
            }
        }
        $filter['view_state'] = in_array($filter['view_state'], [0, 10, 50], true) ? $filter['view_state'] : 0;
        $filter['match_type'] = $filter['match_type'] === 1 ? 1 : 0;
        $filter['per_page'] = max(1, min(1000, (int) $filter['per_page']));
        $filter['highlight_changed'] = max(0, (int) $filter['highlight_changed']);

        foreach (['sticky', 'filter_by_date', 'filter_by_last_updated_date', 'overdue'] as $field) {
            if (array_key_exists($field, $input)) {
                $filter[$field] = filter_var($input[$field], FILTER_VALIDATE_BOOLEAN) || $input[$field] === 'on';
            }
        }

        foreach (['tag_string', 'search'] as $field) {
            if (array_key_exists($field, $input) && is_scalar($input[$field])) {
                $filter[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }

        foreach (['start' => 'start_date', 'end' => 'end_date', 'last_updated_start' => 'last_updated_start_date', 'last_updated_end' => 'last_updated_end_date'] as $prefix => $field) {
            if (isset($input[$prefix.'_year'], $input[$prefix.'_month'], $input[$prefix.'_day'])) {
                $filter[$field] = self::validDate((int) $input[$prefix.'_year'], (int) $input[$prefix.'_month'], (int) $input[$prefix.'_day']);
            } elseif (array_key_exists($field, $input)) {
                $filter[$field] = is_string($input[$field]) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $input[$field], $m) === 1
                    ? self::validDate((int) $m[1], (int) $m[2], (int) $m[3])
                    : null;
            }
        }

        if (array_key_exists('sort', $input)) {
            $sorts = array_values((array) $input['sort']);
            $dirs = array_values((array) ($input['dir'] ?? []));
            $filter['sort'] = [];
            $filter['dir'] = [];
            foreach ($sorts as $i => $sort) {
                if (is_string($sort) && array_key_exists($sort, self::SORTS) && ! in_array($sort, $filter['sort'], true)) {
                    $filter['sort'][] = $sort;
                    $filter['dir'][] = is_string($dirs[$i] ?? null) && strtoupper($dirs[$i]) === 'ASC' ? 'ASC' : 'DESC';
                }
            }
            if ($filter['sort'] === []) {
                $filter['sort'] = ['last_updated'];
                $filter['dir'] = ['DESC'];
            }
        }

        return $filter;
    }

    /**
     * Clic sull'intestazione di una colonna (sort_add del vecchio tracker): quella colonna
     * diventa il primo ordinamento; ricliccando si inverte la direzione.
     *
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public static function addSort(array $filter, string $field): array
    {
        if (! array_key_exists($field, self::SORTS)) {
            return $filter;
        }

        $sorts = $filter['sort'];
        $dirs = $filter['dir'];
        $index = array_search($field, $sorts, true);
        $dir = $index === 0 ? ($dirs[0] === 'ASC' ? 'DESC' : 'ASC') : 'ASC';

        if ($index !== false) {
            unset($sorts[$index], $dirs[$index]);
        }

        $filter['sort'] = array_slice([$field, ...array_values($sorts)], 0, 2);
        $filter['dir'] = array_slice([$dir, ...array_values($dirs)], 0, 2);

        return $filter;
    }

    /**
     * Anomalie che corrispondono al filtro tra quelle visibili all'utente.
     * Le anomalie in primo piano (sticky) vengono prima, se richiesto.
     *
     * @param  array<string, mixed>  $filter
     * @return Builder<Ticket>
     */
    public static function query(User $user, array $filter): Builder
    {
        $f = self::normalize($filter);
        $query = ProjectPermissions::visibleTickets($user)->select('tickets.*');

        // Progetto: sempre in AND, come nel vecchio tracker.
        $projects = self::projectIds($user, $f['project_id']);
        if ($projects !== null) {
            $query->whereIn('tickets.project_id', $projects);
        }

        /** @var list<Closure(Builder<Ticket>): void> $conditions */
        $conditions = [];

        $inList = function (string $column, array $values) use (&$conditions): void {
            if ($values !== [self::ANY] && $values !== []) {
                $conditions[] = fn (Builder $q) => $q->whereIn($column, $values);
            }
        };

        $inList('tickets.status_id', $f['status']);
        $inList('tickets.priority', $f['priority']);
        $inList('tickets.severity', $f['severity']);
        $inList('tickets.resolution', $f['resolution']);
        $inList('tickets.reproducibility', $f['reproducibility']);

        foreach (['handler_id' => 'tickets.handler_id', 'reporter_id' => 'tickets.reporter_id'] as $field => $column) {
            $ids = self::userIds($user, $f[$field]);
            if ($ids !== null) {
                $conditions[] = function (Builder $q) use ($ids, $column): void {
                    $q->where(function (Builder $w) use ($ids, $column): void {
                        if (in_array(null, $ids, true)) {
                            $w->orWhereNull($column);
                        }
                        $real = array_values(array_filter($ids, fn ($id) => $id !== null));
                        if ($real !== []) {
                            $w->orWhereIn($column, $real);
                        }
                    });
                };
            }
        }

        foreach (['monitor_user_id' => 'watchers', 'note_user_id' => 'notes', 'collaborator_id' => 'collaborators'] as $field => $relation) {
            $ids = self::userIds($user, $f[$field]);
            if ($ids !== null) {
                $column = $relation === 'notes' ? 'ticket_notes.user_id' : 'users.id';
                // Le note private contano solo per chi può leggerle: il filtro non ne rivela l'autore.
                $readable = $relation === 'notes' ? ProjectPermissions::readableNotes($user) : null;
                $conditions[] = function (Builder $q) use ($ids, $relation, $column, $readable): void {
                    $q->where(function (Builder $w) use ($ids, $relation, $column, $readable): void {
                        if (in_array(null, $ids, true)) {
                            $w->orWhereDoesntHave($relation, $readable);
                        }
                        $real = array_values(array_filter($ids, fn ($id) => $id !== null));
                        if ($real !== []) {
                            $w->orWhereHas($relation, function (Builder $r) use ($column, $real, $readable): void {
                                $r->whereIn($column, $real);
                                if ($readable !== null) {
                                    $readable($r);
                                }
                            });
                        }
                    });
                };
            }
        }

        if ($f['category_id'] !== []) {
            $names = $f['category_id'];
            $conditions[] = fn (Builder $q) => $q->where(function (Builder $w) use ($names): void {
                if (in_array((string) self::NONE, $names, true)) {
                    $w->orWhereNull('tickets.category_id');
                }
                $w->orWhereHas('category', fn (Builder $c) => $c->whereIn('name', $names));
            });
        }

        foreach (['version' => 'version', 'fixed_in_version' => 'fixedInVersion', 'target_version' => 'targetVersion'] as $field => $relation) {
            if ($f[$field] !== []) {
                $names = $f[$field];
                $column = match ($field) {
                    'version' => 'tickets.version_id',
                    'fixed_in_version' => 'tickets.fixed_in_version_id',
                    default => 'tickets.target_version_id',
                };
                $conditions[] = fn (Builder $q) => $q->where(function (Builder $w) use ($names, $relation, $column): void {
                    if (in_array((string) self::NONE, $names, true)) {
                        $w->orWhereNull($column);
                    }
                    $w->orWhereHas($relation, fn (Builder $v) => $v->whereIn('name', $names));
                });
            }
        }

        if ($f['view_state'] !== 0) {
            $private = $f['view_state'] === 50;
            $conditions[] = fn (Builder $q) => $q->where('tickets.is_private', $private);
        }

        if ($f['tag_string'] !== '') {
            foreach (array_filter(array_map('trim', explode(',', $f['tag_string']))) as $tag) {
                $exclude = str_starts_with($tag, '-');
                $name = ltrim($tag, '+-');
                $conditions[] = $exclude
                    ? fn (Builder $q) => $q->whereDoesntHave('tags', fn (Builder $t) => $t->where('name', $name))
                    : fn (Builder $q) => $q->whereHas('tags', fn (Builder $t) => $t->where('name', $name));
            }
        }

        if ($f['relationship_type'] === self::NONE) {
            // Come nel dettaglio, un legame con un'anomalia nascosta non si vede: qui vale come nessuna relazione.
            $visible = ProjectPermissions::visibleTickets($user)->select('tickets.id');
            $conditions[] = fn (Builder $q) => $q->whereNotExists(fn ($sub) => $sub->from('ticket_relations')
                ->where(fn ($w) => $w
                    ->where(fn ($s) => $s->whereColumn('source_id', 'tickets.id')->whereIn('target_id', clone $visible))
                    ->orWhere(fn ($s) => $s->whereColumn('target_id', 'tickets.id')->whereIn('source_id', clone $visible))));
        } elseif ($f['relationship_type'] >= 0 && $f['relationship_bug'] > 0) {
            $conditions[] = ProjectPermissions::visibleTickets($user)->whereKey($f['relationship_bug'])->exists()
                ? self::relationCondition($f['relationship_type'], $f['relationship_bug'])
                : fn (Builder $q) => $q->whereRaw('1 = 0');
        }

        if ($f['filter_by_date'] && $f['start_date'] !== null && $f['end_date'] !== null) {
            [$from, $to] = self::dayRange($f['start_date'], $f['end_date']);
            $conditions[] = fn (Builder $q) => $q->whereBetween('tickets.created_at', [$from, $to]);
        }
        if ($f['filter_by_last_updated_date'] && $f['last_updated_start_date'] !== null && $f['last_updated_end_date'] !== null) {
            [$from, $to] = self::dayRange($f['last_updated_start_date'], $f['last_updated_end_date']);
            $conditions[] = fn (Builder $q) => $q->whereBetween('tickets.updated_at', [$from, $to]);
        }

        if ($f['overdue']) {
            $conditions[] = fn (Builder $q) => $q->whereNotNull('tickets.due_date')->where('tickets.due_date', '<', now())
                ->whereHas('status', fn (Builder $s) => $s->where('type', StatusType::Open->value));
        }

        if ($conditions !== []) {
            $any = $f['match_type'] === 1;
            $query->where(function (Builder $outer) use ($conditions, $any): void {
                foreach ($conditions as $condition) {
                    $any ? $outer->orWhere(fn (Builder $q) => $condition($q)) : $outer->where(fn (Builder $q) => $condition($q));
                }
            });
        }

        if ($f['search'] !== '') {
            self::search($query, $user, $f['search']);
        }

        if (! $f['sticky']) {
            $query->where('tickets.is_sticky', false);
        }

        return self::sort($query, $f);
    }

    /**
     * «AAAA-MM-GG» se la data esiste (niente 31 febbraio o mese 13), altrimenti null.
     */
    private static function validDate(int $year, int $month, int $day): ?string
    {
        return $year >= 1970 && $year <= 9999 && checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /**
     * Dal primo all'ultimo istante dei due giorni, nel fuso dell'utente.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function dayRange(string $start, string $end): array
    {
        $zone = LocalTime::zone();

        return [Carbon::parse($start, $zone)->startOfDay()->utc(), Carbon::parse($end, $zone)->endOfDay()->utc()];
    }

    /**
     * Torna al filtro predefinito, che segue gli stati configurati al momento.
     */
    public static function resetCurrent(User $user): void
    {
        $user->updatePreferences(static fn (array $preferences): array => Arr::except($preferences, 'filter'));
    }

    /**
     * @param  Builder<Ticket>  $query
     * @param  array<string, mixed>  $f
     * @return Builder<Ticket>
     */
    private static function sort(Builder $query, array $f): Builder
    {
        // Nel vecchio tracker le anomalie in primo piano stanno sempre sopra.
        if ($f['sticky']) {
            $query->orderByDesc('tickets.is_sticky');
        }

        foreach ($f['sort'] as $i => $field) {
            $dir = ($f['dir'][$i] ?? 'DESC') === 'ASC' ? 'asc' : 'desc';
            $column = self::SORTS[$field];

            match ($column) {
                'category_name' => $query->orderBy(DB::table('categories')->select('name')->whereColumn('categories.id', 'tickets.category_id'), $dir),
                'status_position' => $query->orderBy(Status::query()->select('position')->whereColumn('statuses.id', 'tickets.status_id'), $dir),
                'project_name' => $query->orderBy(DB::table('projects')->select('name')->whereColumn('projects.id', 'tickets.project_id'), $dir),
                'handler_name' => $query->orderBy(DB::table('users')->select('name')->whereColumn('users.id', 'tickets.handler_id'), $dir),
                'reporter_name' => $query->orderBy(DB::table('users')->select('name')->whereColumn('users.id', 'tickets.reporter_id'), $dir),
                default => $query->orderBy($column, $dir),
            };
        }

        return $query->orderBy('tickets.id', 'desc');
    }

    /**
     * @param  list<int>  $values
     * @return list<int>|null null = nessun limite
     */
    private static function projectIds(User $user, array $values): ?array
    {
        if (in_array(self::ANY, $values, true)) {
            return null;
        }

        $roots = [];
        foreach ($values as $value) {
            if ($value === self::CURRENT) {
                $current = CurrentProject::get($user);
                if ($current === null) {
                    return null;
                }
                $roots[$current->id] = true;
            } elseif ($value > 0) {
                $roots[$value] = true;
            }
        }
        if ($roots === []) {
            return [];
        }

        // Una sola lettura dell'albero, qualunque sia il numero di valori ricevuti.
        /** @var array<int, int|null> $parents */
        $parents = DB::table('projects')->pluck('parent_id', 'id')->all();
        $found = array_intersect_key($roots, $parents);
        // Come nel vecchio tracker il progetto include i suoi sottoprogetti.
        do {
            $before = count($found);
            foreach ($parents as $id => $parent) {
                if ($parent !== null && isset($found[$parent])) {
                    $found[$id] = true;
                }
            }
        } while (count($found) > $before);

        return array_keys($found);
    }

    /**
     * @return list<int>
     */
    public static function descendants(int $projectId): array
    {
        $all = [];
        $parents = [$projectId];
        while ($parents !== []) {
            /** @var list<int> $children */
            $children = DB::table('projects')->whereIn('parent_id', $parents)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $children = array_values(array_diff($children, $all, [$projectId]));
            array_push($all, ...$children);
            $parents = $children;
        }

        return $all;
    }

    /**
     * @param  list<int>  $values
     * @return list<int|null>|null null nella lista = [nessuno]; null come risultato = nessun limite
     */
    private static function userIds(User $user, array $values): ?array
    {
        if (in_array(self::ANY, $values, true) || $values === []) {
            return null;
        }

        return array_map(fn (int $v): ?int => match ($v) {
            self::MYSELF => $user->id,
            self::NONE => null,
            default => $v,
        }, $values);
    }

    /**
     * Tipi di relazione del filtro (relationship_type del vecchio tracker): 0 duplicato di,
     * 1 in relazione con, 2 madre di, 3 figlia di, 4 duplicata da.
     *
     * @return Closure(Builder<Ticket>): void
     */
    private static function relationCondition(int $type, int $other): Closure
    {
        return function (Builder $q) use ($type, $other): void {
            $exists = fn (string $relType, string $self, string $them) => fn ($sub) => $sub->from('ticket_relations')
                ->where('type', $relType)->whereColumn($self, 'tickets.id')->where($them, $other);

            match ($type) {
                0 => $q->whereExists($exists('duplicate_of', 'source_id', 'target_id')),
                4 => $q->whereExists($exists('duplicate_of', 'target_id', 'source_id')),
                2 => $q->whereExists($exists('parent_of', 'source_id', 'target_id')),
                3 => $q->whereExists($exists('parent_of', 'target_id', 'source_id')),
                default => $q->where(fn (Builder $w) => $w->whereExists($exists('related', 'source_id', 'target_id'))
                    ->orWhereExists($exists('related', 'target_id', 'source_id'))),
            };
        };
    }

    /**
     * Ricerca come nel vecchio tracker: numero dell'anomalia, riassunto, descrizione,
     * passaggi, informazioni aggiuntive e note (le private solo a chi le vede).
     *
     * @param  Builder<Ticket>  $query
     */
    private static function search(Builder $query, User $user, string $text): void
    {
        $readable = ProjectPermissions::readableNotes($user);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
        $number = preg_match('/^#?(\d+)$/', $text, $m) === 1 ? (int) $m[1] : null;

        $query->where(function (Builder $q) use ($like, $readable, $number): void {
            if ($number !== null) {
                $q->orWhere('tickets.id', $number);
            }
            $q->orWhere('tickets.summary', 'like', $like)
                ->orWhere('tickets.description', 'like', $like)
                ->orWhere('tickets.steps_to_reproduce', 'like', $like)
                ->orWhere('tickets.additional_info', 'like', $like)
                ->orWhereHas('notes', function (Builder $n) use ($like, $readable): void {
                    $n->where('body', 'like', $like);
                    if ($readable !== null) {
                        $readable($n);
                    }
                });
        });
    }

    /**
     * @return list<int>
     */
    private static function notClosedStatusIds(): array
    {
        try {
            /** @var list<int> */
            return app(AccessCache::class)->remember('filter.not_closed', fn () => Status::query()
                ->where('is_active', true)->where('type', '!=', StatusType::Closed->value)
                ->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all());
        } catch (\Throwable) {
            return [self::ANY];
        }
    }

    /**
     * Parametri dell'indirizzo per un filtro temporaneo (i riquadri della mia
     * vista, i link del sommario): solo i campi diversi dal predefinito.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function link(array $overrides): array
    {
        return ['temporary' => 'y'] + $overrides;
    }
}
