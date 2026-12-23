<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\StatusType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\Api\RestInput;
use App\Support\Api\RestJson;
use App\Support\CustomFields\CustomFields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * API REST del vecchio tracker (api/rest): utente corrente, progetti, anomalie (lettura,
 * ricerca, creazione, modifica, eliminazione), note, allegati, etichette,
 * relazioni e osservatori.
 * Ogni chiamata agisce come l'utente del token, con gli stessi controlli
 * dell'interfaccia (ProjectPermissions, TicketService).
 */
final class RestController extends Controller
{
    private const MAX_PAGE_SIZE = 100;

    /** Campi comuni a creazione e modifica, nel formato del vecchio tracker. */
    private const ISSUE_RULES = [
        'steps_to_reproduce' => ['sometimes', 'nullable', 'string', 'max:65535'],
        'additional_information' => ['sometimes', 'nullable', 'string', 'max:65535'],
        'category' => ['sometimes', 'nullable', 'array'],
        'handler' => ['sometimes', 'nullable', 'array'],
        'priority' => ['sometimes', 'array'],
        'severity' => ['sometimes', 'array'],
        'reproducibility' => ['sometimes', 'array'],
        'view_state' => ['sometimes', 'array'],
        'version' => ['sometimes', 'nullable', 'array'],
        'target_version' => ['sometimes', 'nullable', 'array'],
        'due_date' => ['sometimes', 'nullable', 'date'],
        'sticky' => ['sometimes', 'boolean'],
        'custom_fields' => ['sometimes', 'array', 'max:100'],
        'tags' => ['sometimes', 'array', 'max:50'],
        'files' => ['sometimes', 'array', 'max:10'],
    ];

    public function __construct(private readonly TicketService $tickets, private readonly AttachmentStore $store) {}

    /** GET users/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(RestJson::me($this->user($request)));
    }

    /** GET issues?page_size=&page=&project_id=&search= */
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $size = max(1, min(self::MAX_PAGE_SIZE, $request->integer('page_size', 50)));
        $page = min(1_000_000, max(1, $request->integer('page', 1)));

        // Senza project_id: tutti i progetti visibili (come l'API del vecchio tracker), chiuse escluse.
        $projects = array_values(array_filter(array_map('intval', (array) $request->query('project_id', [])), fn (int $id): bool => $id > 0));
        // Filtri standard del vecchio tracker: assigned, reported, monitored, unassigned.
        $standard = match ((string) $request->query('filter_id', '')) {
            'assigned' => ['handler_id' => [IssueFilter::MYSELF]],
            'reported' => ['reporter_id' => [IssueFilter::MYSELF]],
            'monitored' => ['monitor_user_id' => [IssueFilter::MYSELF]],
            'unassigned' => ['handler_id' => [IssueFilter::NONE]],
            default => [],
        };
        $filter = IssueFilter::normalize([
            'project_id' => $projects === [] ? [IssueFilter::ANY] : $projects,
            'search' => trim((string) $request->query('search', '')),
        ] + $standard);

        $issues = IssueFilter::query($user, $filter)
            ->with(['project', 'category', 'reporter', 'handler', 'status', 'version', 'targetVersion', 'fixedInVersion', 'customValues'])
            ->forPage($page, $size)->get();

