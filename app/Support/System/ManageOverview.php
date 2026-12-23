<?php

declare(strict_types=1);

namespace App\Support\System;

use App\Enums\StatusType;
use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Status;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Mcp\McpSettings;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use App\Support\Tickets\IssueFilter;
use App\Support\Ui\Appearance;
use Illuminate\Database\Eloquent\Builder;

/**
 * Contenuto di Gestisci → Panoramica per un utente: cosa sistemare, numeri,
 * sezioni e primi passi. Mostra solo ciò che l'utente può aprire.
 */
final class ManageOverview
{
    /** @var list<string>|null */
    private ?array $workflowWarnings = null;

    public function __construct(private readonly User $user, private readonly StatusSetRepository $statuses) {}

    /**
     * Problemi veri, ciascuno con il collegamento alla soluzione.
     *
     * @return list<array{level: 'error'|'warning', title: string, text: string, url: string, action: string}>
     */
    public function todo(): array
    {
        $items = [];

        if ($this->can('system.view')) {
            foreach (HealthChecks::problems() as $check) {
                $toWebhooks = $check['key'] === 'webhooks' && $this->can('webhooks.manage');
                $items[] = [
                    'level' => $check['state'] === 'error' ? 'error' : 'warning', 'title' => $check['label'], 'text' => $check['detail'],
                    'url' => $toWebhooks ? route('admin.webhooks') : route('admin.system').'#'.$check['key'],
                    'action' => $toWebhooks ? __('Apri i webhook') : __('Come risolvere'),
                ];
            }
        }

        if ($this->can('statuses.manage') && ($warnings = $this->workflowWarnings()) !== []) {
            $items[] = ['level' => 'warning', 'title' => __('Workflow da controllare'), 'text' => self::listed($warnings, ' ', 2), 'url' => route('admin.statuses'), 'action' => __('Apri il workflow')];
        }

        if ($this->can('projects.manage')) {
            $names = $this->projectsWithoutCategories()->orderBy('name')->pluck('name')->all();
            if ($names !== []) {
                $items[] = ['level' => 'warning', 'title' => count($names) === 1 ? __('Un progetto è senza categorie') : __(':count progetti sono senza categorie', ['count' => count($names)]),
                    'text' => self::listed(array_map(fn ($name): string => "«{$name}»", $names)).__(': chi segnala non può indicare di cosa si tratta.'), 'url' => route('admin.projects'), 'action' => __('Aggiungi categorie')];
            }
        }

        if ($this->can('users.manage')) {
            // Chi può tutto vede ogni progetto anche senza averne di assegnati.
            $everywhere = array_values(array_filter(Roles::keys(), fn (string $role): bool => Roles::allows($role, '*')));
            $names = User::query()->where('is_active', true)->where('all_projects', false)->whereNotIn('role', $everywhere)->whereDoesntHave('projects')->orderBy('username')->pluck('username')->all();
            if ($names !== []) {
                $items[] = ['level' => 'warning', 'title' => count($names) === 1 ? __('Un utente non vede nessun progetto') : __(':count utenti non vedono nessun progetto', ['count' => count($names)]),
                    'text' => self::listed($names).(count($names) === 1 ? __(': entra in Tracker ma non trova nessuna anomalia.') : __(': entrano in Tracker ma non trovano nessuna anomalia.')), 'url' => route('admin.users'), 'action' => __('Assegna i progetti')];
            }
        }

        if ($this->can('custom_fields.manage')) {
            $names = CustomField::query()->whereDoesntHave('projects')->orderBy('name')->pluck('name')->all();
            if ($names !== []) {
                $items[] = ['level' => 'warning', 'title' => count($names) === 1 ? __('Un campo personalizzato non è usato') : __(':count campi personalizzati non sono usati', ['count' => count($names)]),
                    'text' => self::listed(array_map(fn ($name): string => "«{$name}»", $names)).__(': senza un progetto collegato non compare in nessuna anomalia.'), 'url' => route('admin.custom-fields'), 'action' => __('Collega ai progetti')];
            }
        }

        return $items;
    }

