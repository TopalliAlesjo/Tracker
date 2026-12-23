<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Audit;
use App\Support\Projects\ProjectPermissions;
use App\Support\System\ManagedTags;
use App\Support\Tickets\TicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * tag_attach.php, tag_detach.php, tag_view_page.php e manage_tags_page.php.
 */
final class TagController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function attach(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->attachTags($user, $issue, $request->string('tag_string')->toString());

        return redirect()->route('tickets.show', $issue);
    }

    public function detach(Request $request, int $ticket, Tag $tag): RedirectResponse
    {
        $user = $this->user($request);
        $issue = $this->visible($user, $ticket);
        $this->tickets->detachTag($user, $issue, $tag);

        return redirect()->route('tickets.show', $issue);
    }

    /** tag_view_page.php */
    public function show(Request $request, Tag $tag): View
    {
        $user = $this->user($request);
        // Le etichette di un progetto le vede solo chi vede il progetto.
        abort_unless($tag->project_id === null || ProjectPermissions::visibleProjectList($user)->contains('id', $tag->project_id), 404);

        return view('tags.show', [
            'title' => __('Dettagli etichetta: :tag', ['tag' => $tag->name]),
            'tag' => $tag->load('user'),
            'count' => ProjectPermissions::visibleTickets($user)->whereHas('tags', fn ($q) => $q->whereKey($tag->id))->count(),
            'related' => Tag::query()->whereKeyNot($tag->id)
                ->whereHas('tickets', fn ($q) => $q->whereIn('tickets.id', ProjectPermissions::visibleTickets($user)->whereHas('tags', fn ($t) => $t->whereKey($tag->id))->select('tickets.id')))
                ->withCount(['tickets' => fn ($q) => $q->whereIn('tickets.id', ProjectPermissions::visibleTickets($user)->select('tickets.id'))])->orderBy('name')->get(),
        ]);
    }

    /** manage_tags_page.php: elenco, oppure il modulo con ?new=1 o ?edit={id}. */
    public function index(Request $request): View
    {
        $user = $this->user($request);
        $canManage = $user->hasPermission('tags.manage');
        abort_unless($canManage || $user->hasPermission('manage.view'), 403);

        $search = trim($request->string('q')->toString());
        $visible = ProjectPermissions::visibleTickets($user)->select('tickets.id');
        $editing = $canManage && $request->filled('edit') ? ManagedTags::query($user)->findOrFail($request->integer('edit')) : null;

        return view('manage.tags', [
            'title' => __('Gestisci etichette'),
            'search' => $search,
            'tags' => ManagedTags::query($user)->with(['user', 'project'])
                ->withCount(['tickets', 'tickets as visible_count' => fn ($q) => $q->whereIn('tickets.id', $visible)])
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('description', 'like', '%'.addcslashes($search, '%_\\').'%')))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'projects' => $this->assignableProjects($user, $editing),
            'editing' => $editing,
            'showForm' => $canManage && ($editing !== null || $request->boolean('new')),
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasPermission('tags.manage'), 403);
        $tag = Tag::query()->create($this->validated($request, $user, null) + ['user_id' => $user->id]);
        Audit::log('tag.created', $tag, ['nome' => $tag->name]);

        return redirect()->route('manage.tags')->with('tag-status', __('Etichetta «:name» creata.', ['name' => $tag->name]));
    }

    public function update(Request $request, int $tag): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasPermission('tags.manage'), 403);
        $editing = ManagedTags::query($user)->findOrFail($tag);
        $editing->update($this->validated($request, $user, $editing));
        Audit::log('tag.updated', $editing, ['nome' => $editing->name]);

        return redirect()->route('manage.tags')->with('tag-status', __('Etichetta «:name» salvata.', ['name' => $editing->name]));
    }

    public function destroy(Request $request, int $tag): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasPermission('tags.manage'), 403);
        $deleted = ManagedTags::query($user)->findOrFail($tag);
        Audit::log('tag.deleted', $deleted, ['nome' => $deleted->name, 'anomalie' => $deleted->tickets()->count()]);
        $deleted->delete();

        return redirect()->route('manage.tags')->with('tag-status', __('Etichetta «:name» eliminata.', ['name' => $deleted->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, User $user, ?Tag $tag): array
    {
        $request->validate(['name' => ['nullable', 'string']], [], ['name' => 'nome']);
        $request->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', $request->string('name')->toString()))]);

        return $request->validate([
            // Virgola e markup non si possono scrivere nemmeno dall'anomalia (TicketService::attachTags):
            // un'etichetta così non sarebbe né assegnabile né ricercabile.
            'name' => ['required', 'string', 'max:100', Rule::when($request->input('name') !== $tag?->name, ['not_regex:/[<>"`,]/u']), Rule::unique('tags', 'name')->ignore($tag?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            // Vuoto = etichetta comune a tutti i progetti.
            'project_id' => ['nullable', 'integer', Rule::in($this->assignableProjects($user, $tag)->modelKeys())],
        ], [
            'name.unique' => __('Esiste già un\'etichetta con questo nome.'),
            'name.not_regex' => __('Il nome non può contenere virgole né i caratteri < > " `.'),
        ], ['name' => __('nome'), 'description' => __('descrizione'), 'project_id' => __('progetto')]);
    }

    /**
     * Progetti a cui si può legare l'etichetta: quelli visibili e quello attuale,
     * anche se nel frattempo è stato disattivato.
     *
     * @return Collection<int, Project>
     */
    private function assignableProjects(User $user, ?Tag $tag): Collection
    {
        $projects = ProjectPermissions::visibleProjectList($user);

        return $tag?->project === null || $projects->contains($tag->project) ? $projects : $projects->concat([$tag->project]);
    }

    private function visible(User $user, int $id): Ticket
    {
        /** @var Ticket */
        return ProjectPermissions::visibleTickets($user)->whereKey($id)->with('project')->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