        return response()->json(['issues' => $issues->map(fn (Ticket $t): array => RestJson::issue($user, $t, false))->values()->all()]);
    }

    /** GET issues/{id} */
    public function show(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $ticket->load(['category', 'reporter', 'handler', 'status', 'version', 'targetVersion', 'fixedInVersion', 'attachments.user', 'tags']);

        return response()->json(['issues' => [RestJson::issue($user, $ticket)]]);
    }

    /** POST issues/{id}/notes {text, view_state: {name|id}, files?: [{name, content}]} */
    public function addNote(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:65000'],
            'view_state' => ['nullable', 'array'],
            'files' => ['nullable', 'array'],
        ]);

        $state = $data['view_state'] ?? [];
        $private = ($state['name'] ?? null) === 'private' || (int) ($state['id'] ?? 10) === 50;

        $uploads = $this->decodeFiles($user, $ticket->project, $data['files'] ?? []);
        try {
            $note = $this->tickets->batch(function () use ($user, $ticket, $data, $private, $uploads): TicketNote {
                $note = $this->tickets->addNote($user, $ticket, $data['text'], $private);
                $this->storeFiles($user, $ticket, $uploads, $note);

                return $note;
            });
        } finally {
            self::cleanup($uploads);
        }
        $note->load(['user', 'attachments.user']);

        return response()->json(['note' => RestJson::note($note)], 201);
    }

    /** GET projects */
    public function projects(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $projects = ProjectPermissions::visibleProjectList($user)->load('versions');

        return response()->json(['projects' => $projects->map(fn (Project $p): array => RestJson::project($user, $p))->values()->all()]);
    }

    /** GET projects/{id} */
    public function project(Request $request, int $project): JsonResponse
    {
        $user = $this->user($request);
        $found = ProjectPermissions::visibleProjectList($user)->firstWhere('id', $project);
        abort_unless($found instanceof Project, 404, sprintf(__('Progetto %d non trovato.'), $project));

        return response()->json(['projects' => [RestJson::project($user, $found->load('versions'))]]);
    }

    /**
     * POST issues: come bug_report.php. Campi nel formato del vecchio tracker
     * (project, category, handler, priority… come {"id"} o {"name"}).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(self::ISSUE_RULES + [
            'summary' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:65535'],
            'project' => ['required', 'array'],
        ]);

        $project = RestInput::project($user, $data['project']);
        abort_unless(ProjectPermissions::can($user, $project, 'tickets.report'), 403, __('Non puoi segnalare anomalie in questo progetto.'));
        $category = RestInput::category($project, $data['category'] ?? null);
        if ($category === null && Category::query()->forProject($project->id)->exists()) {
            throw ValidationException::withMessages(['category' => __('Il campo obbligatorio «Categoria» è vuoto.')]);
        }
        $custom = CustomFields::validate(CustomFields::editable($user, $project, 'report'), RestInput::customFields($project, $data['custom_fields'] ?? null), 'report');
        $uploads = $this->decodeFiles($user, $project, $data['files'] ?? []);

        try {
            $ticket = $this->tickets->batch(function () use ($user, $project, $data, $category, $custom, $uploads): Ticket {
                $ticket = $this->tickets->create($user, [
                    'project_id' => $project->id,
                    'category_id' => $category,
                    'priority' => isset($data['priority']) ? RestInput::enum('priorities', 'priority', $data['priority']) : null,
                    'severity' => isset($data['severity']) ? RestInput::enum('severities', 'severity', $data['severity']) : null,
                    'reproducibility' => isset($data['reproducibility']) ? RestInput::enum('reproducibilities', 'reproducibility', $data['reproducibility']) : null,
                    'summary' => $data['summary'],
                    'description' => $data['description'],
                    'steps_to_reproduce' => $data['steps_to_reproduce'] ?? null,
                    'additional_info' => $data['additional_information'] ?? null,
                    'version_id' => RestInput::version($project, $data['version'] ?? null, 'version'),
                    'target_version_id' => RestInput::version($project, $data['target_version'] ?? null, 'target_version'),
                    'due_date' => isset($data['due_date']) ? LocalTime::parse((string) $data['due_date']) : null,
                    'is_private' => isset($data['view_state']) ? RestInput::isPrivate($data['view_state']) : (bool) config('tracker.fields.private_by_default'),
                ]);
                $this->tickets->setCustomFields($user, $ticket, $custom, initial: true);
                $this->applyTags($user, $ticket, $data['tags'] ?? []);
                $this->storeFiles($user, $ticket, $uploads);
                $handler = RestInput::user($data['handler'] ?? null, 'handler');
                if ($handler !== null) {
                    $ticket = $this->tickets->assign($user, $ticket, $handler);
                }
                if (! empty($data['sticky'])) {
                    $ticket = $this->tickets->update($user, $ticket, ['is_sticky' => true]);
                }

                return $ticket;
            });
        } finally {
            self::cleanup($uploads);
        }

        return response()->json(['issue' => $this->fullIssue($user, $ticket)], 201);
    }

    /**
     * PATCH issues/{id}: solo i campi presenti nel corpo (anche dentro «issue»).
     * Stato e assegnatario passano dal workflow come nell'interfaccia.
     */
    public function update(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $body = is_array($request->input('issue')) ? $request->input('issue') : $request->all();
        $data = validator($body, self::ISSUE_RULES + [
            'summary' => ['sometimes', 'string', 'max:128'],
            'description' => ['sometimes', 'string', 'max:65535'],
            'project' => ['sometimes', 'array'],
            'status' => ['sometimes', 'array'],
            'resolution' => ['sometimes', 'array'],
            'fixed_in_version' => ['sometimes', 'nullable', 'array'],
        ])->validate();

        $project = array_key_exists('project', $data) ? RestInput::project($user, $data['project']) : $ticket->project;
        $changes = [];
        foreach (['summary' => 'summary', 'description' => 'description', 'steps_to_reproduce' => 'steps_to_reproduce', 'additional_information' => 'additional_info'] as $key => $field) {
            if (array_key_exists($key, $data)) {
                $changes[$field] = (string) $data[$key];
            }
        }
        foreach (['priority' => 'priorities', 'severity' => 'severities', 'reproducibility' => 'reproducibilities', 'resolution' => 'resolutions'] as $key => $enum) {
            if (array_key_exists($key, $data)) {
                $changes[$key] = RestInput::enum($enum, $key, $data[$key]);
            }
        }
        if ($project->id !== $ticket->project_id) {
            $changes['project_id'] = $project->id;
        }
        if (array_key_exists('category', $data)) {
            $changes['category_id'] = RestInput::category($project, $data['category']);
        }
        foreach (['version' => 'version_id', 'target_version' => 'target_version_id', 'fixed_in_version' => 'fixed_in_version_id'] as $key => $field) {
            if (array_key_exists($key, $data)) {
                $changes[$field] = RestInput::version($project, $data[$key], $key);
            }
        }
        if (array_key_exists('view_state', $data)) {
            $changes['is_private'] = RestInput::isPrivate($data['view_state']);
        }
        if (array_key_exists('sticky', $data)) {
            $changes['is_sticky'] = (bool) $data['sticky'];
        }
        if (array_key_exists('due_date', $data)) {
            $changes['due_date'] = LocalTime::parse($data['due_date'] === null ? null : (string) $data['due_date']);
        }
        $handler = array_key_exists('handler', $data) ? [RestInput::user($data['handler'], 'handler')] : null;
        $status = array_key_exists('status', $data) ? RestInput::status($data['status']) : null;
        $input = array_key_exists('custom_fields', $data) ? RestInput::customFields($project, $data['custom_fields']) : null;
        $current = CustomFields::values($ticket);
        $custom = $input === null ? [] : CustomFields::validate(CustomFields::editable($user, $project, 'update'), $input, 'update', $current);
        // Risolvendo o chiudendo si possono compilare anche i campi chiesti solo in quel momento.
        $context = $input !== null && $status !== null && $status->id !== $ticket->status_id ? CustomFields::statusContext($status) : null;
        if ($context !== null) {
            $custom += CustomFields::validate(CustomFields::editable($user, $project, $context), $input, $context, $current);
        }

        // Verso uno stato risolto o chiuso lo stato va per ultimo: poi l'anomalia può essere in sola lettura.
        $statusLast = $status !== null && $status->type !== StatusType::Open;
        // Altrimenti per ultima la visibilità: chi rende privata un'anomalia può non vederla più.
        $visibility = $statusLast ? [] : array_intersect_key($changes, ['is_private' => true]);
        $changes = array_diff_key($changes, $visibility);

        $ticket = $this->tickets->batch(function () use ($user, $ticket, $changes, $visibility, $handler, $status, $statusLast, $custom, $data): Ticket {
            $ticket = $this->tickets->update($user, $ticket, $changes);
            if ($handler !== null && $handler[0] !== $ticket->handler_id) {
                $ticket = $this->tickets->assign($user, $ticket, $handler[0]);
            }
            if ($statusLast) {
                $ticket = $this->tickets->setCustomFields($user, $ticket, $custom);
            }
            if ($status !== null && $status->id !== $ticket->status_id) {
                $ticket = $this->tickets->changeStatus($user, $ticket, $status);
            }
            if (! $statusLast) {
                $ticket = $this->tickets->setCustomFields($user, $ticket, $custom);
            }
            $this->applyTags($user, $ticket, $data['tags'] ?? []);

            return $this->tickets->update($user, $ticket, $visibility);
        });

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]]);
    }

    /** DELETE issues/{id} */
    public function destroy(Request $request, int $issue): Response
    {
        $user = $this->user($request);
        $this->tickets->delete($user, $this->visibleTicket($user, $issue), $this->store);

        return response()->noContent();
    }

    /** POST issues/{id}/tags {tags: [{id}|{name}]} */
    public function addTags(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $data = $request->validate(['tags' => ['required', 'array', 'min:1', 'max:50']]);
        $this->tickets->batch(fn () => $this->applyTags($user, $ticket, $data['tags']));

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]], 201);
    }

    /** DELETE issues/{id}/tags/{tag_id} */
    public function removeTag(Request $request, int $issue, int $tag): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $found = $ticket->tags()->whereKey($tag)->first();
        abort_unless($found instanceof Tag, 404, sprintf(__('Etichetta %d non presente.'), $tag));
        $this->tickets->batch(fn () => $this->tickets->detachTag($user, $ticket, $found));

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]]);
    }

    /** POST issues/{id}/relationships {issue: {id}, type: {id}|{name}} */
    public function addRelationship(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $data = $request->validate(['issue' => ['required', 'array'], 'issue.id' => ['required', 'integer'], 'type' => ['required', 'array']]);

        $names = ['duplicate-of' => 0, 'related-to' => 1, 'parent-of' => 2, 'child-of' => 3, 'has-duplicate' => 4];
        $typeId = isset($data['type']['id']) && is_numeric($data['type']['id']) ? (int) $data['type']['id'] : ($names[(string) ($data['type']['name'] ?? '')] ?? -1);
        [$type, $isSource] = TicketRelation::LEGACY_TYPES[$typeId] ?? throw ValidationException::withMessages(['type' => __('Tipo di relazione non valido.')]);
        $other = ProjectPermissions::visibleTickets($user)->with('project')->whereKey((int) $data['issue']['id'])->first()
            ?? throw ValidationException::withMessages(['issue.id' => __('Anomalia :id non trovata.', ['id' => (int) $data['issue']['id']])]);

        $this->tickets->batch(fn () => $isSource
            ? $this->tickets->addRelation($user, $ticket, $other, $type)
            : $this->tickets->addRelation($user, $other, $ticket, $type, $ticket));

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]], 201);
    }

    /** DELETE issues/{id}/relationships/{relationship_id} */
    public function removeRelationship(Request $request, int $issue, int $relationship): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $relation = TicketRelation::query()->whereKey($relationship)
            ->where(fn ($q) => $q->where('source_id', $ticket->id)->orWhere('target_id', $ticket->id))->first();
        abort_unless($relation instanceof TicketRelation, 404, sprintf(__('Relazione %d non trovata.'), $relationship));
        $this->tickets->batch(fn () => $this->tickets->removeRelation($user, $ticket, $relation));

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]]);
    }

    /** POST issues/{id}/monitors {users: [{id}|{name}]}; senza utenti, chi chiama. */
    public function addMonitors(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $refs = $request->input('users', []);
        $ids = is_array($refs) && $refs !== [] ? array_map(fn ($ref): ?int => RestInput::user($ref, 'users'), $refs) : [$user->id];

        $this->tickets->batch(function () use ($user, $ticket, $ids): void {
            foreach (User::query()->whereIn('id', array_filter($ids))->get() as $monitor) {
                $this->tickets->setMonitor($user, $ticket, $monitor, true);
            }
        });

        return response()->json(['issues' => [$this->fullIssue($user, $ticket)]], 201);
    }

    /**
     * Etichette per nome o id (le nuove si creano come nell'interfaccia).
     *
     * @param  array<mixed>  $refs
     */
    private function applyTags(User $user, Ticket $ticket, array $refs): void
    {
        $names = [];
        foreach ($refs as $i => $ref) {
            $name = is_array($ref) && isset($ref['id']) && is_numeric($ref['id'])
                ? Tag::query()->whereKey((int) $ref['id'])->value('name')
                : (is_array($ref) ? ($ref['name'] ?? null) : $ref);
            if (! is_string($name) || trim($name) === '' || str_contains($name, ',')) {
                throw ValidationException::withMessages(["tags.$i" => __('Etichetta non valida.')]);
            }
            $names[] = $name;
        }
        if ($names !== []) {
            $this->tickets->attachTags($user, $ticket, implode(',', $names));
        }
    }

    /** @return array<string, mixed> */
    private function fullIssue(User $user, Ticket $ticket): array
    {
        $ticket = Ticket::query()->with(['project', 'category', 'reporter', 'handler', 'status', 'version', 'targetVersion', 'fixedInVersion', 'attachments.user', 'tags', 'customValues'])
            ->findOrFail($ticket->id);

        return RestJson::issue($user, $ticket);
    }

    /** POST issues/{id}/files {files: [{name, content (base64)}]} */
    public function addFiles(Request $request, int $issue): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $data = $request->validate(['files' => ['required', 'array', 'min:1', 'max:10']]);

        $uploads = $this->decodeFiles($user, $ticket->project, $data['files']);
        try {
            $this->tickets->batch(fn () => $this->storeFiles($user, $ticket, $uploads));
        } finally {
            self::cleanup($uploads);
        }

        return response()->json([], 201);
    }

    /** GET issues/{id}/files[/{file_id}]: allegati con contenuto in base64. */
    public function files(Request $request, int $issue, ?int $file = null): JsonResponse
    {
        $user = $this->user($request);
        $ticket = $this->visibleTicket($user, $issue);
        $visibleNotes = ProjectPermissions::visibleNotes($user, $ticket)->pluck('id')->all();

        $attachments = $ticket->attachments()->with('user')
            ->when($file !== null, fn ($q) => $q->whereKey($file))
            ->get()
            ->filter(fn (Attachment $a): bool => $a->note_id === null || in_array($a->note_id, $visibleNotes, true));

        if ($file !== null && $attachments->isEmpty()) {
            abort(404, sprintf(__('File #%d non trovato.'), $file));
        }

        $disk = Storage::disk(AttachmentStore::disk());

        return response()->json(['files' => $attachments
            ->map(fn (Attachment $a): array => RestJson::file($a, (string) $disk->get($a->path)))->values()->all()]);
    }

    /**
     * Decodifica e controlla tutti i file prima di salvarne uno.
     *
     * @param  array<mixed>  $files
     * @return list<UploadedFile>
     */
    private function decodeFiles(User $user, Project $project, array $files): array
    {
        if ($files === []) {
            return [];
        }
        abort_unless(ProjectPermissions::can($user, $project, 'attachments.upload'), 403, __('Non hai i permessi per allegare file.'));

        $uploads = [];
        foreach (array_values($files) as $i => $file) {
            $name = is_array($file) ? (string) ($file['name'] ?? '') : '';
            $content = is_array($file) && is_string($file['content'] ?? null) ? base64_decode($file['content'], true) : false;
            if ($name === '' || $content === false) {
                self::cleanup($uploads);

                throw ValidationException::withMessages(["files.$i" => __('Ogni file deve avere «name» e «content» in base64.')]);
            }

            $path = (string) tempnam(sys_get_temp_dir(), 'api');
            file_put_contents($path, $content);
            $uploads[] = $upload = new UploadedFile($path, $name, null, null, true);
            try {
                AttachmentStore::assertAcceptable($upload);
            } catch (ValidationException $e) {
                self::cleanup($uploads);

                throw $e;
            }
        }

        return $uploads;
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private function storeFiles(User $user, Ticket $ticket, array $uploads, ?TicketNote $note = null): void
    {
        foreach ($uploads as $upload) {
            $this->tickets->attach($user, $ticket, $upload, $this->store, $note);
        }
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    private static function cleanup(array $uploads): void
    {
        foreach ($uploads as $upload) {
            if (is_file($upload->getPathname())) {
                unlink($upload->getPathname());
            }
        }
    }

    private function visibleTicket(User $user, int $id): Ticket
    {
        $ticket = Ticket::query()->with('project')->find($id);
        if ($ticket === null || ! ProjectPermissions::canViewTicket($user, $ticket)) {
            abort(404, sprintf(__('Anomalia %d non trovata.'), $id));
        }

        return $ticket;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
