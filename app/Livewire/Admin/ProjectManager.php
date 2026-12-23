<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\StatusType;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\ProjectVersion;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Audit;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Tickets\IssueFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Progetti: elenco, oppure un progetto aperto con le sue schede (generale,
 * categorie, versioni, campi, persone).
 */
#[Layout('layouts.app')]
#[Title('Progetti')]
final class ProjectManager extends Component
{
    public const TABS = ['general' => 'Generale', 'categories' => 'Categorie', 'versions' => 'Versioni', 'fields' => 'Campi', 'people' => 'Persone'];

    /** Stato di una versione, ricavato da is_released e is_obsolete. */
    public const VERSION_STATES = [
        'work' => ['In lavorazione', 'is-info'],
        'released' => ['Rilasciata', 'is-ok'],
        'obsolete' => ['Obsoleta', ''],
    ];

    /** Che cosa è aperto: '' elenco, 'new' modulo vuoto, altrimenti l'id del progetto. */
    #[Locked]
    #[Url(as: 'project', except: '')]
    public string $open = '';

    #[Url(except: 'general')]
    public string $tab = 'general';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    /** Progetto appena creato: si propongono i passi successivi. */
    #[Locked]
    public bool $justCreated = false;

    public string $name = '';

    public string $description = '';

    /** Codice per gli identificativi leggibili (PRJ-120); '' = nessuno. */
    public string $code = '';

    public bool $isActive = true;

    /** Progetto padre (sottoprogetti del vecchio tracker); '' = nessuno. */
    public string $parentId = '';

    /** 10 sviluppo, 30 rilascio, 50 stabile, 70 obsoleto. */
    public int $status = 10;

    /** view_state del vecchio tracker: 10 pubblico, 50 privato. */
    public int $viewState = 10;

    public bool $inheritCategories = true;

    public string $newVersion = '';

    public string $newVersionDate = '';

    public string $newVersionDescription = '';

    /** Versione in modifica nella sua riga, con i campi del modulo. */
    #[Locked]
    public ?int $editingVersionId = null;

    public string $versionName = '';

    public string $versionDate = '';

    public string $versionDescription = '';

    public string $versionState = 'work';

    public string $newCategory = '';

    /** Categoria che si sta rinominando nella sua riga. */
    #[Locked]
    public ?int $editingCategoryId = null;

    public string $categoryName = '';

    /** Campo personalizzato da collegare (id) o ''. */
    public string $newCustomField = '';

    /** Conferma dell'ultima azione, mostrata una volta. */
    public string $notice = '';

    /** Vale per ogni richiesta: aprire un progetto o un modulo richiede il permesso. */
    public function boot(): void
    {
        $this->authorize('projects.manage');
    }

    public function hydrate(): void
    {
        $this->notice = '';
    }

    public function mount(): void
    {
        if ($this->open === '' || $this->open === 'new') {
            return;
        }

        // Collegamento a un progetto che non c'è più: si torna all'elenco.
        if (ctype_digit($this->open) && Project::query()->whereKey((int) $this->open)->exists()) {
            $this->edit((int) $this->open);
        } else {
            $this->open = '';
        }
    }

    public function create(): void
    {
        $this->cancel();
        $this->open = 'new';
    }

    public function edit(int $projectId): void
    {
        $project = Project::query()->findOrFail($projectId);
        $tab = $this->tab;
        $this->cancel();
        $this->tab = $tab;
        $this->open = (string) $project->id;
        $this->editingId = $project->id;
        $this->name = $project->name;
        $this->description = (string) $project->description;
        $this->code = (string) $project->code;
        $this->isActive = $project->is_active;
        $this->parentId = $project->parent_id !== null ? (string) $project->parent_id : '';
        $this->status = $project->status;
        $this->viewState = $project->is_private ? 50 : 10;
        $this->inheritCategories = $project->inherit_global_categories;
    }

    public function cancel(): void
    {
        $this->resetValidation();
        $this->resetExcept('search');
    }

    public function showTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'general';
        $this->resetValidation();
        $this->editingCategoryId = null;
        $this->editingVersionId = null;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->description = trim($this->description);
        $this->code = strtoupper(trim($this->code));