    /**
     * @return list<array{icon: string, value: int, label: string, url: string|null}>
     */
    public function numbers(): array
    {
        $open = Status::query()->where('type', StatusType::Open)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        // Lo stesso filtro per il numero e per l'elenco che si apre: coincidono sempre.
        $filter = ['project_id' => [0], 'status' => $open];
        $unassigned = $filter + ['handler_id' => [IssueFilter::NONE]];
        $numbers = [
            ['icon' => 'fa-bug', 'value' => IssueFilter::query($this->user, $filter)->count(), 'label' => __('Anomalie aperte'), 'url' => route('tickets.index', ['temporary' => 'y'] + $filter)],
            ['icon' => 'fa-user-times', 'value' => IssueFilter::query($this->user, $unassigned)->count(), 'label' => __('Aperte e non assegnate'), 'url' => route('tickets.index', ['temporary' => 'y'] + $unassigned)],
        ];

        $numbers[] = $this->can('projects.manage')
            ? ['icon' => 'fa-folder-open-o', 'value' => Project::query()->where('is_active', true)->count(), 'label' => __('Progetti attivi'), 'url' => route('admin.projects')]
            : ['icon' => 'fa-folder-open-o', 'value' => ProjectPermissions::visibleProjectList($this->user)->count(), 'label' => __('Progetti che vedi'), 'url' => null];

        if ($this->can('users.manage')) {
            $numbers[] = ['icon' => 'fa-users', 'value' => User::query()->where('is_active', true)->count(), 'label' => __('Utenti attivi'), 'url' => route('admin.users')];
        }

        return $numbers;
    }

    /**
     * Sezioni che l'utente può aprire: a cosa servono e come sono messe ora.
     *
     * @return list<array{icon: string, title: string, text: string, now: string, url: string, action: string}>
     */
    public function sections(): array
    {
        $sections = [
            ['users.manage', 'admin.users', 'fa-users', __('Utenti'), __('Chi può entrare, con quale ruolo e in quali progetti.'), fn (): string => self::count(User::query()->where('is_active', true)->count(), 'attivo', 'attivi'), __('Gestisci gli utenti')],
            ['projects.manage', 'admin.projects', 'fa-folder-open-o', __('Progetti'), __('Dove si raccolgono le anomalie, con categorie e versioni.'), fn (): string => self::count(Project::query()->where('is_active', true)->count(), 'attivo', 'attivi'), __('Gestisci i progetti')],
            ['statuses.manage', 'admin.statuses', 'fa-random', __('Stati e workflow'), __('Le tappe di un\'anomalia e chi può farla avanzare.'), fn (): string => self::count(Status::query()->where('is_active', true)->count(), 'stato', 'stati'), __('Modifica il workflow')],
            ['custom_fields.manage', 'admin.custom-fields', 'fa-list-ul', __('Campi personalizzati'), __('Informazioni in più da chiedere a chi segnala o risolve.'), fn (): string => self::count(CustomField::query()->count(), 'campo', 'campi'), __('Gestisci i campi')],
            ['tags.manage', 'manage.tags', 'fa-tags', __('Etichette'), __('Parole chiave per raggruppare e ritrovare le anomalie.'), fn (): string => self::count(ManagedTags::query($this->user)->count(), 'etichetta', 'etichette'), __('Gestisci le etichette')],
            ['webhooks.manage', 'admin.webhooks', 'fa-plug', __('Webhook'), __('Avvisi automatici su Slack, Teams o altri programmi.'), fn (): string => self::count(Webhook::query()->where('is_active', true)->count(), 'attivo', 'attivi'), __('Gestisci i webhook')],
            ['mcp.manage', 'admin.mcp', 'fa-magic', __('AI e MCP'), __('Assistenti AI che leggono e aggiornano le anomalie per conto di un utente.'), fn (): string => McpSettings::enabled() ? __('acceso') : __('spento'), __('Apri le impostazioni AI')],
            ['config.set', 'admin.settings', 'fa-sliders', __('Impostazioni'), __('Indirizzo, lingua, fuso orario e server di posta.'), fn (): string => (string) preg_replace('#^https?://#', '', (string) config('app.url')), __('Apri le impostazioni')],
            ['config.set', 'manage.appearance', 'fa-paint-brush', __('Aspetto'), __('I colori di Tracker, uguali per tutti gli utenti.'), fn (): string => __(Appearance::PALETTE_LABELS[Appearance::palette()] ?? ''), __('Cambia i colori')],
            ['system.view', 'admin.system', 'fa-heartbeat', __('Stato del sistema'), __('Controlla che email, coda e attività programmate funzionino.'), fn (): string => '', __('Controlla lo stato')],
            ['audit.view', 'admin.audit', 'fa-history', __('Registro attività'), __('Chi ha cambiato cosa nell\'amministrazione, e quando.'), fn (): string => ($last = AuditEntry::query()->latest('id')->first()) !== null ? __('ultima :when', ['when' => (string) $last->created_at?->diffForHumans()]) : __('vuoto'), __('Apri il registro')],
        ];

        $allowed = [];
        foreach ($sections as [$permission, $route, $icon, $title, $text, $now, $action]) {
            if ($this->can($permission) || ($route === 'manage.tags' && $this->can('manage.view'))) {
                $allowed[] = ['icon' => $icon, 'title' => $title, 'text' => $text, 'now' => $now(), 'url' => route($route), 'action' => $action];
            }
        }

        return $allowed;
    }

