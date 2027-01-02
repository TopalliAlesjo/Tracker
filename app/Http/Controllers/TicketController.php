<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Models\Category;
use App\Models\NoteTemplate;
use App\Models\Project;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Locales;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Statuses\Workflow;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use App\Support\Tickets\TimeTracking;
use App\Support\Ui\CurrentProject;
use App\Support\Ui\Navigation;
use App\Support\Ui\RecentlyVisited;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Pagine della singola anomalia: view.php, bug_report_page.php,
 * bug_update_page.php, bug_change_status_page.php e le azioni dei pulsanti
 * (assegna, controllo, evidenza).
 */
final class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly Workflow $workflow,
        private readonly AttachmentStore $store,
    ) {}

    /** view.php */
    public function show(Request $request, int $ticket): View
    {
        $data = $this->viewData($request, $ticket);
        RecentlyVisited::add($this->user($request), $ticket);

        return view('tickets.show', $data);
    }

    /**
     * Dati della pagina dell'anomalia, usati anche sotto il modulo di cambio stato.
     *
     * @return array<string, mixed>
     */
    private function viewData(Request $request, int $ticket): array
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $project = $issue->project;
        $role = ProjectPermissions::roleIn($user, $project);
        $can = fn (string $permission): bool => ProjectPermissions::can($user, $project, $permission);

        $notes = ProjectPermissions::visibleNotes($user, $issue)->with(['user', 'attachments'])->withCount('revisions')->get()
            ->each(fn ($note) => $note->setRelation('ticket', $issue));
        if (AccountController::prefs($user)['bugnote_order'] === 'DESC') {
            $notes = $notes->reverse()->values();
        }
        $watching = $issue->watchers()->whereKey($user->id)->exists();
        $readableFields = CustomFields::readable($user, $project);
        $readonly = TicketService::isReadOnly($user, $issue);
        $canWrite = fn (string $permission): bool => ! $readonly && $can($permission);
        [$previous, $next] = $this->neighbours($user, $issue);
        $closed = Status::query()->where('is_active', true)->where('type', StatusType::Closed->value)->ordered()->first();
        // $g_bug_reopen_status del vecchio tracker, o il primo stato aperto se il workflow non passa di lì.
        $reopenTargets = $issue->status->type !== StatusType::Open && TicketService::canReopen($user, $issue)
            ? $this->workflow->targetsFor($user, $issue->status, $role)->filter(fn (Status $s): bool => $s->type === StatusType::Open) : collect();
        $reopen = $reopenTargets->firstWhere('key', 'feedback') ?? $reopenTargets->first();

        return [
            'title' => $issue->displayId().': '.$issue->summary,
            'pageId' => 'view-issue-page',
            'projectOverride' => $project,
            'ticket' => $issue,
            'notes' => $notes,
            'files' => $issue->attachments()->whereNull('note_id')->with('user')->get(),
            'relations' => $this->relations($user, $issue),
            'watchers' => $can('tickets.monitor_others') ? $issue->watchers()->orderBy('name')->get() : null,
            'history' => $can('history.view') ? $issue->history()->with('user')->reorder()->orderBy('created_at')->orderBy('id')->get()
                // I campi personalizzati che l'utente non può leggere non compaiono neanche nella cronologia.
                ->reject(fn ($row): bool => str_starts_with($row->field, 'cf:') && ! $readableFields->contains('id', (int) substr($row->field, 3)))->values() : null,
            'customFields' => $readableFields,
            'customValues' => CustomFields::values($issue),
            // In sola lettura restano solo i pulsanti Chiudi e Riapri (html_buttons_view_bug_page).
            'statusTargets' => $readonly ? collect() : $this->statusTargets($user, $issue, $role),
            'readonly' => $readonly,
            'votes' => $issue->voters()->count(),
            'voted' => $issue->voters()->whereKey($user->id)->exists(),
            'collaborators' => $issue->collaborators()->get(),
            'noteTemplates' => NoteTemplate::query()->availableTo($user, $project->id)->get(),
            // Note private come predefinito per alcuni ruoli (default_bugnote_view_status).
            'notePrivateDefault' => in_array($role, (array) config('tracker.fields.private_notes_by_default_roles', []), true),
            'assignees' => $this->assignees($project),
            'previous' => $previous,
            'next' => $next,
            'tags' => Tag::query()->usableIn($project->id)->orderBy('name')->get(),
            'flags' => [
                'update' => $canWrite('tickets.update'),
                'assign' => $canWrite('tickets.assign'),
                'monitor' => $can('tickets.monitor') && ! $watching,
                'unmonitor' => $can('tickets.monitor') && $watching,
                'sticky' => $can('tickets.sticky'),
                'clone' => $can('tickets.report'),
                'reopen' => $reopen !== null,
                'close' => $closed !== null && $issue->status_id !== $closed->id && $this->workflow->canMove($user, $issue->status, $closed, $role),
                'move' => $canWrite('tickets.move') && ProjectPermissions::visibleProjectList($user)->count() > 1,
                'delete' => $can('tickets.delete'),
                'relations' => $canWrite('tickets.update'),
                'tags_attach' => $can('tags.attach'),
                'tags_detach' => $can('tags.detach'),
                'note' => $canWrite('notes.add'),
                'note_private' => ProjectPermissions::canViewPrivateNotes($user, $project),
                'upload' => $canWrite('attachments.upload'),
                'due_date' => true,
                'reminder' => $canWrite('tickets.remind'),
                'time' => TimeTracking::canTrack($user, $project),
                'vote' => $issue->reporter_id !== $user->id,
                'collaborate' => $canWrite('tickets.assign'),
            ],
            'reopenStatus' => $reopen,
            'closedStatus' => $closed,
            'roleLabels' => fn (User $u): string => Roles::label(ProjectPermissions::roleIn($u, $project)),
        ];
    }

    /**
     * bug_report_page.php. Con «Tutti i progetti» chiede prima il progetto,
     * come login_select_proj_page.php.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);
        $source = $request->filled('m_id') ? $this->visible($user, $request->integer('m_id')) : null;

        $projectId = $request->integer('project_id') ?: ($source !== null ? $source->project_id : CurrentProject::id($user));
        $reportable = collect(Navigation::projectTree($user))->filter(fn (array $p) => ProjectPermissions::can($user, $p[0], 'tickets.report'));
        abort_if($reportable->isEmpty(), 403);

        if ($projectId === null || $projectId === 0) {
            if ($reportable->count() === 1) {
                $projectId = $reportable->first()[0]->id;
            } else {
                return view('tickets.select-project', ['title' => __('Seleziona progetto'), 'projects' => $reportable->values()]);
            }
        }

        $project = Project::query()->findOrFail($projectId);
        abort_unless(ProjectPermissions::can($user, $project, 'tickets.report'), 403);
        if ($request->boolean('make_default')) {
            CurrentProject::set($user, $project->id);
        }

        return view('tickets.create', [
            'title' => __('Nuova anomalia'),
            'pageId' => 'report-bug-page',
            'project' => $project,
            'source' => $source,
            'categories' => Category::query()->forProject($project->id)->get(),
            'versions' => $project->versions()->where('is_obsolete', false)
                ->when(ProjectPermissions::restrictedVersionId($user, $project), fn ($q, int $id) => $q->whereKey($id))->get(),
            'restrictedVersion' => ProjectPermissions::restrictedVersionId($user, $project),
            'assignees' => ProjectPermissions::can($user, $project, 'tickets.assign') ? $this->assignees($project) : collect(),
            'canDueDate' => ProjectPermissions::can($user, $project, 'due_date.update'),
            'canTarget' => ProjectPermissions::can($user, $project, 'tickets.assign'),
            'canTags' => ProjectPermissions::can($user, $project, 'tags.attach'),
            'canUpload' => ProjectPermissions::can($user, $project, 'attachments.upload'),
            'tags' => Tag::query()->usableIn($project->id)->orderBy('name')->get(),
            'customFields' => CustomFields::editable($user, $project, 'report'),
            // Solo i valori che l'utente può leggere nell'anomalia di partenza.
            'customValues' => $source !== null
                ? array_intersect_key(CustomFields::values($source), CustomFields::readable($user, $source->project)->keyBy('id')->all())
                : [],
        ]);
    }

    /** bug_report.php */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'project_id' => ['required', 'integer'],
            'category_id' => [$this->categoryRule($request->integer('project_id')), 'integer'],
            'reproducibility' => ['nullable', 'integer'],
            'severity' => ['nullable', 'integer'],
            'priority' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'product_version' => ['nullable', 'integer'],
            'handler_id' => ['nullable', 'integer'],
            'target_version' => ['nullable', 'integer'],
            'summary' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:65535'],
            'steps_to_reproduce' => ['nullable', 'string', 'max:65535'],
            'additional_info' => ['nullable', 'string', 'max:65535'],
            'tag_string' => ['nullable', 'string', 'max:500'],
            'view_state' => ['nullable', 'integer'],
            'ufile' => ['nullable', 'array'],
            'ufile.*' => ['file'],
        ], [
            'summary.required' => __('Il campo obbligatorio «Riassunto» è vuoto.'),
            'description.required' => __('Il campo obbligatorio «Descrizione» è vuoto.'),
            'category_id.required' => __('Il campo obbligatorio «Categoria» è vuoto.'),
        ]);

        $project = Project::query()->findOrFail((int) $data['project_id']);
        $custom = CustomFields::validate(CustomFields::editable($user, $project, 'report'), $request->all(), 'report');

        $ticket = $this->tickets->batch(function () use ($user, $data, $project, $request, $custom): Ticket {
            $ticket = $this->tickets->create($user, [
                'project_id' => $project->id,
                'category_id' => self::optionalId($data['category_id'] ?? null),
                'reproducibility' => $data['reproducibility'] ?? null,
                'severity' => $data['severity'] ?? null,
                'priority' => $data['priority'] ?? null,
                'due_date' => LocalTime::parse($data['due_date'] ?? null),
                'version_id' => self::optionalId($data['product_version'] ?? null),
                'handler_id' => self::optionalId($data['handler_id'] ?? null),
                'target_version_id' => ProjectPermissions::can($user, $project, 'tickets.assign') ? self::optionalId($data['target_version'] ?? null) : null,
                'summary' => $data['summary'],
                'description' => $data['description'],
                'steps_to_reproduce' => $data['steps_to_reproduce'] ?? null,
                'additional_info' => $data['additional_info'] ?? null,
                'is_private' => array_key_exists('view_state', $data) && $data['view_state'] !== null
                    ? (int) $data['view_state'] === 50
                    : (bool) config('tracker.fields.private_by_default'),
            ], $this->pastedAttachmentIds($request));

            $this->tickets->setCustomFields($user, $ticket, $custom, initial: true);

            if (! empty($data['tag_string']) && ProjectPermissions::can($user, $project, 'tags.attach')) {
                $this->tickets->attachTags($user, $ticket, (string) $data['tag_string']);
            }

            $this->storeUploads($request, $user, $ticket);

            // Assegnata già alla creazione: passa in «assegnata» come nel vecchio tracker.
            if ($ticket->handler_id !== null) {
                $this->tickets->assign($user, $ticket, $ticket->handler_id);
            }

            return $ticket;
        });

        // Solo ora che è salvata: con la sessione scaduta o un errore la bozza nel browser resta.
        $request->session()->flash('drafts_clear', ['tracker:draft:report:'.$user->id.':'.$project->id]);

        if ($request->boolean('report_stay')) {
            // I campi di classificazione restano compilati per la prossima anomalia.
            $request->session()->flashInput($request->only(['category_id', 'reproducibility', 'severity', 'priority', 'product_version', 'handler_id', 'target_version', 'view_state']) + ['report_stay' => 'on']);

            return $this->done($request, route('tickets.create', ['project_id' => $project->id]), __('Operazione completata con successo. Anomalia :id inserita.', ['id' => $ticket->displayId()]));
        }

        return $this->done($request, route('tickets.show', $ticket), __('Operazione completata con successo.'));
    }

    /** bug_update_page.php */
    public function edit(Request $request, int $ticket): View
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $project = $issue->project;
        abort_unless(ProjectPermissions::can($user, $project, 'tickets.update'), 403);
        abort_if(TicketService::isReadOnly($user, $issue), 403, __('L\'anomalia è in sola lettura: va riaperta per modificarla.'));

        $role = ProjectPermissions::roleIn($user, $project);
        $statuses = $this->statusTargets($user, $issue, $role)->push($issue->status)
            ->unique('id')->sortBy(fn (Status $s) => [$s->legacy_id ?? 1000 + $s->position])->values();

        return view('tickets.edit', [
            'title' => $issue->displayId().': '.$issue->summary,
            'pageId' => 'update-bug-page',
            'projectOverride' => $project,
            'ticket' => $issue,
            'categories' => Category::query()->forProject($project->id)->get(),
            // Con le versioni già indicate: se mancassero dalla tendina, salvando si toglierebbero.
            'versions' => $project->versions()
                ->when(ProjectPermissions::restrictedVersionId($user, $project), fn ($q, int $id) => $q->whereIn('id', array_filter([$id, $issue->version_id, $issue->target_version_id, $issue->fixed_in_version_id])))->get(),
            'assignees' => $this->assigneesWithCurrent($issue),
            'statuses' => $statuses,
            'notes' => ProjectPermissions::visibleNotes($user, $issue)->with(['user', 'attachments'])->get()->each(fn ($note) => $note->setRelation('ticket', $issue)),
            'can' => [
                'assign' => ProjectPermissions::can($user, $project, 'tickets.assign'),
                'private' => ProjectPermissions::can($user, $project, 'tickets.set_private'),
                'due_date' => ProjectPermissions::can($user, $project, 'due_date.update'),
                'note_private' => ProjectPermissions::canViewPrivateNotes($user, $project),
            ],
            'roleLabels' => fn (User $u): string => Roles::label(ProjectPermissions::roleIn($u, $project)),
            // In modifica: quelli da mostrare in aggiornamento che l'utente legge; scrive solo i suoi.
            'customFields' => CustomFields::readable($user, $project)->filter(fn ($f): bool => $f->display_update)->values(),
            'customWritable' => CustomFields::editable($user, $project, 'update')->pluck('id')->all(),
            'customValues' => CustomFields::values($issue),
        ]);
    }

    /** bug_update.php */
    public function update(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->ensureNotStale($request, $issue);

        $data = $request->validate([
            'category_id' => [$this->categoryRule($issue->project_id), 'integer'],
            'view_state' => ['nullable', 'integer'],
            'handler_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'priority' => ['required', 'integer'],
            'severity' => ['required', 'integer'],
            'reproducibility' => ['required', 'integer'],
            'status' => ['required', 'integer'],
            'resolution' => ['required', 'integer'],
            'version' => ['nullable', 'integer'],
            'target_version' => ['nullable', 'integer'],
            'fixed_in_version' => ['nullable', 'integer'],
            'summary' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:65535'],
            'steps_to_reproduce' => ['nullable', 'string', 'max:65535'],
            'additional_info' => ['nullable', 'string', 'max:65535'],
            'bugnote_text' => ['nullable', 'string', 'max:65535'],
        ]);

        $project = $issue->project;
        $originalStatus = $issue->status_id;
        $custom = CustomFields::validate(CustomFields::editable($user, $project, 'update'), $request->all(), 'update', CustomFields::values($issue));
        $visibility = [];
        $changes = [
            'category_id' => self::optionalId($data['category_id'] ?? null),
            'priority' => (int) $data['priority'],
            'severity' => (int) $data['severity'],
            'reproducibility' => (int) $data['reproducibility'],
            'resolution' => (int) $data['resolution'],
            'version_id' => self::optionalId($data['version'] ?? null),
            'fixed_in_version_id' => self::optionalId($data['fixed_in_version'] ?? null),
            'summary' => $data['summary'],
            'description' => $data['description'],
            'steps_to_reproduce' => $data['steps_to_reproduce'] ?? null,
            'additional_info' => $data['additional_info'] ?? null,
        ];
        if (ProjectPermissions::can($user, $project, 'tickets.set_private') && isset($data['view_state'])) {
            $visibility['is_private'] = (int) $data['view_state'] === 50;
            // Risolvendo o chiudendo l'anomalia può diventare di sola lettura: la visibilità va salvata prima.
            if ((int) $data['status'] !== $originalStatus && Status::query()->find((int) $data['status'])?->type !== StatusType::Open) {
                $changes += $visibility;
                $visibility = [];
            }
        }
        if (ProjectPermissions::can($user, $project, 'tickets.assign')) {
            $changes['target_version_id'] = self::optionalId($data['target_version'] ?? null);
        }
        if (ProjectPermissions::can($user, $project, 'due_date.update')) {
            $changes['due_date'] = LocalTime::parse($data['due_date'] ?? null);
        }

        $this->tickets->batch(function () use ($user, $issue, $changes, $visibility, $data, $request, $originalStatus, $custom): void {
            $updated = $this->tickets->update($user, $issue, $changes);
            $updated = $this->tickets->setCustomFields($user, $updated, $custom);

            if (ProjectPermissions::can($user, $updated->project, 'tickets.assign') && array_key_exists('handler_id', $data)) {
                $handler = self::optionalId($data['handler_id']);
                if ($handler !== $updated->handler_id) {
                    $updated = $this->tickets->assign($user, $updated, $handler);
                }
            }

            // Lo stato si cambia solo se l'utente l'ha scelto (l'assegnazione può già averlo portato in «assegnata»).
            $statusChanged = (int) $data['status'] !== $originalStatus && (int) $data['status'] !== $updated->status_id;
            if ($statusChanged) {
                $this->tickets->changeStatus($user, $updated, Status::query()->findOrFail((int) $data['status']));
            }

            $note = trim((string) ($data['bugnote_text'] ?? ''));
            if ($note !== '') {
                $this->tickets->addNote($user, $updated->refresh(), $note, $request->boolean('private'), withStatusChange: $statusChanged);
            }

            // Per ultima: chi rende privata un'anomalia può non vederla più.
            if ($visibility !== []) {
                $this->tickets->update($user, $updated->refresh(), $visibility);
            }
        });

        // La nota scritta in questo modulo è salvata; quella in corso nella pagina dell'anomalia resta.
        $noteDraft = 'tracker:draft:bugnote:'.$user->id.':'.$issue->id.':update';
        if (! ProjectPermissions::canViewTicket($user, $issue)) {
            return redirect()->route('tickets.index')->with('status', __('Operazione completata con successo.'))->with('drafts_clear', [$noteDraft]);
        }

        $requested = ProjectPermissions::can($user, $project, 'tickets.assign') && array_key_exists('handler_id', $data) ? self::optionalId($data['handler_id']) : null;

        return redirect()->route('tickets.show', $issue)->with('status', self::substitution($requested, $issue->refresh()) ?? __('Operazione completata con successo.'))->with('drafts_clear', [$noteDraft]);
    }

    /** bug_change_status_page.php */
    public function statusForm(Request $request, int $ticket): View
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $project = $issue->project;
        $new = Status::query()->findOrFail($request->integer('new_status'));
        $role = ProjectPermissions::roleIn($user, $project);

        abort_unless($this->statusTargets($user, $issue, $role)->contains('id', $new->id), 403);
        // In sola lettura si chiude o si riapre soltanto, con la sola nota.
        $readonly = TicketService::isReadOnly($user, $issue);
        abort_if($readonly && $new->type === StatusType::Resolved, 403);

        $resolvedOrClosed = $new->type !== StatusType::Open && ! $readonly;
        $fixedResolution = 20;
        [$titleText, $buttonText] = array_map(static fn (string $text): string => __($text), config('tracker.status_actions.'.$new->key) ?? [$new->label(), $new->label()]);

        return view('tickets.status', [
            'title' => $issue->displayId().': '.$issue->summary,
            'pageId' => 'view-issue-page',
            'ticket' => $issue,
            'newStatus' => $new,
            'heading' => $titleText,
            'button' => $buttonText,
            'changeType' => (string) $request->query('change_type', 'change_status'),
            'showResolution' => $resolvedOrClosed && ($new->type === StatusType::Resolved || $issue->resolution < $fixedResolution),
            'defaultResolution' => $issue->resolution >= $fixedResolution ? $issue->resolution : $fixedResolution,
            'showFixedIn' => $resolvedOrClosed && ProjectPermissions::can($user, $project, 'tickets.update') && $project->versions()->exists(),
            'unresolvedChildren' => $resolvedOrClosed && $this->hasUnresolvedChildren($issue),
            'assignees' => ! $readonly && ProjectPermissions::can($user, $project, 'tickets.assign') ? $this->assigneesWithCurrent($issue) : null,
            'suggestedHandler' => $issue->handler_id ?? (ProjectPermissions::can($user, $project, 'tickets.assign') ? $user->id : null),
            'canDueDate' => ! $readonly && ProjectPermissions::can($user, $project, 'due_date.update'),
            'canPrivate' => ProjectPermissions::canViewPrivateNotes($user, $project),
            'versions' => $project->versions()->get(),
            'statusFields' => ! $readonly && ($context = CustomFields::statusContext($new)) !== null ? CustomFields::editable($user, $project, $context) : collect(),
        ] + $this->viewData($request, $ticket));
    }

    /** bug_update.php con action_type=change_status */
    public function changeStatus(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->ensureNotStale($request, $issue);

        $data = $request->validate([
            'status' => ['required', 'integer'],
            'resolution' => ['nullable', 'integer'],
            'duplicate_id' => ['nullable', 'integer'],
            'handler_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'fixed_in_version' => ['nullable', 'integer'],
            'bugnote_text' => ['nullable', 'string', 'max:65535'],
        ]);

        $new = Status::query()->findOrFail((int) $data['status']);
        // In sola lettura (chiusura o riapertura) contano solo lo stato e la nota.
        $readonly = TicketService::isReadOnly($user, $issue);
        $context = $readonly ? null : CustomFields::statusContext($new);
        $custom = $context === null ? [] : CustomFields::validate(CustomFields::editable($user, $issue->project, $context), $request->all(), $context, CustomFields::values($issue));

        $this->tickets->batch(function () use ($user, $issue, $new, $data, $request, $custom, $readonly): void {
            $project = $issue->project;
            if ($readonly) {
                $issue = $this->tickets->changeStatus($user, $issue, $new);
                $note = trim((string) ($data['bugnote_text'] ?? ''));
                if ($note !== '') {
                    $this->tickets->addNote($user, $issue->refresh(), $note, $request->boolean('private'), withStatusChange: true);
                }

                return;
            }
            // I campi extra valgono solo per chi può modificarli: chi può soltanto
            // cambiare stato (es. il segnalatore) non viene respinto per questi.
            $changes = [];
            if (ProjectPermissions::can($user, $project, 'tickets.update')) {
                if (isset($data['resolution'])) {
                    $changes['resolution'] = (int) $data['resolution'];
                }
                if (! empty($data['fixed_in_version'])) {
                    $changes['fixed_in_version_id'] = (int) $data['fixed_in_version'];
                }
            }
            if (ProjectPermissions::can($user, $project, 'due_date.update') && $request->has('due_date')) {
                $changes['due_date'] = LocalTime::parse($data['due_date'] ?? null);
            }

            // Verso uno stato aperto prima lo stato (riaprendo l'anomalia torna modificabile); verso uno
            // risolto o chiuso per ultimo, perché da lì in poi può essere in sola lettura.
            $statusFirst = $new->type === StatusType::Open;
            if ($statusFirst) {
                $issue = $this->tickets->changeStatus($user, $issue, $new);
            }
            $issue = $this->tickets->setCustomFields($user, $issue, $custom);
            if ($changes !== []) {
                $issue = $this->tickets->update($user, $issue, $changes);
            }

            if (ProjectPermissions::can($user, $project, 'tickets.assign') && $request->has('handler_id')) {
                $handler = self::optionalId($data['handler_id'] ?? null);
                if ($handler !== $issue->handler_id) {
                    $issue = $this->tickets->setHandler($user, $issue, $handler);
                }
            }

            if (! empty($data['duplicate_id']) && ProjectPermissions::can($user, $project, 'tickets.update')) {
                $other = ProjectPermissions::visibleTickets($user)->whereKey((int) $data['duplicate_id'])->with('project')->first()
                    ?? throw ValidationException::withMessages(['duplicate_id' => __('Anomalia :id non trovata.', ['id' => (int) $data['duplicate_id']])]);
                $this->tickets->addRelation($user, $issue, $other, 'duplicate_of');
            }

            if (! $statusFirst) {
                $issue = $this->tickets->changeStatus($user, $issue, $new);
            }

            $note = trim((string) ($data['bugnote_text'] ?? ''));
            if ($note !== '') {
                $this->tickets->addNote($user, $issue->refresh(), $note, $request->boolean('private'), withStatusChange: true);
            }
        });

        $requested = ! $readonly && ProjectPermissions::can($user, $issue->project, 'tickets.assign') ? self::optionalId($data['handler_id'] ?? null) : null;

        return redirect()->route('tickets.show', $issue)->with('status', self::substitution($requested, $issue->refresh()) ?? __('Operazione completata con successo.'));
    }

    /** Messaggio quando l'assegnazione è andata al sostituto di un assente. */
    private static function substitution(?int $requested, Ticket $ticket): ?string
    {
        if ($requested === null || $ticket->handler_id === null || $ticket->handler_id === $requested) {
            return null;
        }
        $absent = User::query()->find($requested);
        $substitute = User::query()->find($ticket->handler_id);

        return $absent !== null && $substitute !== null
            ? sprintf(__('%s è assente fino al %s: l\'anomalia è stata assegnata al sostituto %s.'), $absent->name ?: $absent->username,
                Locales::date($absent->absent_until, 'd/m/Y') ?? '', $substitute->name ?: $substitute->username)
            : null;
    }

    /** Valore di una tendina: i browser inviano testo, «0» o vuoto vogliono dire «nessuno». */
    private static function optionalId(mixed $value): ?int
    {
        return ((int) $value) ?: null;
    }

    /** bug_update.php con action_type=assign («Assegna a:» nella pagina dell'anomalia). */
    public function assign(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $requested = $request->integer('handler_id') ?: null;
        $issue = $this->tickets->assign($user, $issue, $requested);

        return redirect()->route('tickets.show', $issue)->with('status', self::substitution($requested, $issue) ?? __('Operazione completata con successo.'));
    }

    /**
     * Modifica rapida dall'elenco: priorità, «assegna a me» o stato, con gli
     * stessi controlli della pagina di modifica (permessi, workflow, sola lettura).
     */
    public function quick(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $request->validate(['priority' => ['nullable', 'integer'], 'status' => ['nullable', 'integer']]);

        $this->tickets->batch(function () use ($request, $user, $issue): void {
            if ($request->filled('priority')) {
                abort_unless(array_key_exists($request->integer('priority'), config('tracker.fields.priorities')), 422);
                $this->tickets->update($user, $issue, ['priority' => $request->integer('priority')]);
            }
            if ($request->boolean('assign_me')) {
                $this->tickets->assign($user, $issue, $user->id);
            }
            if ($request->filled('status')) {
                $role = ProjectPermissions::roleIn($user, $issue->project);
                $target = $this->statusTargets($user, $issue->refresh(), $role)->firstWhere('id', $request->integer('status'));
                abort_unless($target instanceof Status, 403);
                $this->tickets->changeStatus($user, $issue, $target);
            }
        });

        // Si torna alla stessa riga dell'elenco.
        return redirect()->to(strtok(url()->previous(), '#').'#ticket-'.$issue->id)->with('status', __('Anomalia :id aggiornata.', ['id' => $issue->displayId()]));
    }

    /** Voto «+1» o ritiro del voto. */
    public function vote(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->toggleVote($user, $issue);

        return redirect()->route('tickets.show', $issue);
    }

    public function addCollaborator(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $other = User::query()->where('is_active', true)->findOrFail($request->integer('user_id'));
        $this->tickets->batch(fn () => $this->tickets->setCollaborator($user, $issue, $other, true));

        return redirect()->route('tickets.show', $issue)->with('status', __('Operazione completata con successo.'));
    }

    public function removeCollaborator(Request $request, int $ticket, User $collaborator): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->batch(fn () => $this->tickets->setCollaborator($user, $issue, $collaborator, false));

        return redirect()->route('tickets.show', $issue);
    }

    /** bug_monitor_add.php / bug_monitor_delete.php per sé stessi. */
    public function monitor(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->setMonitor($user, $issue, $user, $request->input('action') !== 'unmonitor');

        return redirect()->route('tickets.show', $issue);
    }

    /** bug_monitor_add.php con user_to_add (nome utente). */
    public function addMonitor(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $names = array_filter(array_map('trim', explode('|', str_replace(',', '|', $request->string('user_to_add')->toString()))));

        // Tutti o nessuno: con un nome sbagliato non si aggiungono solo i primi.
        $this->tickets->batch(function () use ($names, $user, $issue): void {
            foreach ($names as $name) {
                $other = User::query()->where('username', $name)->where('is_active', true)->first()
                    ?? throw ValidationException::withMessages(['user_to_add' => __('Utente ":name" non trovato.', ['name' => $name])]);
                $this->tickets->setMonitor($user, $issue, $other, true);
            }
        });

        return redirect()->to(route('tickets.show', $issue).'#monitors');
    }

    public function removeMonitor(Request $request, int $ticket, User $user): RedirectResponse
    {
        $actor = $this->user($request);
        $issue = $this->visible($actor, $ticket);
        $this->tickets->setMonitor($actor, $issue, $user, false);

        return redirect()->to(route('tickets.show', $issue).'#monitors');
    }

    /** bug_reminder_page.php */
    public function reminderForm(Request $request, int $ticket): View
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        abort_unless(ProjectPermissions::can($user, $issue->project, 'tickets.remind'), 403);

        return view('tickets.reminder', [
            'title' => $issue->displayId().': '.$issue->summary,
            'pageId' => 'view-issue-page',
            'canPrivate' => ProjectPermissions::canViewPrivateNotes($user, $issue->project),
            'recipients' => $this->assignees($issue->project)->filter(fn (User $u) => ProjectPermissions::canViewTicket($u, $issue))->values(),
        ] + $this->viewData($request, $ticket));
    }

    /** bug_reminder.php */
    public function sendReminder(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $data = $request->validate(['to' => ['required', 'array'], 'to.*' => ['integer'], 'bugnote_text' => ['required', 'string', 'max:65535']], ['to.required' => __('Nessun promemoria può essere inviato'), 'bugnote_text.required' => __('Scrivi il testo del promemoria.')]);
        $this->tickets->sendReminder($user, $issue, array_values(array_map('intval', $data['to'])), $data['bugnote_text'], $request->boolean('private'));

        return redirect()->route('tickets.show', $issue)->with('status', __('Operazione completata con successo.'));
    }

    /** bug_stick.php */
    public function sticky(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->update($user, $issue, ['is_sticky' => $request->input('action') === 'stick']);

        return redirect()->route('tickets.show', $issue);
    }

    /** jump_to_bug.php: «Anomalia #» nella barra in alto. */
    public function jump(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $text = trim($request->string('bug_id')->toString());
        // Non un numero né un codice «PRJ-120»: ricerca globale.
        if ($text !== '' && preg_match('/^(#?\d+|[A-Za-z][A-Za-z0-9]*-\d+)$/', $text) !== 1) {
            return redirect()->route('search', ['q' => $text]);
        }
        $id = (int) preg_replace('/\D/', '', $text);
        $query = ProjectPermissions::visibleTickets($user)->whereKey($id);
        // «PRJ-120»: il codice deve essere quello del progetto dell'anomalia.
        if (preg_match('/^([A-Za-z][A-Za-z0-9]*)-(\d+)$/', $text, $m) === 1) {
            $id = (int) $m[2];
            $query = ProjectPermissions::visibleTickets($user)->whereKey($id)->whereHas('project', fn ($p) => $p->where('code', strtoupper($m[1])));
        }

        if ($id > 0 && $query->exists()) {
            return redirect()->route('tickets.show', $id);
        }

        return back()->withErrors(['bug_id' => __('Anomalia :id non trovata.', ['id' => $id])]);
    }

    /**
     * La categoria è obbligatoria (come nel vecchio tracker) se il progetto ne ha almeno una.
     */
    private function categoryRule(int $projectId): string
    {
        return Category::query()->forProject($projectId)->exists() ? 'required' : 'nullable';
    }

    /**
     * Dopo il salvataggio: reindirizza, oppure (invio con Dropzone) restituisce
     * l'indirizzo in JSON, così errori e messaggi non si perdono per strada.
     */
    private function done(Request $request, string $url, ?string $status = null): RedirectResponse|JsonResponse
    {
        if ($status !== null) {
            $request->session()->flash('status', $status);
        }

        return $request->ajax() ? response()->json(['redirect' => $url]) : redirect()->to($url);
    }

    /**
     * Il ticket, se l'utente può vederlo; altrimenti 404 (come se non esistesse).
     */
    private function visible(User $user, int $id): Ticket
    {
        /** @var Ticket */
        return ProjectPermissions::visibleTickets($user)->whereKey($id)
            ->with(['project', 'status', 'category', 'reporter', 'handler', 'version', 'targetVersion', 'fixedInVersion', 'tags'])
            ->firstOrFail();
    }

    /** Eventi di cronologia che non toccano i campi del modulo. */
    private const NON_CONFLICTING_HISTORY = [
        'note_added', 'note_edited', 'note_deleted', 'file_added', 'file_deleted', 'monitor_added', 'monitor_removed',
        'tag_added', 'tag_removed', 'relation_added', 'relation_removed', 'copied_to',
        'copied_from', 'note_visibility', 'collaborator_added', 'collaborator_removed',
    ];

    /**
     * Stati in cui l'utente può portare l'anomalia: il workflow e, per riaprirla,
     * anche il permesso di riapertura.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Status>
     */
    public function statusTargets(User $user, Ticket $ticket, string $role): \Illuminate\Database\Eloquent\Collection
    {
        $targets = $this->workflow->targetsFor($user, $ticket->status, $role);
        if ($ticket->status->type === StatusType::Open || TicketService::canReopen($user, $ticket)) {
            return $targets;
        }

        return $targets->filter(fn (Status $s): bool => $s->type !== StatusType::Open)->values();
    }

    /**
     * Un altro utente ha salvato dopo l'apertura della pagina: come il vecchio tracker
     * (last_updated) si rifiuta, invece di sovrascrivere le sue modifiche.
     */
    private function ensureNotStale(Request $request, Ticket $ticket): void
    {
        $seen = $request->integer('last_updated');
        // Contano solo le modifiche ai campi: una nota, un allegato o un osservatore
        // aggiunti da altri non vanno in conflitto con il modulo.
        $changed = $seen > 0 && $ticket->updated_at->getTimestamp() > $seen && TicketHistory::query()
            ->where('ticket_id', $ticket->id)
            ->where('created_at', '>', Carbon::createFromTimestamp($seen))
            ->whereNotIn('field', self::NON_CONFLICTING_HISTORY)
            ->exists();
        if ($changed) {
            throw ValidationException::withMessages(['last_updated' => __('L\'anomalia è stata modificata da un altro utente dopo che l\'hai aperta. Ricarica la pagina e ripeti la modifica.')]);
        }
    }

    /**
     * Utenti a cui si può assegnare (handle_bug_threshold nel progetto).
     *
     * @return Collection<int, User>
     */
    private function assignees(Project $project): Collection
    {
        return ProjectPermissions::usersAllowedIn([$project->id], 'tickets.assign');
    }

    /**
     * Per i moduli che inviano sempre l'assegnatario: anche quello attuale, se è stato
     * disattivato o ha perso il permesso. Altrimenti salvando si toglierebbe da solo.
     *
     * @return Collection<int, User>
     */
    private function assigneesWithCurrent(Ticket $ticket): Collection
    {
        $users = $this->assignees($ticket->project);

        return $ticket->handler === null || $users->contains('id', $ticket->handler_id) ? $users : $users->concat([$ticket->handler]);
    }

    /**
     * Anomalia precedente e successiva nel filtro corrente (<< e >>).
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function neighbours(User $user, Ticket $ticket): array
    {
        // L'elenco degli id del filtro si ricalcola al massimo ogni minuto o quando
        // cambia il filtro: aprendo un'anomalia dopo l'altra non si rifà la query.
        $filter = IssueFilter::current($user);
        $key = 'neighbours.'.md5((string) json_encode([$filter, CurrentProject::id($user)]));
        $cached = session($key);
        if (is_array($cached) && ($cached['at'] ?? 0) > time() - 60 && in_array($ticket->id, $cached['ids'] ?? [], true)) {
            /** @var list<int> $ids */
            $ids = $cached['ids'];
        } else {
            $ids = IssueFilter::query($user, $filter)->limit(2000)->pluck('tickets.id')->map(fn ($id) => (int) $id)->all();
            session()->forget(array_values(array_filter(array_keys(session()->all()), fn (string $k): bool => str_starts_with($k, 'neighbours.'))));
            session()->put($key, ['at' => time(), 'ids' => $ids]);
        }
        $index = array_search($ticket->id, $ids, true);

        if ($index === false) {
            return [null, null];
        }

        $index = (int) $index;

        return [$ids[$index - 1] ?? null, $ids[$index + 1] ?? null];
    }

    /**
     * Relazioni visibili: [descrizione, anomalia collegata, relazione].
     *
     * @return list<array{0: string, 1: Ticket, 2: TicketRelation}>
     */
    private function relations(User $user, Ticket $ticket): array
    {
        $rows = TicketRelation::query()->where('source_id', $ticket->id)->orWhere('target_id', $ticket->id)->orderBy('id')->get();
        $visible = ProjectPermissions::visibleTickets($user)
            ->whereIn('tickets.id', $rows->map(fn (TicketRelation $r) => $r->source_id === $ticket->id ? $r->target_id : $r->source_id))
            ->with(['status', 'handler'])->get()->keyBy('id');

        $result = [];
        foreach ($rows as $relation) {
            $isSource = $relation->source_id === $ticket->id;
            $other = $visible->get($isSource ? $relation->target_id : $relation->source_id);
            if ($other !== null) {
                $result[] = [__(TicketRelation::TYPES[$relation->type][$isSource ? 0 : 1] ?? $relation->type), $other, $relation];
            }
        }

        return $result;
    }

    private function hasUnresolvedChildren(Ticket $ticket): bool
    {
        return TicketRelation::query()->where('type', 'parent_of')->where('source_id', $ticket->id)
            ->whereHas('target.status', fn ($q) => $q->where('type', StatusType::Open->value))->exists();
    }

    /**
     * @return list<int>
     */
    private function pastedAttachmentIds(Request $request): array
    {
        return array_values(array_filter(array_map('intval', (array) $request->input('attachments', [])), fn (int $id) => $id > 0));
    }

    private function storeUploads(Request $request, User $user, Ticket $ticket, ?TicketNote $note = null): void
    {
        $files = $request->file('ufile', []);
        $files = is_array($files) ? $files : [$files];
        if ($files === [] || ! ProjectPermissions::can($user, $ticket->project, 'attachments.upload')) {
            return;
        }

        // Prima si controllano tutti: un file rifiutato non lascia gli altri su disco.
        foreach ($files as $file) {
            AttachmentStore::assertAcceptable($file);
        }

        foreach ($files as $file) {
            $this->tickets->attach($user, $ticket, $file, $this->store, $note);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
