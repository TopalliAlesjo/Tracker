<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Http\Controllers\Auth\TwoFactorController;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\Audit;
use App\Support\LocalTime;
use App\Support\Roles;
use App\Support\Ui\RoleGuide;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Creazione e modifica di un utente su una sola pagina: dati, tipo
 * (interno/cliente) e, per i clienti, progetti con le loro limitazioni.
 */
#[Layout('layouts.app')]
final class UserEditor extends Component
{
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $role = '';

    public bool $allProjects = false;

    public bool $isActive = true;

    /** Password scelta a mano; vuota = generata. */
    public string $password = '';

    /**
     * Come consegnare l'accesso a un nuovo utente:
     * invite = email con link per scegliere la password; show = password generata
     * mostrata qui; manual = password scritta qui. Con show/manual va cambiata al primo accesso.
     */
    public string $delivery = 'invite';

    /** Utente da cui copiare gli accessi ai progetti. */
    public string $copyFrom = '';

    /**
     * Accesso ai progetti, per id progetto. role: '' = ruolo dell'utente.
     *
     * @var array<int|string, array{enabled: bool, role: string, private: bool, own: bool, version: int|string|null}>
     */
    public array $access = [];

    /** Password generata, mostrata una sola volta. */
    #[Locked]
    public ?string $plainPassword = null;

    /** Utente appena creato qui: al posto del modulo si mostrano le credenziali. */
    #[Locked]
    public bool $justCreated = false;

    /** L'utente non ha modificato a mano il nome utente: lo si propone dal nome. */
    public bool $usernameTouched = false;

    /** Ricerca tra i progetti, quando sono tanti. */
    public string $projectSearch = '';

    /** Conferma (o avviso) dell'ultima azione, mostrata una volta. */
    public string $notice = '';

    public string $noticeKind = 'success';

    /**
     * Ruolo scelto per ciascun tipo, così passare da un tipo all'altro e
     * tornare indietro non lo cambia.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $roleByType = [];

    /** Vale per ogni richiesta, anche quelle che cambiano solo un campo. */
    public function boot(): void
    {
        $this->authorize('users.manage');
    }