    /**
     * Primi passi con spunta automatica; vuoto quando sono tutti fatti.
     *
     * @return list<array{title: string, text: string, done: bool, url: string, action: string}>
     */
    public function guide(): array
    {
        $steps = [];
        if ($this->can('projects.manage')) {
            $hasProject = Project::query()->where('is_active', true)->exists();
            $steps[] = ['title' => __('Crea un progetto'), 'text' => __('È il contenitore delle anomalie: un prodotto, un cliente, un servizio.'), 'done' => $hasProject, 'url' => route('admin.projects'), 'action' => __('Crea il progetto')];
            $steps[] = ['title' => __('Aggiungi le categorie'), 'text' => __('Dicono di cosa parla l\'anomalia, per esempio «Fatture» o «Accesso».'), 'done' => $hasProject && ! $this->projectsWithoutCategories()->exists(), 'url' => route('admin.projects'), 'action' => __('Aggiungi categorie')];
        }
        if ($this->can('users.manage')) {
            $steps[] = ['title' => __('Invita le persone'), 'text' => __('Crea un utente per ogni collega o cliente e scegli cosa può fare.'), 'done' => User::query()->where('is_active', true)->count() > 1, 'url' => route('admin.users.create'), 'action' => __('Invita una persona')];
        }
        if ($this->can('statuses.manage')) {
            $steps[] = ['title' => __('Controlla il workflow'), 'text' => __('Ogni stato deve essere raggiungibile e avere una via d\'uscita.'), 'done' => $this->workflowWarnings() === [], 'url' => route('admin.statuses'), 'action' => __('Apri il workflow')];
        }

        return array_all($steps, fn (array $step): bool => $step['done']) ? [] : $steps;
    }

    private function can(string $permission): bool
    {
        return $this->user->hasPermission($permission);
    }

    /** @return list<string> */
    private function workflowWarnings(): array
    {
        return $this->workflowWarnings ??= StatusSetRules::warnings($this->statuses->load());
    }

    /**
     * Progetti attivi in cui chi segnala non trova nessuna categoria.
     *
     * @return Builder<Project>
     */
    private function projectsWithoutCategories(): Builder
    {
        $query = Project::query()->where('is_active', true)->whereDoesntHave('categories');

        return Category::query()->whereNull('project_id')->exists() ? $query->where('inherit_global_categories', false) : $query;
    }

    /**
     * @param  array<int, string>  $items
     */
    private static function listed(array $items, string $glue = ', ', int $max = 3): string
    {
        $more = count($items) - $max;

        return implode($glue, array_slice($items, 0, $max)).($more > 0 ? ' '.__('(e altri :count)', ['count' => $more]) : '');
    }

    private static function count(int $number, string $one, string $many): string
    {
        return $number.' '.($number === 1 ? __($one) : __($many));
    }
}