        $this->validate([
            'code' => ['nullable', 'regex:/^[A-Z][A-Z0-9]{1,9}$/', Rule::unique('projects', 'code')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:128', Rule::unique('projects', 'name')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'viewState' => ['required', Rule::in([10, 50])],
            'parentId' => ['nullable', Rule::exists('projects', 'id')],
        ], ['code.regex' => __('Il codice va da 2 a 10 lettere maiuscole o cifre e inizia con una lettera.')], ['name' => __('nome'), 'description' => __('descrizione'), 'parentId' => __('sottoprogetto di'), 'code' => __('codice'), 'viewState' => __('visibilità')]);

        // Un progetto non può stare sotto sé stesso o sotto un suo discendente.
        $parent = $this->parentId !== '' ? (int) $this->parentId : null;
        if ($parent !== null && $this->editingId !== null && in_array($parent, [$this->editingId, ...IssueFilter::descendants($this->editingId)], true)) {
            $this->addError('parentId', __('Un progetto non può essere sottoprogetto di sé stesso.'));

            return;
        }

        $created = $this->editingId === null;
        $project = $created ? new Project : $this->project();
        $project->fill([
            'name' => $this->name, 'description' => $this->description !== '' ? $this->description : null, 'is_active' => $this->isActive,
            'code' => $this->code !== '' ? $this->code : null,
            'parent_id' => $parent, 'status' => $this->status, 'is_private' => $this->viewState === 50, 'inherit_global_categories' => $this->inheritCategories,
        ])->save();

        Audit::log($created ? 'project.created' : 'project.updated', $project, ['nome' => $project->name, 'attivo' => $project->is_active]);

        $this->editingId = $project->id;
        $this->open = (string) $project->id;
        $this->justCreated = $created;
        $this->notice = $created ? __('Progetto «:name» creato.', ['name' => $project->name]) : __('Progetto salvato.');
        if ($created) {
            $this->tab = 'general';
        }
        // La conferma è in cima, il pulsante in fondo.
        $this->js('window.scrollTo({ top: 0 })');
    }

    public function dismissSteps(): void
    {
        $this->justCreated = false;
    }

    public function addVersion(): void
    {
        $project = $this->project();
        $this->newVersion = trim($this->newVersion);
        $this->newVersionDescription = trim($this->newVersionDescription);

        $this->validate([
            'newVersion' => ['required', 'string', 'max:64', Rule::unique('project_versions', 'name')->where('project_id', $project->id)],
            'newVersionDate' => ['nullable', 'date_format:Y-m-d'],
            'newVersionDescription' => ['nullable', 'string', 'max:2000'],
        ], ['newVersionDate.date_format' => __('Scrivi una data valida.')], ['newVersion' => __('versione'), 'newVersionDate' => __('data'), 'newVersionDescription' => 'descrizione']);

        $version = ProjectVersion::query()->create([
            'project_id' => $project->id, 'name' => $this->newVersion,
            'released_at' => $this->newVersionDate !== '' ? $this->newVersionDate : null,
            'description' => $this->newVersionDescription !== '' ? $this->newVersionDescription : null,
        ]);
        Audit::log('version.created', $version, ['progetto' => $project->name, 'versione' => $version->name]);
        $this->reset('newVersion', 'newVersionDate', 'newVersionDescription');
        $this->notice = __('Versione «:name» aggiunta.', ['name' => $version->name]);
    }

    public function editVersion(int $versionId): void
    {
        $version = $this->version($versionId);
        $this->resetValidation();
        $this->editingVersionId = $version->id;
        $this->versionName = $version->name;
        $this->versionDate = (string) $version->released_at?->format('Y-m-d');
        $this->versionDescription = (string) $version->description;
        $this->versionState = self::versionState($version);
    }

    public function cancelVersion(): void
    {
        $this->resetValidation();
        $this->reset('editingVersionId', 'versionName', 'versionDate', 'versionDescription', 'versionState');
    }

    public function saveVersion(): void
    {
        $version = $this->version((int) $this->editingVersionId);
        $this->versionName = trim($this->versionName);
        $this->versionDescription = trim($this->versionDescription);

        $this->validate([
            'versionName' => ['required', 'string', 'max:64', Rule::unique('project_versions', 'name')->where('project_id', $version->project_id)->ignore($version->id)],
            'versionDate' => ['nullable', 'date_format:Y-m-d'],
            'versionDescription' => ['nullable', 'string', 'max:2000'],
            'versionState' => ['required', Rule::in(array_keys(self::VERSION_STATES))],
        ], ['versionDate.date_format' => __('Scrivi una data valida.')], ['versionName' => __('nome'), 'versionDate' => __('data'), 'versionDescription' => __('descrizione'), 'versionState' => __('stato')]);

        $this->updateVersion($version, [
            'name' => $this->versionName,
            'released_at' => $this->versionDate !== '' ? $this->versionDate : null,
            'description' => $this->versionDescription !== '' ? $this->versionDescription : null,
            // Obsoleta non dice se era stata rilasciata: quel dato resta com'era.
            'is_released' => $this->versionState === 'obsolete' ? $version->is_released : $this->versionState === 'released',
            'is_obsolete' => $this->versionState === 'obsolete',
        ]);
        $this->cancelVersion();
        $this->notice = __('Versione «:name» salvata.', ['name' => $version->name]);
    }

