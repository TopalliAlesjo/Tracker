<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Fields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\BulkActions;
use App\Support\Tickets\TicketService;
use App\Support\Ui\Navigation;
use App\Support\Ui\TicketUi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Azioni su più anomalie: bug_actiongroup_page.php (conferma con il campo da
 * scegliere) e bug_actiongroup.php (applicazione, con l'elenco di quelle non riuscite).
 */
final class TicketActionController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function confirm(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);
        $action = (string) $request->input('action');
        $tickets = $this->selected($request, $user);

        if ($tickets->isEmpty() || ! array_key_exists($action, BulkActions::available($user))) {
            return redirect()->route('tickets.index');
        }

        $definition = BulkActions::ACTIONS[$action];
        /** @var list<int> $projectIds */
        $projectIds = $tickets->pluck('project_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $singleProject = count($projectIds) === 1 ? Project::query()->whereKey($projectIds[0])->first() : null;

        return view('tickets.bulk', [
            'title' => __($definition['question']),
            'action' => $action,
            'definition' => $definition,
            'tickets' => $tickets,
            'multipleProjects' => count($projectIds) > 1,
            'choices' => $this->choices($user, $action, $projectIds, $singleProject),
            'fixedVersions' => $action === 'RESOLVE' && $singleProject !== null ? $singleProject->versions()->pluck('name', 'id')->all() : [],
            'canPrivateNote' => $singleProject !== null ? ProjectPermissions::canViewPrivateNotes($user, $singleProject) : Roles::allows($user->role, 'notes.private'),
            'singleDueDate' => $tickets->count() === 1 ? $tickets->firstOrFail()->due_date : null,
        ]);
    }

    public function apply(Request $request, AttachmentStore $store): View|RedirectResponse
    {
        $user = $this->user($request);
        $action = (string) $request->input('action');
        abort_unless(array_key_exists($action, BulkActions::available($user)), 403);
        $request->validate([
            'bugnote_text' => ['nullable', 'string', 'max:65535'],
            'tag_string' => ['nullable', 'string', 'max:500'],
        ]);

        $tickets = $this->selected($request, $user);
        $failed = [];

        foreach ($tickets as $ticket) {
            try {
                // Ogni anomalia per intero o per niente (azione e nota insieme).
                $this->tickets->batch(fn () => $this->applyTo($user, $ticket, $action, $request, $store));
            } catch (AuthorizationException) {
                $failed[$ticket->id] = [$ticket, __('Non hai i permessi per eseguire questa operazione.')];
            } catch (ValidationException $e) {
                $failed[$ticket->id] = [$ticket, implode(' ', $e->validator->errors()->all())];
            } catch (Throwable $e) {
                report($e);
                $failed[$ticket->id] = [$ticket, __('Operazione non riuscita.')];
            }
        }

        if ($failed !== []) {
            return view('tickets.bulk-results', ['title' => __('Anomalie selezionate'), 'failed' => $failed]);
        }

        return redirect()->route('tickets.index')->with('status', __('Operazione completata con successo.'));
    }

    /**
     * La scelta delle anomalie arriva da un modulo: chi torna qui con un link
     * (cambio di progetto, errore in un campo, pagina riaperta) riparte dall'elenco.
     */
    public function expired(Request $request): RedirectResponse
    {
        $request->session()->reflash();

        return redirect()->route('tickets.index');
    }

    private function applyTo(User $user, Ticket $ticket, string $action, Request $request, AttachmentStore $store): void
    {
        $note = trim($request->string('bugnote_text')->toString());
        $private = $request->boolean('private');

        match ($action) {
            'COPY' => $this->tickets->copy($user, $ticket, Project::query()->findOrFail($request->integer('project_id')), $store),
            'MOVE' => $this->tickets->update($user, $ticket, ['project_id' => $request->integer('project_id')]),
            'ASSIGN' => $this->tickets->assign($user, $ticket, $request->integer('handler_id') ?: null),
            'RESOLVE' => $this->resolve($user, $ticket, $request),
            'CLOSE' => $this->moveTo($user, $ticket, StatusType::Closed),
            'UP_STATUS' => $this->tickets->changeStatus($user, $ticket, Status::query()->findOrFail($request->integer('status'))),
            'EXT_ADD_NOTE' => null,
            'EXT_ATTACH_TAGS' => $this->tickets->attachTags($user, $ticket, $request->string('tag_string')->toString()),
            'SET_STICKY' => $this->tickets->update($user, $ticket, ['is_sticky' => ! $ticket->is_sticky]),
            'UP_PRIOR' => $this->tickets->update($user, $ticket, ['priority' => $request->integer('priority')]),
            'EXT_UPDATE_SEVERITY' => $this->tickets->update($user, $ticket, ['severity' => $request->integer('severity')]),
            'UP_CATEGORY' => $this->tickets->update($user, $ticket, ['category_id' => $this->categoryFor($ticket, $request->string('category_id')->toString())]),
            'VIEW_STATUS' => $this->tickets->update($user, $ticket, ['is_private' => $request->integer('view_state') === 50]),
            'UP_DUE_DATE' => $this->tickets->update($user, $ticket, ['due_date' => $this->dueDate($request->string('due_date')->toString())]),
            'UP_PRODUCT_VERSION' => $this->tickets->update($user, $ticket, ['version_id' => $this->versionFor($ticket, $request->string('version_id')->toString())]),
            'UP_FIXED_IN_VERSION' => $this->tickets->update($user, $ticket, ['fixed_in_version_id' => $this->versionFor($ticket, $request->string('fixed_in_version_id')->toString())]),
            'UP_TARGET_VERSION' => $this->tickets->update($user, $ticket, ['target_version_id' => $this->versionFor($ticket, $request->string('target_version_id')->toString())]),
            'DELETE' => $this->tickets->delete($user, $ticket, $store),
            default => throw ValidationException::withMessages(['action' => __('Azione sconosciuta.')]),
        };

        if (! in_array($action, ['DELETE', 'EXT_ADD_NOTE'], true) && BulkActions::ACTIONS[$action]['note'] && $note !== '') {
            $this->tickets->addNote($user, $ticket->refresh(), $note, $private, withStatusChange: true);
        }
        if ($action === 'EXT_ADD_NOTE') {
            $this->tickets->addNote($user, $ticket, $note, $private);
        }
    }

    private function resolve(User $user, Ticket $ticket, Request $request): void
    {
        $changes = ['resolution' => $request->integer('resolution', 20)];
        if ($request->filled('fixed_in_version_id')) {
            $changes['fixed_in_version_id'] = $request->integer('fixed_in_version_id');
        }
        // Prima la motivazione: risolta, l'anomalia può essere in sola lettura.
        $this->moveTo($user, $this->tickets->update($user, $ticket, $changes), StatusType::Resolved);
    }

    private function moveTo(User $user, Ticket $ticket, StatusType $type): void
    {
        $status = Status::query()->where('is_active', true)->where('type', $type->value)->ordered()->first()
            ?? throw ValidationException::withMessages(['status' => __('Nessuno stato disponibile.')]);
        $this->tickets->changeStatus($user, $ticket, $status);
    }

    /** Vuota toglie la scadenza; scritta male è un errore, non una scadenza tolta. */
    private function dueDate(string $value): ?Carbon
    {
        $date = LocalTime::parse($value);
        if ($date === null && trim($value) !== '') {
            throw ValidationException::withMessages(['due_date' => __('Data non valida: usa il formato AAAA-MM-GG HH:MM.')]);
        }

        return $date;
    }

    private function categoryFor(Ticket $ticket, string $name): ?int
    {
        if ($name === '' || $name === '0') {
            return null;
        }

        return Category::query()->forProject($ticket->project_id)->where('name', $name)->value('id')
            ?? throw ValidationException::withMessages(['category_id' => __('Categoria non valida per il progetto.')]);
    }

    private function versionFor(Ticket $ticket, string $name): ?int
    {
        if ($name === '') {
            return null;
        }

        return ProjectVersion::query()->where('project_id', $ticket->project_id)->where('name', $name)->value('id')
            ?? throw ValidationException::withMessages(['version' => __('Versione non valida per il progetto.')]);
    }

    /**
     * Opzioni della tendina per l'azione scelta.
     *
     * @param  list<int>  $projectIds
     * @return array<int|string, string>
     */
    private function choices(User $user, string $action, array $projectIds, ?Project $project): array
    {
        return match ($action) {
            'COPY', 'MOVE' => collect(Navigation::projectTree($user))
                ->filter(fn (array $p) => ProjectPermissions::can($user, $p[0], $action === 'COPY' ? 'tickets.report' : 'tickets.move'))
                ->reject(fn (array $p) => $action === 'MOVE' && $project !== null && $p[0]->id === $project->id)
                ->mapWithKeys(fn (array $p) => [$p[0]->id => str_repeat("\u{00A0}", 4 * $p[1]).$p[0]->name])->all(),
            'ASSIGN' => ['0' => ' '] + ProjectPermissions::usersAllowedIn($projectIds, 'tickets.assign')
                ->mapWithKeys(fn (User $u) => [$u->id => TicketUi::userOption($u)])->all(),
            'RESOLVE' => Fields::labels('resolutions'),
            'UP_STATUS' => Status::query()->where('is_active', true)->ordered()->get()->mapWithKeys(fn (Status $s) => [$s->id => $s->label()])->all(),
            'UP_PRIOR' => Fields::priorities(),
            'EXT_UPDATE_SEVERITY' => Fields::severities(),
            'UP_CATEGORY' => Category::query()->where(fn ($q) => $q->whereIn('project_id', $projectIds)->orWhereNull('project_id'))->orderBy('name')->pluck('name', 'name')->all(),
            'VIEW_STATUS' => [10 => __('pubblico'), 50 => __('privato')],
            'UP_PRODUCT_VERSION', 'UP_FIXED_IN_VERSION', 'UP_TARGET_VERSION' => ['' => ' '] + ProjectVersion::query()->whereIn('project_id', $projectIds)->orderBy('name')->pluck('name', 'name')->all(),
            default => [],
        };
    }

    /**
     * @return Collection<int, Ticket>
     */
    private function selected(Request $request, User $user): Collection
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('bug_arr', [])), fn (int $id): bool => $id > 0));

        return ProjectPermissions::visibleTickets($user)->whereIn('tickets.id', $ids)->with(['status', 'project'])->orderBy('tickets.id')->get();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
