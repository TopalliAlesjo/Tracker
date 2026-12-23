<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Category;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Ui\CurrentProject;
use App\Support\Ui\Navigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Una pagina dell'elenco anomalie e le opzioni per i campi del filtro.
 */
final class IssueList
{
    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    public function __construct(
        public readonly Collection $tickets,
        public readonly int $total,
        public readonly int $page,
        public readonly int $pages,
        public readonly int $perPage,
    ) {}

    /**
     * @param  array<string, mixed>  $filter
     */
    public static function build(User $user, array $filter, int $page): self
    {
        $query = IssueFilter::query($user, $filter);
        $total = (clone $query)->count();
        $perPage = (int) $filter['per_page'];
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);

        $tickets = self::withDetails($query, $user)->forPage($page, $perPage)->get();

        return new self($tickets, $total, $page, $pages, $perPage);
    }

    /**
     * Numeri di tutte le anomalie del filtro, nell'ordine dell'elenco.
     *
     * @param  array<string, mixed>  $filter
     * @return list<int>
     */
    public static function ids(User $user, array $filter): array
    {
        return array_values(IssueFilter::query($user, $filter)->select('tickets.id')->toBase()->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * Anomalie complete nell'ordine dato, lette a blocchi: esportazioni e stampe
     * non le tengono mai tutte in memoria.
     *
     * @param  list<int>  $ids
     * @param  list<string>  $with  altre relazioni da caricare
     * @return LazyCollection<int, Ticket>
     */
    public static function each(User $user, array $ids, array $with = []): LazyCollection
    {
        return LazyCollection::make(static function () use ($user, $ids, $with): \Generator {
            foreach (array_chunk($ids, 500) as $chunk) {
                $tickets = self::withDetails(ProjectPermissions::visibleTickets($user)->select('tickets.*')->whereIn('tickets.id', $chunk), $user)->with($with)->get()->keyBy('id');
                foreach ($chunk as $id) {
                    if ($tickets->has($id)) {
                        yield $tickets->get($id);
                    }
                }
            }
        });
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    private static function withDetails(Builder $query, User $user): Builder
    {
        return $query->with(['status', 'project', 'category', 'handler', 'reporter', 'version', 'targetVersion', 'fixedInVersion', 'tags', 'customValues'])
            // Le note private (e i loro allegati) contano solo per chi può leggerle.
            ->withCount(['voters', 'attachments' => ProjectPermissions::readableAttachments($user),
                'notes as visible_notes_count' => ProjectPermissions::readableNotes($user) ?? static fn () => null]);
    }

    public function first(): int
    {
        return $this->total === 0 ? 0 : ($this->page - 1) * $this->perPage + 1;
    }

    public function last(): int
    {
        return min($this->total, $this->page * $this->perPage);
    }

    /**
     * Valori per le tendine del filtro, limitati a ciò che l'utente può vedere.
     *
     * @return array<string, mixed>
     */
    public static function filterOptions(User $user): array
    {
        $current = CurrentProject::get($user);
        /** @var list<int> $projectIds */
        $projectIds = $current !== null
            ? [$current->id, ...IssueFilter::descendants($current->id)]
            : ProjectPermissions::visibleProjectList($user)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $people = self::people($user, $projectIds);

        return [
            'statuses' => Status::query()->where('is_active', true)->ordered()->get(),
            'handlers' => ProjectPermissions::usersAllowedIn($projectIds, 'tickets.assign'),
            'reporters' => ProjectPermissions::usersAllowedIn($projectIds, 'tickets.report'),
            'people' => $people,
            'categories' => Category::query()->where(fn ($q) => $q->whereIn('project_id', $projectIds)->orWhereNull('project_id'))
                ->orderBy('name')->pluck('name')->unique()->values(),
            'versions' => ProjectVersion::query()->whereIn('project_id', $projectIds)->orderBy('name')->pluck('name')->unique()->values(),
            'projects' => Navigation::projectTree($user),
            'tags' => Tag::query()->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', ProjectPermissions::visibleProjectList($user)->pluck('id')))
                ->orderBy('name')->get(),
        ];
    }

    /**
     * Utenti attivi che vedono almeno uno dei progetti, ordinati per nome.
     *
     * @param  list<int>  $projectIds
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function people(User $viewer, array $projectIds): \Illuminate\Support\Collection
    {
        return $projectIds === [] ? collect([$viewer]) : ProjectPermissions::usersAllowedIn($projectIds);
    }
}