    public function toggleReleased(int $versionId): void
    {
        $version = $this->version($versionId);
        $this->updateVersion($version, ['is_released' => ! $version->is_released]);
    }

    /** «Obsoleta» di manage_proj_ver_edit_page.php: fuori da segnalazione, roadmap e changelog. */
    public function toggleObsolete(int $versionId): void
    {
        $version = $this->version($versionId);
        $this->updateVersion($version, ['is_obsolete' => ! $version->is_obsolete]);
    }

    public function deleteVersion(int $versionId): void
    {
        $this->resetErrorBag('newVersion');
        $version = $this->version($versionId);
        // Eliminandola, i clienti limitati a questa versione vedrebbero tutte le
        // anomalie del progetto (nullOnDelete): prima vanno spostati a mano.
        $limited = User::query()->whereHas('projects', fn ($q) => $q->where('projects.id', $version->project_id)->where('project_user.version_id', $version->id))
            ->orderBy('name')->pluck('username');
        if ($limited->isNotEmpty()) {
            $this->addError('newVersion', __('La versione «:version» limita l\'accesso di :users: cambia prima la loro versione dalla scheda utente.', [
                'version' => $version->name, 'users' => $limited->implode(', '),
            ]));

            return;
        }
        Audit::log('version.deleted', $version, ['progetto' => $this->project()->name, 'versione' => $version->name]);
        $version->delete();
        $this->cancelVersion();
        $this->notice = __('Versione «:name» eliminata.', ['name' => $version->name]);
    }

    public function addCategory(): void
    {
        $project = $this->project();
        $this->newCategory = trim($this->newCategory);

        $this->validate([
            'newCategory' => ['required', 'string', 'max:128', Rule::unique('categories', 'name')->where('project_id', $project->id)],
        ], attributes: ['newCategory' => __('categoria')]);

        $category = Category::query()->create(['project_id' => $project->id, 'name' => $this->newCategory]);
        Audit::log('category.created', $category, ['progetto' => $project->name, 'categoria' => $category->name]);
        $this->newCategory = '';
        $this->notice = __('Categoria «:name» aggiunta.', ['name' => $category->name]);
    }

    public function editCategory(int $categoryId): void
    {
        $category = $this->category($categoryId);
        $this->resetValidation();
        $this->editingCategoryId = $category->id;
        $this->categoryName = $category->name;
    }

    public function cancelCategory(): void
    {
        $this->resetValidation();
        $this->reset('editingCategoryId', 'categoryName');
    }

    public function renameCategory(): void
    {
        $category = $this->category((int) $this->editingCategoryId);
        $this->categoryName = trim($this->categoryName);

        $this->validate([
            'categoryName' => ['required', 'string', 'max:128', Rule::unique('categories', 'name')->where('project_id', $category->project_id)->ignore($category->id)],
        ], attributes: ['categoryName' => __('categoria')]);

        $before = $category->name;
        if ($before !== $this->categoryName) {
            $category->update(['name' => $this->categoryName]);
            Audit::log('category.updated', $category, ['progetto' => $this->project()->name, 'prima' => $before, 'dopo' => $category->name]);
        }
        $this->cancelCategory();
        $this->notice = __('Categoria «:name» salvata.', ['name' => $category->name]);
    }

    public function deleteCategory(int $categoryId): void
    {
        // Le anomalie della categoria restano, senza categoria (nullOnDelete).
        $category = $this->category($categoryId);
        Audit::log('category.deleted', $category, ['progetto' => $this->project()->name, 'categoria' => $category->name]);
        $category->delete();
        $this->cancelCategory();
        $this->notice = __('Categoria «:name» eliminata.', ['name' => $category->name]);
    }

    /** manage_proj_custom_field_add_existing.php */
    public function linkCustomField(): void
    {
        $project = $this->project();
        $field = CustomField::query()->find((int) $this->newCustomField);
        if ($field === null) {
            $this->addError('newCustomField', __('Scegli un campo da collegare.'));

            return;
        }
        $this->resetErrorBag('newCustomField');
        $next = (int) $project->customFields()->max('custom_field_project.sequence') + 10;
        $project->customFields()->syncWithoutDetaching([$field->id => ['sequence' => $next]]);
        ProjectPermissions::flush();
        Audit::log('project.updated', $project, ['nome' => $project->name, 'campo collegato' => $field->name]);
        $this->newCustomField = '';
        $this->notice = __('Campo «:name» collegato.', ['name' => $field->name]);
    }