    public function hydrate(): void
    {
        $this->notice = '';
        $this->noticeKind = 'success';
    }

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            abort_unless(self::canManage($user), 403);
            $this->userId = $user->id;
            $this->name = $user->name;
            $this->username = $user->username;
            $this->email = $user->email;
            $this->role = $user->role;
            $this->allProjects = $user->all_projects;
            $this->isActive = $user->is_active;
            $this->usernameTouched = true;
        } else {
            $this->applyType(request()->query('type') === 'internal' ? 'internal' : 'client');
        }

        if (is_string($warning = session('user-warning'))) {
            $this->warn($warning);
        }

        $this->loadAccess($user?->exists ? $user : null);
    }

    /**
     * Copia progetti e limitazioni da un altro utente (es. un collega dello stesso cliente).
     */
    public function copyAccess(): void
    {
        $this->authorize('users.manage');
        $source = User::query()->find((int) $this->copyFrom);

        if ($source === null) {
            return;
        }

        $this->loadAccess($source);
        $this->allProjects = $source->all_projects;
        $this->copyFrom = '';
        $this->notice = __('Accessi copiati da :name: controllali e salva.', ['name' => $source->name]);
    }

    public function applyType(string $type): void
    {
        $preset = config("tracker.users.types.$type");

        if (! is_array($preset)) {
            return;
        }

        $current = $this->allProjects ? 'internal' : 'client';
        if ($this->role !== '') {
            if ($current === $type) {
                return;
            }
            $this->roleByType[$current] = $this->role;
        }

        $this->role = $this->roleByType[$type] ?? (string) $preset['role'];
        $this->allProjects = (bool) $preset['all_projects'];
    }

    public function updatedName(): void
    {
        if ($this->userId === null && ! $this->usernameTouched) {
            $this->username = Str::of($this->name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.')->limit(50, '')->toString();
        }
    }

    public function updatedUsername(): void
    {
        $this->usernameTouched = true;
    }

    /** Righe incomplete: progetti creati dopo l'apertura della pagina. */
    public function updatedAccess(): void
    {
        $this->access = array_map(self::accessRow(...), $this->access);
    }

    public function save(): void
    {
        $this->authorize('users.manage');
        // Un secondo clic su «Crea utente» non deve nascondere la password generata.
        if ($this->justCreated) {
            return;
        }

        $this->plainPassword = null;
        $creating = $this->userId === null;

        // Una password scritta e poi abbandonata per un'altra scelta non vale.
        if ($creating && $this->delivery !== 'manual') {
            $this->password = '';
        }

        // Solo progetti ancora esistenti, con tutti i valori.
        $this->access = array_intersect_key(array_map(self::accessRow(...), $this->access), Project::query()->pluck('id', 'id')->all());

        foreach (['name', 'username', 'email'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $this->validate([
            // Come nel profilo personale: un utente già presente può non avere il nome reale.
            'name' => [$creating ? 'required' : 'nullable', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[\pL\pN_.\-]*[\pL\pN_]$/u', Rule::unique('users', 'username')->ignore($this->userId)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->userId)],
            'role' => ['required', Rule::in(self::grantableRoles())],
            'password' => [$creating && $this->delivery === 'manual' ? 'required' : 'nullable', 'string', 'min:12', 'max:255'],
            'delivery' => ['required', Rule::in(['invite', 'show', 'manual'])],
            'access.*.role' => ['nullable', Rule::in(['', ...self::grantableRoles()])],
        ], [
            'role.in' => __('Non puoi assegnare un ruolo con più permessi del tuo.'),
            'access.*.role.in' => __('Non puoi assegnare un ruolo con più permessi del tuo.'),
            'username.regex' => __('Solo lettere, numeri, punto, trattino e underscore; deve finire con una lettera o un numero.'),
        ], [
            'name' => __('nome'), 'username' => __('nome utente'), 'email' => 'email', 'role' => __('ruolo'), 'password' => 'password',
        ]);

        $this->guardSelfLockout();
        $versions = $this->validatedVersions();

        $plain = $creating && $this->delivery === 'show' ? self::generatePassword() : null;
        // Con l'invito la password iniziale è casuale e nessuno la conosce: l'utente la sceglie dal link.
        $initial = $creating && $this->delivery === 'invite' ? Str::password(40) : null;

        $before = $creating ? null : User::query()->with('projects')->findOrFail($this->userId);
        if ($before !== null) {
            abort_unless(self::canManage($before), 403);
        }
        $passwordTyped = ! $creating && $this->password !== '';

        $user = DB::transaction(function () use ($plain, $initial, $versions): User {
            $user = $this->userId === null ? new User : User::query()->findOrFail($this->userId);
            $this->guardLastAdministrator($user);

            $user->fill([
                'name' => $this->name,
                'username' => $this->username,
                'email' => $this->email,
                'role' => $this->role,
                'all_projects' => $this->allProjects,
                'is_active' => $this->isActive,
            ]);

            if ($this->password !== '' || $plain !== null || $initial !== null) {
                $user->password = $this->password !== '' ? $this->password : (string) ($plain ?? $initial);
                $user->legacy_password = null;
                // Password scelta o vista dall'amministratore: l'utente la cambierà al primo accesso.
                $user->must_change_password = $initial === null;
            }

            $user->save();

            // Per gli interni l'elenco dei progetti non serve: lo si svuota.
            $sync = [];
            if (! $this->allProjects) {
                foreach ($this->access as $projectId => $row) {
                    if ($row['enabled']) {
                        $sync[(int) $projectId] = [
                            'role' => $row['role'] !== '' ? $row['role'] : null,
                            'can_view_private_notes' => $row['private'],
                            'only_own_tickets' => $row['own'],
                            'version_id' => $versions[(int) $projectId] ?? null,
                        ];
                    }
                }
            }
            $user->projects()->sync($sync);

            return $user;
        });

        $this->password = '';
        $this->audit($before, $user);

        if ($passwordTyped) {
            Audit::log('user.password_reset', $user);
            $user->revokeAccess(session()->getId());
        }

        // Da qui l'utente esiste: un errore dell'email non deve far ripetere la creazione.
        $this->userId = $user->id;
        $this->justCreated = $creating;
        $invited = $initial !== null && $user->is_active && $this->deliverInvite($user);

        // Con una password generata si resta qui per mostrarla; poi «Fatto» porta alla scheda.
        if ($plain !== null) {
            $this->plainPassword = $plain;

            return;
        }

        if ($initial !== null && ! $invited) {
            session()->flash('user-warning', $user->is_active
                ? __('Utente creato, ma l\'email di invito non è partita: controlla la posta in Stato, poi rimandala da «Come entra».')
                : __('Utente creato ma disattivato: l\'invito non è partito. Quando lo riattivi, mandalo da «Come entra».'));
        } else {
            session()->flash('status', match (true) {
                $invited => __('Utente creato: gli abbiamo mandato l\'invito a :email per scegliere la password.', ['email' => $user->email]),
                $creating => __('Utente creato. Al primo accesso dovrà cambiare la password.'),
                default => __('Modifiche salvate.'),
            });
        }

        $this->redirectRoute('admin.users.edit', ['user' => $user->id]);
    }

    public function resetPassword(): void
    {
        $user = $this->target();
        $plain = self::generatePassword();
        $user->password = $plain;
        $user->legacy_password = null;
        $user->must_change_password = true;
        $user->save();
        Audit::log('user.password_reset', $user);
        $user->revokeAccess(session()->getId());

        $this->plainPassword = $plain;
    }

    /** Utente che ha perso il telefono: la verifica in due passaggi va riattivata. */
    public function resetTwoFactor(): void
    {
        $user = $this->target();
        TwoFactorController::reset($user);
        Audit::log('user.two_factor_reset', $user);
        $this->notice = __('Verifica in due passaggi azzerata: l\'utente potrà riattivarla dal suo account.');
    }

    /**
     * Manda all'utente un'email per scegliere una nuova password (al posto di
     * generarla). Resta sulla pagina: le modifiche non salvate non si perdono.
     */
    public function sendInvite(): void
    {
        $user = $this->target();

        if (! $user->is_active) {
            $this->warn(__('L\'utente è disattivato: riattivalo e salva, poi manda il link.'));
        } elseif (self::placeholderEmail($user->email)) {
            $this->warn(__('L\'indirizzo :email è un segnaposto: scrivi quello vero e salva, poi manda il link.', ['email' => $user->email]));
        } elseif ($this->deliverInvite($user)) {
            $this->notice = __('Email inviata a :email.', ['email' => $user->email]);
        } else {
            $this->warn(__('L\'email non è partita: controlla la configurazione della posta e riprova.'));
        }
    }

    public function dismissPassword(): void
    {
        $this->plainPassword = null;

        if ($this->justCreated) {
            $this->redirectRoute('admin.users.edit', ['user' => $this->userId]);
        }
    }

    public function render(): View
    {
        $user = $this->userId === null ? null : User::query()->findOrFail($this->userId);
        $projects = Project::query()->with(['versions', 'parent:id,name'])->orderByDesc('is_active')->orderBy('name')->get();
        $needle = mb_strtolower(trim($this->projectSearch));
        $access = $projects->mapWithKeys(fn (Project $p): array => [$p->id => self::accessRow($this->access[$p->id] ?? [])])->all();
        $grantable = self::grantableRoles();

        return view('livewire.admin.user-editor', [
            'user' => $user,
            'isSelf' => $user !== null && $user->id === Auth::id(),
            'lastLogin' => $user?->last_login_at === null ? null : LocalTime::format($user->last_login_at),
            'copyCandidates' => User::query()->where('all_projects', false)->whereKeyNot($this->userId ?? 0)->whereHas('projects')->orderBy('name')->get(['id', 'name', 'username']),
            'projects' => $projects,
            'shownProjects' => $needle === '' ? $projects : $projects->filter(fn (Project $p): bool => str_contains(mb_strtolower($p->name.' '.$p->code), $needle)),
            'rows' => $access,
            'roles' => array_map(fn (string $key): array => [
                'key' => $key, 'label' => ucfirst(Roles::label($key)), 'description' => RoleGuide::describe($key), 'allowed' => in_array($key, $grantable, true),
            ], Roles::ordered()),
            'permissions' => RoleGuide::table($this->role),
            'seesEverything' => $this->allProjects || Roles::allows($this->role, '*'),
            'enabledCount' => count(array_filter($access, fn (array $row): bool => $row['enabled'])),
            'summary' => $this->summary($projects, $access),
        ])->title($user === null ? __('Nuovo utente') : $user->name);
    }

    /**
     * Il riepilogo in parole di quello che si sta per salvare.
     *
     * @param  Collection<int, Project>  $projects
     * @param  array<int, array{enabled: bool, role: string, private: bool, own: bool, version: int|null}>  $access
     * @return array{sentence: string, projects: list<array{name: string, limits: string}>, warnings: list<string>}
     */
    private function summary(Collection $projects, array $access): array
    {
        $everything = $this->allProjects || Roles::allows($this->role, '*');
        $chosen = $projects->filter(fn (Project $p): bool => $access[$p->id]['enabled']);
        $visible = $chosen->where('is_active', true);
        $names = array_values(array_map(strval(...), $visible->pluck('name')->all()));

        $who = (trim($this->name) !== '' ? trim($this->name) : __('Questo utente'))
            .' ('.($this->allProjects ? __('interno') : __('cliente')).', '.Roles::label($this->role).')';
        $sees = match (true) {
            $everything => __('vedrà tutti i progetti'),
            count($names) === 0 => __('non vedrà alcun progetto'),
            count($names) === 1 => __('vedrà 1 progetto, :name,', ['name' => $names[0]]),
            default => __('vedrà :count progetti (:names)', ['count' => count($names), 'names' => RoleGuide::join($names, 3)]),
        };
        $sentence = $who.' '.$sees.($everything || $names !== [] ? ' '.__('e potrà :abilities', ['abilities' => RoleGuide::abilities($this->role)]) : '').'.';

        $warnings = [];
        if (! $this->isActive) {
            $warnings[] = __('È disattivato: non può entrare finché non lo riattivi.');
        }
        if (! $everything && $names === []) {
            $warnings[] = __('Scegli almeno un progetto, altrimenti dopo l\'accesso troverà tutto vuoto.');
        }
        if (! $this->allProjects && $everything) {
            $warnings[] = __('Con questo ruolo vede comunque tutti i progetti, anche se è un cliente.');
        }
        if ($this->allProjects && $chosen->isNotEmpty()) {
            $warnings[] = __('Salvando come interno, i progetti scelti uno per uno e i loro limiti vengono tolti.');
        }

        $lines = [];
        foreach ($everything ? [] : $visible as $project) {
            $row = $access[$project->id];
            $version = $row['version'] === null ? null : $project->versions->firstWhere('id', $row['version']);
            $lines[] = ['name' => $project->name, 'limits' => implode(' · ', array_filter([
                $row['role'] !== '' ? Roles::label($row['role']) : Roles::label($this->role),
                $row['own'] ? __('solo le sue anomalie') : __('tutte le anomalie'),
                $version !== null ? __('solo versione :version', ['version' => $version->name]) : null,
                $row['private'] || Roles::allows($row['role'] !== '' ? $row['role'] : $this->role, 'notes.private') ? __('vede le note private') : null,
            ]))];
        }

        return ['sentence' => $sentence, 'projects' => $lines, 'warnings' => $warnings];
    }

    private function loadAccess(?User $user): void
    {
        $assigned = $user?->projects()->get()->keyBy('id') ?? collect();

        foreach (Project::query()->pluck('id') as $projectId) {
            $pivot = $assigned->get($projectId)?->pivot;

            // Non assegnato: valori proposti per i clienti, pronti quando lo si accende.
            // Spegnere e riaccendere un progetto non deve toccare i limiti già scelti.
            $this->access[$projectId] = $pivot === null ? self::accessRow([
                'private' => (bool) config('tracker.users.types.client.can_view_private_notes', false),
                'own' => (bool) config('tracker.users.types.client.only_own_tickets', false),
            ]) : self::accessRow([
                'enabled' => true,
                'role' => (string) $pivot->role,
                'private' => $pivot->can_view_private_notes,
                'own' => $pivot->only_own_tickets,
                'version' => $pivot->version_id,
            ]);
        }
    }

    /**
     * Riga di accesso completa e con i tipi giusti, qualunque cosa arrivi dal modulo.
     *
     * @return array{enabled: bool, role: string, private: bool, own: bool, version: int|null}
     */
    private static function accessRow(mixed $row): array
    {
        $row = is_array($row) ? $row : [];
        $version = $row['version'] ?? null;

        return [
            'enabled' => (bool) ($row['enabled'] ?? false),
            'role' => is_string($row['role'] ?? null) ? $row['role'] : '',
            'private' => (bool) ($row['private'] ?? false),
            'own' => (bool) ($row['own'] ?? false),
            'version' => is_numeric($version) ? (int) $version : null,
        ];
    }

    /** L'utente aperto, se chi è collegato può gestirlo. */
    private function target(): User
    {
        $user = User::query()->findOrFail($this->userId);
        abort_unless(self::canManage($user), 403);

        return $user;
    }

    /** Chi gestisce gli utenti non tocca chi ha più permessi di lui. */
    private static function canManage(User $user): bool
    {
        return $user->id === Auth::id() || RoleGuide::within($user->role, (string) Auth::user()?->role);
    }

    /**
     * @return list<string>
     */
    private static function grantableRoles(): array
    {
        return array_values(array_filter(Roles::keys(), static fn (string $role): bool => RoleGuide::within($role, (string) Auth::user()?->role)));
    }

    private function deliverInvite(User $user): bool
    {
        try {
            $user->notify(new ResetPasswordNotification(Password::broker('invites')->createToken($user), invite: true));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        Audit::log('user.invited', $user, ['email' => $user->email]);

        return true;
    }

    /** Indirizzi inventati dall'import del vecchio tracker per chi non ne aveva uno. */
    private static function placeholderEmail(string $email): bool
    {
        return str_ends_with(mb_strtolower($email), '.invalid');
    }

    private function warn(string $message): void
    {
        $this->notice = $message;
        $this->noticeKind = 'warning';
    }

    private function audit(?User $before, User $after): void
    {
        if ($before === null) {
            Audit::log('user.created', $after, ['username' => $after->username, 'role' => $after->role, 'all_projects' => $after->all_projects]);
        } else {
            $changed = array_keys(array_diff_assoc(
                array_map('strval', $after->only(['name', 'username', 'email', 'role', 'all_projects'])),
                array_map('strval', $before->only(['name', 'username', 'email', 'role', 'all_projects'])),
            ));
            if ($changed !== []) {
                Audit::log('user.updated', $after, ['campi' => implode(', ', $changed)]);
            }
            if ($before->is_active !== $after->is_active) {
                Audit::log($after->is_active ? 'user.activated' : 'user.deactivated', $after);
            }
        }

        $old = $before === null ? [] : self::accessSnapshot($before->projects);
        $new = self::accessSnapshot($after->projects()->get());

        if ($old != $new) {
            Audit::log('user.access_changed', $after, ['prima' => $old, 'dopo' => $new]);
        }
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return array<string, array<string, mixed>>
     */
    private static function accessSnapshot(Collection $projects): array
    {
        $snapshot = [];

        foreach ($projects as $project) {
            /** @var ProjectAccess $pivot */
            $pivot = $project->getRelation('pivot');
            $snapshot[$project->name] = array_filter([
                'ruolo' => $pivot->role,
                'note private' => $pivot->can_view_private_notes ?: null,
                'solo suoi' => $pivot->only_own_tickets ?: null,
                'versione' => $pivot->version_id,
            ]);
        }

        return $snapshot;
    }

    /**
     * Versioni scelte, solo se appartengono al progetto.
     *
     * @return array<int, int>
     */
    private function validatedVersions(): array
    {
        $versions = [];

        foreach ($this->access as $projectId => $row) {
            if (! $row['enabled'] || $row['version'] === null) {
                continue;
            }

            $valid = DB::table('project_versions')->where('project_id', (int) $projectId)->where('id', (int) $row['version'])->exists();

            if (! $valid) {
                throw ValidationException::withMessages(["access.$projectId.version" => __('Versione non valida per questo progetto.')]);
            }

            $versions[(int) $projectId] = (int) $row['version'];
        }

        return $versions;
    }

    /**
     * Un amministratore non può togliersi da solo l'accesso a questa pagina.
     */
    private function guardSelfLockout(): void
    {
        if ($this->userId === null || $this->userId !== Auth::id()) {
            return;
        }

        if (! $this->isActive) {
            throw ValidationException::withMessages(['isActive' => __('Non puoi disattivare la tua utenza.')]);
        }

        if (! Roles::allows($this->role, 'users.manage')) {
            throw ValidationException::withMessages(['role' => __('Con questo ruolo perderesti l\'accesso alla gestione utenti.')]);
        }
    }

    /**
     * Deve restare almeno un amministratore attivo, altrimenti nessuno potrebbe
     * più gestire Tracker.
     */
    private function guardLastAdministrator(User $user): void
    {
        if (! $user->exists || ! $user->is_active || ! Roles::allows($user->role, '*')
            || ($this->isActive && Roles::allows($this->role, '*'))) {
            return;
        }

        $full = array_values(array_filter(Roles::keys(), static fn (string $role): bool => Roles::allows($role, '*')));
        $others = User::query()->whereKeyNot($user->id)->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereIn('role', $full))->lockForUpdate()->count();

        if ($others === 0) {
            throw ValidationException::withMessages(['role' => __('È l\'ultimo amministratore attivo: prima rendi amministratore un altro utente.')]);
        }
    }

    private static function generatePassword(): string
    {
        return Str::password((int) config('tracker.users.generated_password_length', 16), symbols: false);
    }
}
