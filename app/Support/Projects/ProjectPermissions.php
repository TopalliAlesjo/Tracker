<?php

declare(strict_types=1);

namespace App\Support\Projects;

use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Roles;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Unico punto che decide cosa un utente vede e fa in un progetto.
 *
 * - Interni («tutti i progetti») e amministratori: tutti i progetti attivi, con
 *   il ruolo dell'utente.
 * - Clienti: solo i progetti assegnati, ciascuno con il suo ruolo (o quello
 *   dell'utente) e le limitazioni scelte: note private, una sola versione,
 *   solo i ticket segnalati da loro.
 * - Ticket privati: li vedono chi li ha aperti, l'assegnatario e i ruoli con
 *   tickets.view_private. Note private: chi le ha scritte e chi ha notes.private
 *   (o il permesso concesso nel progetto).
 */
final class ProjectPermissions
{
    public static function isUnrestricted(User $user): bool
    {
        return $user->all_projects || Roles::allows($user->role, '*');
    }

    /**
     * Progetti che l'utente può aprire.
     *
     * @return Builder<Project>
     */
    public static function visibleProjects(User $user): Builder
    {
        $query = Project::query()->where('is_active', true);

        if (! self::isUnrestricted($user)) {
            $query->whereHas('members', fn (Builder $q) => $q->whereKey($user->id));
        }

        return $query->orderBy('name');
    }

    /**
     * Progetti che l'utente può aprire, letti una sola volta per richiesta.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Project>
     */
    public static function visibleProjectList(User $user): \Illuminate\Database\Eloquent\Collection
    {
        $cache = app(AccessCache::class);

        return $cache->projects[$user->id] ??= self::visibleProjects($user)->get();
    }

    /**
     * Svuota gli accessi in memoria dopo modifiche fatte senza i modelli
     * (import, query dirette).
     */
    public static function flush(): void
    {
        app(AccessCache::class)->flush();
    }

    public static function canAccess(User $user, Project $project): bool
    {
        if (! $user->is_active || ! $project->is_active) {
            return false;
        }

        return self::isUnrestricted($user) || self::access($user, $project) !== null;
    }

    /**
     * Ruolo dell'utente nel progetto.
     */
    public static function roleIn(User $user, Project $project): string
    {
        return self::access($user, $project)->role ?? $user->role;
    }

    /**
     * Permesso di ruolo (config/tracker/roles.php) valutato nel progetto.
     */
    public static function can(User $user, Project $project, string $permission): bool
    {
        return self::canAccess($user, $project) && Roles::allows(self::roleIn($user, $project), $permission);
    }

    public static function canViewPrivateNotes(User $user, Project $project): bool
    {
        if (! self::canAccess($user, $project)) {
            return false;
        }

        return self::can($user, $project, 'notes.private') || (self::access($user, $project)->can_view_private_notes ?? false);
    }

    /**
     * Versione a cui l'utente è limitato nel progetto, o null se le vede tutte.
     */
    public static function restrictedVersionId(User $user, Project $project): ?int
    {
        return self::isUnrestricted($user) ? null : self::access($user, $project)?->version_id;
    }

    /**
     * True se nel progetto l'utente vede solo i ticket che ha segnalato lui.
     */
    public static function onlyOwnTickets(User $user, Project $project): bool
    {
        return ! self::isUnrestricted($user) && (self::access($user, $project)->only_own_tickets ?? false);
    }

    /**
     * Ticket che l'utente può vedere.
     *
     * @return Builder<Ticket>
     */
    public static function visibleTickets(User $user): Builder
    {
        $query = Ticket::query();

        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if (self::isUnrestricted($user)) {
            $query->whereHas('project', fn (Builder $q) => $q->where('is_active', true));

            if (! Roles::allows($user->role, 'tickets.view_private')) {
                self::onlyPublicOrOwn($query, $user);
            }

            return $query;
        }

        $active = self::visibleProjectList($user)->pluck('id')->all();
        /** @var list<ProjectAccess> $accesses */
        $accesses = array_values(array_filter(self::accessesOf($user), fn (ProjectAccess $a): bool => in_array($a->project_id, $active, true)));

        if ($accesses === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $outer) use ($accesses, $user): void {
            foreach ($accesses as $access) {
                $outer->orWhere(function (Builder $q) use ($access, $user): void {
                    $q->where('tickets.project_id', $access->project_id);

                    if ($access->only_own_tickets) {
                        $q->where('tickets.reporter_id', $user->id);
                    }

                    if ($access->version_id !== null) {
                        $version = $access->version_id;
                        $q->where(fn (Builder $v) => $v->where('version_id', $version)
                            ->orWhere('target_version_id', $version)
                            ->orWhere('fixed_in_version_id', $version));
                    }

                    if (! Roles::allows($access->role ?? $user->role, 'tickets.view_private')) {
                        self::onlyPublicOrOwn($q, $user);
                    }
                });
            }
        });
    }

    public static function canViewTicket(User $user, Ticket $ticket): bool
    {
        return self::visibleTickets($user)->whereKey($ticket->id)->exists();
    }

    /**
     * Note del ticket visibili all'utente.
     *
     * @return Builder<TicketNote>
     */
    public static function visibleNotes(User $user, Ticket $ticket): Builder
    {
        $query = TicketNote::query()->where('ticket_id', $ticket->id);

        if (! self::canViewPrivateNotes($user, $ticket->project)) {
            $query->where(fn (Builder $q) => $q->where('is_private', false)->orWhere('user_id', $user->id));
        }

        return $query->orderBy('created_at')->orderBy('id');
    }

    /**
     * Condizione sulle note leggibili quando si guardano molte anomalie insieme
     * (elenchi, filtri, ricerca), o null se l'utente le legge tutte. Nessuna query
     * per anomalia: i progetti in cui legge le private sono già in memoria.
     *
     * @return (Closure(Builder<*>): void)|null
     */
    public static function readableNotes(User $user): ?Closure
    {
        $projects = self::visibleProjectList($user);
        $private = $projects->filter(fn (Project $p): bool => self::canViewPrivateNotes($user, $p))->pluck('id')->all();
        if (count($private) === $projects->count()) {
            return null;
        }

        return static function (Builder $notes) use ($user, $private): void {
            $notes->where(function (Builder $q) use ($user, $private): void {
                $q->where('ticket_notes.is_private', false)->orWhere('ticket_notes.user_id', $user->id);
                if ($private !== []) {
                    $q->orWhereIn('ticket_notes.ticket_id', Ticket::query()->select('id')->whereIn('project_id', $private));
                }
            });
        };
    }

    /**
     * Condizione sugli allegati leggibili negli elenchi: quelli delle note private solo a chi le legge.
     *
     * @return Closure(Builder<*>): void
     */
    public static function readableAttachments(User $user): Closure
    {
        $readable = self::readableNotes($user);

        return static function (Builder $files) use ($readable): void {
            if ($readable !== null) {
                $files->where(fn (Builder $q) => $q->whereNull('attachments.note_id')->orWhereHas('note', $readable));
            }
        };
    }

    public static function canViewNote(User $user, TicketNote $note): bool
    {
        return self::canViewTicket($user, $note->ticket)
            && (! $note->is_private || $note->user_id === $user->id || self::canViewPrivateNotes($user, $note->ticket->project));
    }

    /**
     * Versioni precedenti di una nota (bug_revision_view_threshold): chi vede la
     * nota e ha notes.revisions, oppure l'autore della nota.
     */
    public static function canViewNoteRevisions(User $user, TicketNote $note): bool
    {
        return self::canViewNote($user, $note)
            && ($note->user_id === $user->id || self::can($user, $note->ticket->project, 'notes.revisions'));
    }

    public static function canEditNote(User $user, TicketNote $note): bool
    {
        return self::canViewNote($user, $note) && self::canEditVisibleNote($user, $note);
    }

    /**
     * Come canEditNote(), per le note che la pagina ha già letto tra quelle
     * visibili: evita di ricontrollare l'anomalia per ogni nota.
     * bugnote_user_edit_threshold (le proprie) e update_bugnote_threshold (di tutti).
     */
    public static function canEditVisibleNote(User $user, TicketNote $note): bool
    {
        $project = $note->ticket->project;

        return ($note->user_id === $user->id && self::can($user, $project, 'notes.edit_own')) || self::can($user, $project, 'notes.edit_any');
    }

    /**
     * Utenti che possono vedere un ticket (per assegnazioni, menzioni, notifiche).
     *
     * @return Builder<User>
     */
    public static function usersWithAccessTo(Project $project): Builder
    {
        $fullRoles = array_values(array_filter(Roles::keys(), static fn (string $role): bool => Roles::allows($role, '*')));

        return User::query()->where('is_active', true)->where(fn (Builder $q) => $q
            ->where('all_projects', true)
            ->orWhereIn('role', $fullRoles)
            ->orWhereHas('projects', fn (Builder $p) => $p->whereKey($project->id)));
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    private static function onlyPublicOrOwn(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('tickets.is_private', false)
            ->orWhere('tickets.reporter_id', $user->id)
            ->orWhere('tickets.handler_id', $user->id));
    }

    private static function access(User $user, Project $project): ?ProjectAccess
    {
        return self::accessesOf($user)[$project->id] ?? null;
    }

    /**
     * Tutte le righe di accesso dell'utente, per progetto.
     *
     * @return array<int, ProjectAccess>
     */
    private static function accessesOf(User $user): array
    {
        $cache = app(AccessCache::class);

        return $cache->accesses[$user->id] ??= ProjectAccess::query()->where('user_id', $user->id)->get()->keyBy('project_id')->all();
    }

    /**
     * Utenti attivi che in almeno uno dei progetti hanno il permesso (per le
     * tendine di assegnatari e segnalatori), con due sole query.
     *
     * @param  array<int, int>  $projectIds
     * @return Collection<int, User>
     */
    public static function usersAllowedIn(array $projectIds, ?string $permission = null): Collection
    {
        $fullRoles = array_values(array_filter(Roles::keys(), static fn (string $role): bool => Roles::allows($role, '*')));

        $users = User::query()->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('all_projects', true)->orWhereIn('role', $fullRoles)
                ->orWhereHas('projects', fn (Builder $p) => $p->whereIn('projects.id', $projectIds)))
            ->get();

        $rows = ProjectAccess::query()->whereIn('user_id', $users->pluck('id'))->whereIn('project_id', $projectIds)->get()->groupBy('user_id');

        return $users
            ->filter(function (User $user) use ($permission, $rows, $projectIds, $fullRoles): bool {
                if ($permission === null) {
                    return true;
                }
                $unrestricted = $user->all_projects || in_array($user->role, $fullRoles, true);
                $own = $rows->get($user->id, collect())->keyBy('project_id');

                // Stessa regola di can(): nel progetto vale il ruolo della riga di accesso, se c'è.
                foreach ($projectIds as $projectId) {
                    $access = $own->get($projectId);
                    if (($unrestricted || $access !== null) && Roles::allows($access->role ?? $user->role, $permission)) {
                        return true;
                    }
                }

                return false;
            })
            ->sortBy(fn (User $u): string => mb_strtolower($u->name !== '' ? $u->name : $u->username))
            ->values();
    }
}