    /** manage_proj_custom_field_remove.php: i valori già salvati restano nel database. */
    public function unlinkCustomField(int $fieldId): void
    {
        $project = $this->project();
        $field = $project->customFields()->findOrFail($fieldId);
        $project->customFields()->detach($field->id);
        ProjectPermissions::flush();
        Audit::log('project.updated', $project, ['nome' => $project->name, 'campo scollegato' => $field->name]);
        $this->notice = __('Campo «:name» scollegato.', ['name' => $field->name]);
    }

    /** manage_proj_custom_field_update.php: ordine dei campi nel progetto. */
    public function setCustomFieldSequence(int $fieldId, int $sequence): void
    {
        $this->project()->customFields()->updateExistingPivot($fieldId, ['sequence' => max(0, min($sequence, 65535))]);
        ProjectPermissions::flush();
    }

    /** Sposta un campo di un posto: -1 su, 1 giù. */
    public function moveCustomField(int $fieldId, int $direction): void
    {
        $project = $this->project();
        $ids = array_values(array_map(intval(...), $project->customFields()->pluck('custom_fields.id')->all()));
        $from = array_search($fieldId, $ids, true);
        $to = $from === false ? -1 : $from + ($direction < 0 ? -1 : 1);

        if ($from === false || ! isset($ids[$to])) {
            return;
        }

        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        DB::transaction(function () use ($project, $ids): void {
            foreach ($ids as $i => $id) {
                $project->customFields()->updateExistingPivot($id, ['sequence' => ($i + 1) * 10]);
            }
        });
        ProjectPermissions::flush();
    }

    public function render(): View
    {
        if ($this->editingId !== null) {
            return $this->detail($this->project());
        }

        return $this->open === 'new'
            ? view('livewire.admin.project-manager', ['screen' => 'new', 'parents' => Project::query()->orderBy('name')->get(['id', 'name'])])
            : view('livewire.admin.project-manager', ['screen' => 'list', 'total' => Project::query()->count(), 'rows' => $this->tree()]);
    }

    public static function versionState(ProjectVersion $version): string
    {
        return match (true) {
            $version->is_obsolete => 'obsolete',
            $version->is_released => 'released',
            default => 'work',
        };
    }

    private function detail(Project $project): View
    {
        $rank = array_flip(array_keys(self::VERSION_STATES));
        $versions = $project->versions()->getQuery()->select('project_versions.*')
            ->selectSub(Ticket::query()->toBase()->selectRaw('count(*)')->where(fn ($q) => $q
                ->whereColumn('tickets.version_id', 'project_versions.id')
                ->orWhereColumn('tickets.target_version_id', 'project_versions.id')
                ->orWhereColumn('tickets.fixed_in_version_id', 'project_versions.id')), 'tickets_total')
            ->get()
            ->sort(fn (ProjectVersion $a, ProjectVersion $b): int => $rank[self::versionState($a)] <=> $rank[self::versionState($b)] ?: strnatcasecmp($b->name, $a->name))
            ->values();
        $linked = $project->customFields()->get();
        $categories = $project->categories()->get();
        $members = $project->members()->orderBy('name')->get();
        $versionNames = $versions->pluck('name', 'id');

        return view('livewire.admin.project-manager', [
            'screen' => 'detail',
            'project' => $project,
            'active' => array_key_exists($this->tab, self::TABS) ? $this->tab : 'general',
            'tabCounts' => ['categories' => $categories->count(), 'versions' => $versions->count(), 'fields' => $linked->count(), 'people' => $members->count()],
            'openTickets' => $this->openTickets()[$project->id] ?? 0,
            'parents' => Project::query()->whereNotIn('id', [$project->id, ...IssueFilter::descendants($project->id)])->orderBy('name')->get(['id', 'name']),
            'versions' => $versions,
            'categories' => $categories,
            'categoryTickets' => Ticket::query()->toBase()->where('project_id', $project->id)->whereNotNull('category_id')
                ->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id')->map(fn (mixed $n): int => (int) $n)->all(),
            'globalCategories' => $project->inherit_global_categories ? Category::query()->whereNull('project_id')->orderBy('name')->pluck('name')->all() : [],
            'linkedFields' => $linked,
            'availableFields' => CustomField::query()->whereNotIn('id', $linked->pluck('id'))->orderBy('name')->get(['id', 'name']),
            'members' => $members->map(fn (User $user): array => $this->member($user, $versionNames))->all(),
            'internals' => User::query()->where('is_active', true)->whereNotIn('id', $members->pluck('id'))
                ->where(fn (Builder $q) => $q->where('all_projects', true)->orWhereIn('role', self::fullRoles()))
                ->orderBy('name')->get(['id', 'name', 'username', 'role']),
        ]);
    }

