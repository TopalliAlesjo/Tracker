<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\Columns;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\IssueList;
use App\Support\Ui\CurrentProject;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * view_all_bug_page.php, view_all_set.php, query_store_page.php,
 * manage_filter_page.php e permalink_page.php del vecchio tracker.
 */
final class TicketListController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);

        // Clic sull'intestazione di una colonna: cambia l'ordinamento del filtro.
        if ($request->filled('sort_add')) {
            $temporary = $request->boolean('temporary');
            $filter = IssueFilter::addSort($temporary ? $this->temporaryFilter($request) : IssueFilter::current($user), (string) $request->query('sort_add'));

            if ($temporary) {
                return redirect()->route('tickets.index', ['filter' => self::encode($filter)]);
            }
            IssueFilter::saveCurrent($user, $filter);

            return redirect()->route('tickets.index');
        }

        $temporary = $request->query('temporary') === 'y' || $request->filled('filter');
        $filter = $temporary ? $this->temporaryFilter($request) : IssueFilter::current($user);

        $list = IssueList::build($user, $filter, max(1, $request->integer('page_number', 1)));
        $projectId = CurrentProject::id($user);

        return view('tickets.index', [
            'title' => __('Visualizza anomalie'),
            'pageId' => 'view-issues-page',
            'filter' => $filter,
            'temporary' => $temporary ? self::encode($filter) : null,
            'list' => $list,
            'columns' => Columns::for($user, 'view'),
            'savedFilters' => SavedFilter::availableTo($user, $projectId)->get(),
            'sourceFilterId' => $request->integer('source_query_id', -1),
            'options' => IssueList::filterOptions($user),
            'canCreateFilters' => CurrentProject::can($user, 'filters.create'),
            'canPrint' => CurrentProject::can($user, 'tickets.print'),
            'canPermalink' => CurrentProject::can($user, 'filters.create'),
            'canSummary' => CurrentProject::can($user, 'summary.view'),
            'autoRefresh' => AccountController::prefs($user)['refresh_delay'],
        ]);
    }

    /**
     * view_all_set.php: applica il filtro del modulo (type=1), la ricerca veloce
     * (type=2), un filtro salvato (type=3), rende permanente un filtro
     * temporaneo (type=4) o torna al filtro predefinito (type=0).
     */
    public function apply(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $type = $request->integer('type', 1);

        $filter = match ($type) {
            0 => IssueFilter::defaults(),
            2 => IssueFilter::normalize(['search' => $request->string('search')->toString()], IssueFilter::current($user)),
            3 => $this->loadSaved($user, $request->integer('source_query_id')),
            4 => $this->temporaryFilter($request),
            default => $this->fromForm($request),
        };

        if ($filter === null) {
            return redirect()->route('tickets.index');
        }

        if ($type === 0) {
            IssueFilter::resetCurrent($user);

            return redirect()->route('tickets.index');
        }

        IssueFilter::saveCurrent($user, $filter);

        return redirect()->route('tickets.index', $type === 3 ? ['source_query_id' => $request->integer('source_query_id')] : []);
    }

    /** query_store_page.php */
    public function saveForm(Request $request): View
    {
        $user = $this->user($request);
        abort_unless(CurrentProject::can($user, 'filters.create'), 403);

        $filter = $request->filled('filter') ? $this->temporaryFilter($request) : IssueFilter::current($user);
        $existing = SavedFilter::availableTo($user, CurrentProject::id($user))->get()
            ->filter(fn (SavedFilter $saved): bool => IssueFilter::normalize($saved->criteria) == $filter);

        return view('tickets.filters.save', [
            'title' => __('Memorizza filtro corrente'),
            'temporary' => $request->filled('filter') ? self::encode($filter) : null,
            'existing' => $existing,
            'canShare' => CurrentProject::can($user, 'filters.share'),
            'allProjects' => CurrentProject::id($user) === null,
        ]);
    }

    /** query_store.php */
    public function save(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(CurrentProject::can($user, 'filters.create'), 403);

        $data = $request->validate([
            'query_name' => ['required', 'string', 'max:64', Rule::unique('saved_filters', 'name')->where('user_id', $user->id)],
        ], [
            'query_name.unique' => __('Esiste un altro filtro con questo nome.  Inserisci un nome differente.'),
            'query_name.max' => __('Non puoi memorizzare un nome di filtro più lungo di 64 caratteri. Per favore, dai un nome più corto al filtro.'),
            'query_name.required' => __('Si è verificato un errore durante la memorizzazione del filtro'),
        ]);

        $filter = $request->filled('filter') ? $this->temporaryFilter($request) : IssueFilter::current($user);

        $saved = SavedFilter::query()->create([
            'user_id' => $user->id,
            'project_id' => $request->boolean('all_projects') ? null : CurrentProject::id($user),
            'name' => $data['query_name'],
            'criteria' => IssueFilter::forStorage($filter),
            'is_public' => $request->boolean('is_public') && CurrentProject::can($user, 'filters.share'),
        ]);

        IssueFilter::saveCurrent($user, $filter);

        return redirect()->route('tickets.index', ['source_query_id' => $saved->id]);
    }

    /** manage_filter_page.php */
    public function manage(Request $request): View
    {
        $user = $this->user($request);
        $projects = ProjectPermissions::visibleProjectList($user)->pluck('name', 'id');

        return view('tickets.filters.index', [
            'title' => __('Gestione filtri'),
            // I propri e quelli pubblici, solo dei progetti che l'utente vede.
            'filters' => SavedFilter::query()
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('is_public', true))
                ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $projects->keys()))
                ->with('user')->orderBy('name')->get(),
            'projects' => $projects,
            'user' => $user,
        ]);
    }

    public function destroyFilter(Request $request, SavedFilter $filter): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(self::canDelete($user, $filter), 403);
        $name = $filter->name;
        $filter->delete();

        return redirect()->route('tickets.filters.index')->with('status', __('Filtro «:name» cancellato.', ['name' => $name]));
    }

    /**
     * I propri filtri; quelli pubblici degli altri solo con filters.share e
     * solo se riguardano tutti i progetti o un progetto che l'utente vede.
     */
    public static function canDelete(User $user, SavedFilter $filter): bool
    {
        if ($filter->user_id === $user->id) {
            return true;
        }
        if (! $filter->is_public || ! $user->hasPermission('filters.share')) {
            return false;
        }

        return $filter->project_id === null
            || ProjectPermissions::visibleProjectList($user)->contains('id', $filter->project_id);
    }

    /** permalink_page.php */
    public function permalink(Request $request): View
    {
        $user = $this->user($request);
        abort_unless(CurrentProject::can($user, 'filters.create'), 403);
        $filter = $request->filled('filter') ? $this->temporaryFilter($request) : IssueFilter::current($user);

        return view('tickets.filters.permalink', [
            'title' => __('Crea link permanente'),
            'url' => route('tickets.index', ['filter' => self::encode($filter)]),
        ]);
    }

    /**
     * Filtro passato nell'indirizzo: «filter» (codificato, per i link permanenti
     * e la paginazione) oppure i singoli campi con temporary=y (i riquadri della
     * mia vista e del sommario).
     *
     * @return array<string, mixed>
     */
    private function temporaryFilter(Request $request): array
    {
        if ($request->filled('filter')) {
            $decoded = json_decode((string) base64_decode(strtr((string) $request->input('filter'), '-_', '+/'), true), true);

            return IssueFilter::normalize(is_array($decoded) ? $decoded : []);
        }

        return IssueFilter::normalize($request->except(['temporary', 'page_number', 'sort_add', '_token']));
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    public static function encode(array $filter): string
    {
        // Solo i campi diversi dal predefinito, così l'indirizzo resta corto.
        $defaults = IssueFilter::defaults();
        $diff = array_filter($filter, fn ($value, $key) => ! array_key_exists($key, $defaults) || $defaults[$key] !== $value, ARRAY_FILTER_USE_BOTH);

        return rtrim(strtr(base64_encode((string) json_encode($diff)), '+/', '-_'), '=');
    }

    /**
     * @return array<string, mixed>
     */
    private function fromForm(Request $request): array
    {
        $input = $request->except(['_token', 'type', 'view_type', 'filter_submit']);
        // Le caselle non spuntate non arrivano: valgono «no».
        foreach (['filter_by_date', 'filter_by_last_updated_date'] as $box) {
            $input[$box] = $request->input($box) === 'on' || $request->boolean($box);
        }
        $input['sticky'] = $request->input('sticky') === 'on' || $request->input('sticky') === '1';

        return IssueFilter::normalize($input);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadSaved(User $user, int $id): ?array
    {
        $saved = SavedFilter::availableTo($user, CurrentProject::id($user))->whereKey($id)->first();

        return $saved === null ? null : IssueFilter::normalize($saved->criteria);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