    /**
     * Elenco ad albero: i progetti attivi prima, ognuno seguito dai suoi
     * sottoprogetti. Con una ricerca restano solo quelli che corrispondono.
     *
     * @return list<array{project: Project, depth: int, open: int}>
     */
    private function tree(): array
    {
        $projects = Project::query()->with('parent:id,name')->withCount(['versions', 'members'])->orderByDesc('is_active')->orderBy('name')->get();
        $open = $this->openTickets();
        $needle = mb_strtolower(trim($this->search));

        if ($needle !== '') {
            return array_values($projects
                ->filter(fn (Project $p): bool => str_contains(mb_strtolower($p->name.' '.$p->code.' '.$p->description), $needle))
                ->map(fn (Project $p): array => ['project' => $p, 'depth' => 0, 'open' => $open[$p->id] ?? 0])->all());
        }

        $rows = [];
        $seen = [];
        $walk = function (Project $project, int $depth) use (&$walk, &$rows, &$seen, $projects, $open): void {
            if (isset($seen[$project->id])) {
                return;
            }
            $seen[$project->id] = true;
            $rows[] = ['project' => $project, 'depth' => $depth, 'open' => $open[$project->id] ?? 0];
            foreach ($projects->where('parent_id', $project->id) as $child) {
                $walk($child, $depth + 1);
            }
        };

        foreach ($projects->whereNull('parent_id') as $root) {
            $walk($root, 0);
        }
        // Gerarchie circolari importate: nessun progetto deve sparire dall'elenco.
        foreach ($projects as $project) {
            $walk($project, 0);
        }

        return $rows;
    }

    /**
     * Anomalie ancora aperte, per progetto.
     *
     * @return array<int, int>
     */
    private function openTickets(): array
    {
        return DB::table('tickets')->join('statuses', 'statuses.id', '=', 'tickets.status_id')->where('statuses.type', StatusType::Open->value)
            ->selectRaw('tickets.project_id, count(*) as total')->groupBy('tickets.project_id')->pluck('total', 'project_id')
            ->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * Utente assegnato al progetto, con il ruolo che ha qui e i suoi limiti.
     *
     * @param  Collection<int, string>  $versionNames
     * @return array{user: User, role: string, sees: string, private: bool}
     */
    private function member(User $user, Collection $versionNames): array
    {
        /** @var ProjectAccess $access */
        $access = $user->getRelation('pivot');
        $role = $access->role ?? $user->role;
        $version = $access->version_id !== null ? $versionNames->get($access->version_id) : null;
        $free = $user->all_projects || in_array($user->role, self::fullRoles(), true);

        return [
            'user' => $user,
            'role' => ucfirst(Roles::label($role)),
            'sees' => $free ? __('Tutte le anomalie') : ($access->only_own_tickets ? __('Solo le sue anomalie') : __('Tutte le anomalie')).($version !== null ? ', '.__('solo versione :version', ['version' => $version]) : ''),
            'private' => $access->can_view_private_notes || Roles::allows($role, 'notes.private'),
        ];
    }

    /**
     * Ruoli che vedono sempre tutto.
     *
     * @return list<string>
     */
    private static function fullRoles(): array
    {
        return array_values(array_filter(Roles::keys(), static fn (string $role): bool => Roles::allows($role, '*')));
    }

    /** Il progetto aperto; senza, l'azione non ha senso (404). */
    private function project(): Project
    {
        return Project::query()->findOrFail((int) $this->editingId);
    }

    private function version(int $versionId): ProjectVersion
    {
        return ProjectVersion::query()->where('project_id', $this->project()->id)->findOrFail($versionId);
    }

    private function category(int $categoryId): Category
    {
        return Category::query()->where('project_id', $this->project()->id)->findOrFail($categoryId);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function updateVersion(ProjectVersion $version, array $values): void
    {
        $before = $version->name;
        $version->fill($values);
        $changed = $version->isDirty();
        $version->save();

        if ($changed) {
            Audit::log('version.updated', $version, array_filter([
                'progetto' => $this->project()->name, 'versione' => $version->name,
                'prima' => $before !== $version->name ? $before : null, 'stato' => self::VERSION_STATES[self::versionState($version)][0],
            ]));
        }
    }
}
