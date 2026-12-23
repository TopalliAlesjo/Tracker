<?php

declare(strict_types=1);

namespace App\Livewire\Install;

use App\Livewire\Concerns\EditsStatusSet;
use App\Livewire\Concerns\EditsSystemSettings;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use App\Support\Import\LegacyImport;
use App\Support\Import\LegacySource;
use App\Support\Import\LegacyStatusRows;
use App\Support\Install\Installation;
use App\Support\Locales;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use App\Support\System\SystemSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Installazione guidata. Nulla viene salvato (a parte lo schema del database)
 * fino all'ultimo passo, che ricontrolla tutto.
 *
 * Chi arriva dal vecchio tracker ha un passo in più: l'import, eseguito dallo scheduler
 * (App\Support\Import\LegacyImport), dopo il quale Tracker si apre.
 *
 * @phpstan-import-type Analysis from LegacySource
 * @phpstan-import-type SourceConfig from LegacyImport
 * @phpstan-import-type State from LegacyImport
 */
#[Layout('layouts.guest')]
#[Title('Installazione')]
final class Installer extends Component
{
    use EditsStatusSet;
    use EditsSystemSettings;

    public const STEPS = [
        'requirements' => 'Server', 'site' => 'Indirizzo', 'admin' => 'Amministratore',
        'mail' => 'Email', 'data' => 'Dati', 'statuses' => 'Stati',
    ];

    /** Uno dei passi di STEPS, oppure «import» */
    #[Locked]
    public string $step = 'requirements';

    #[Locked]
    public bool $databaseReady = false;

    public string $token = '';

    public string $username = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Dopo il passo amministratore la password resta solo come hash: il testo
     * in chiaro non viaggia più nello stato del componente.
     */
    #[Locked]
    public string $passwordHash = '';

    /** new | legacy */
    public string $origin = 'new';

    public string $projectName = '';

    public string $categories = '';

    public string $legacyHost = '';

    public string $legacyPort = '3306';

    public string $legacyDatabase = 'bugtracker';

    public string $legacyUsername = '';

    public string $legacyPassword = '';

    /** Password del vecchio tracker già scritta, cifrata. */
    #[Locked]
    public string $legacySecret = '';

    public string $legacyFiles = '';

    /** @var Analysis|null Contenuto del vecchio tracker; null finché i dati non sono verificati. */
    #[Locked]
    public ?array $analysis = null;

    /** @var array<int|string, string> numero dello stato del vecchio tracker → uid della riga */
    public array $statusMap = [];

    public string $preset = '';

    /** Origine per cui sono stati preparati gli stati: cambiandola si riparte dai predefiniti. */
    #[Locked]
    public string $rowsFor = 'new';

    /** Gli stati proposti si scrivono nella lingua scelta, che si salva solo alla fine. */
    public function booted(): void
    {
        config(['tracker.general.locale' => Locales::valid($this->language) ?? Locales::default()]);
    }

    public function mount(Installation $installation, StatusSetRepository $repository): void
    {
        $this->abortIfInstalled($installation);

        $this->preset = (string) config('tracker.statuses.default_preset');
        $this->fillSystemSettings();
        $this->language = app()->getLocale();
        $this->booted();
        $this->rows = $repository->fromPreset($this->preset);
        $this->categories = __('Generale');
        // APP_URL predefinito: meglio l'indirizzo con cui si sta installando.
        if (in_array(parse_url($this->siteUrl, PHP_URL_HOST), [null, false, 'localhost', '127.0.0.1'], true)) {
            $this->siteUrl = url('/');
        }
        $this->mailMode = SystemSettings::envSendsMail() ? 'env' : 'none';
        $this->mailFromName = (string) config('app.name');
        $this->legacyHost = (string) config('database.connections.legacy.host');

        $state = $this->importState();
        if ($state !== null) {
            $this->step = 'import';
            if ($state['source'] !== null && $this->canManageImport()) {
                $this->legacyHost = $state['source']['host'];
                $this->legacyPort = (string) $state['source']['port'];
                $this->legacyDatabase = $state['source']['database'];
                $this->legacyUsername = $state['source']['username'];
                $this->legacySecret = $state['source']['password'];
                $this->legacyFiles = (string) $state['source']['files'];
            }
        }
    }

    public function prepareDatabase(Installation $installation): void
    {
        $this->abortIfInstalled($installation);
        abort_if($this->step === 'import', 404);
        $this->resetErrorBag();
        $this->checkToken();

        $failed = array_filter($installation->requirements(), static fn (array $check): bool => ! $check['ok']);

        if ($failed !== []) {
            throw ValidationException::withMessages(['requirements' => __('Risolvi i requisiti mancanti e riprova.')]);
        }

        try {
            Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['requirements' => __('Preparazione del database non riuscita. Dettagli nel log dell\'applicazione.')]);
        }

        $this->databaseReady = true;
        $this->step = 'site';
    }

    public function confirmSite(Installation $installation): void
    {
        $this->guardStep($installation);
        $this->validateSite();
        $this->step = 'admin';
    }

    public function confirmAdmin(Installation $installation): void
    {
        $this->guardStep($installation);
        $this->trimAdminFields();
        $this->validate($this->adminRules());

        if ($this->password !== '') {
            $this->passwordHash = Hash::make($this->password);
        }

        $this->reset('password', 'password_confirmation');
        if ($this->mailFromAddress === '') {
            $this->mailFromAddress = $this->email;
        }
        $this->step = 'mail';
    }

    public function testMail(Installation $installation): void
    {
        $this->guardStep($installation);
        $this->validate(['email' => $this->adminRules()['email']]);
        $this->sendTestMail($this->email);
    }

    public function confirmMail(Installation $installation): void
    {
        $this->guardStep($installation);
        $this->connectMail($this->validateMail());
        $this->step = 'data';
    }

    /** Cambiati i dati di collegamento, il riepilogo di prima non vale più. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'legacy')) {
            $this->analysis = null;
        }
    }

    /**
     * La prima volta con il vecchio tracker mostra che cosa ha trovato; la seconda prosegue.
     */
    public function confirmData(Installation $installation): void
    {
        $this->guardStep($installation);
        $this->validateData();

        if ($this->origin === 'legacy' && $this->analysis === null) {
            $this->analyse();

            return;
        }
        if ($this->rowsFor !== $this->origin) {
            $this->preset = (string) config('tracker.statuses.default_preset');
            $this->prepareRows();
        }

        $this->step = 'statuses';
    }

    public function back(): void
    {
        $steps = array_keys(self::STEPS);
        $position = array_search($this->step, $steps, true);
        if ($position !== false && $position > 1) {
            $this->step = $steps[$position - 1];
            $this->resetErrorBag();
        }
    }

    public function loadPreset(StatusSetRepository $repository): void
    {
        if (array_key_exists($this->preset, $repository->presets())) {
            $this->prepareRows();
            $this->resetErrorBag();
        }
    }

    public function install(Installation $installation, StatusSetRepository $repository): void
    {
        $this->abortIfInstalled($installation);

        if (! $this->databaseReady || $this->step === 'import') {
            $this->step = $this->step === 'import' ? 'import' : 'requirements';

            return;
        }

        $this->resetErrorBag();
        $this->checkToken();

        // Ogni passo si ricontrolla: i valori arrivano dal browser.
        $site = $this->at('site', fn (): array => $this->validateSite());
        $admin = $this->at('admin', function (): array {
            $this->trimAdminFields();
            $admin = $this->validate($this->adminRules());
            if ($this->passwordHash === '') {
                throw ValidationException::withMessages(['password' => __('Inserisci la password.')]);
            }

            return $admin;
        });
        $mail = $this->at('mail', fn (): array => $this->validateMail());
        $this->at('data', function (): void {
            $this->validateData();
            if ($this->origin === 'legacy' && $this->analysis === null) {
                throw ValidationException::withMessages(['legacy' => __('Verifica il collegamento al vecchio tracker.')]);
            }
        });

        StatusSetRules::validate($this->rows);
        $statusMap = $this->origin === 'legacy' ? $this->validatedStatusMap() : [];

        $user = DB::transaction(function () use ($site, $admin, $mail, $statusMap, $installation, $repository): User {
            if (User::query()->exists()) {
                throw ValidationException::withMessages(['install' => __('L\'applicazione risulta già installata.')]);
            }

            $user = User::query()->create([
                'username' => $admin['username'],
                'name' => $admin['name'],
                'email' => $admin['email'],
                'password' => $this->passwordHash,
                'role' => (string) config('tracker.general.install_role', 'administrator'),
                'all_projects' => true,
            ]);

            $repository->save($this->rows, null);
            SystemSettings::saveSite($site['siteUrl'], $site['timezone'], $site['language']);
            SystemSettings::saveMail($mail);

            if ($this->origin === 'legacy') {
                LegacyImport::request($this->sourceConfig(), $statusMap, $user->id);
            } else {
                $this->createProject();
                $installation->markComplete();
            }

            return $user;
        });

        // Il servizio «worker» è partito prima che ci fossero queste impostazioni.
        Artisan::call('queue:restart');
        Auth::login($user);
        session()->regenerate();

        if ($this->origin === 'legacy') {
            $this->legacySecret = '';
            $this->step = 'import';

            return;
        }

        session()->flash('status', __('Installazione completata: puoi già segnalare la prima anomalia. Il resto si cambia da Gestisci.'));
        $this->redirectRoute('home');
    }

    /** Dopo un errore: riprova con i dati corretti. */
    public function retryImport(): void
    {
        $state = $this->manageableImport();
        $this->validateLegacy();
        if ($this->legacyPassword === '' && $this->legacySecret === '') {
            $this->legacySecret = $state['source']['password'] ?? '';
        }
        $this->analyse();
        $known = array_map(intval(...), array_keys($state['status_map']));
        $new = array_diff(array_column($this->analysis['statuses'] ?? [], 'number'), $known);
        if ($new !== []) {
            throw ValidationException::withMessages(['legacy' => __('Questo database usa stati che prima non c\'erano (:list): è quello giusto?', ['list' => implode(', ', $new)])]);
        }
        LegacyImport::request($this->sourceConfig(), $state['status_map'], $state['admin_id']);
    }

    public function skipImport(): void
    {
        $this->manageableImport();
        LegacyImport::skip();
        session()->flash('status', __('Installazione completata senza finire l\'import.'));
        $this->redirectRoute('home');
    }

    public function render(Installation $installation, StatusSetRepository $repository): View
    {
        $import = $this->step === 'import' ? $this->importState() : null;

        return view('livewire.install.installer', [
            ...($this->step === 'statuses' ? $this->editorViewData() : []),
            ...$this->systemSettingsViewData(),
            'requirements' => $this->step === 'requirements' ? $installation->requirementGroups() : [],
            'advice' => in_array($this->step, ['requirements', 'import'], true) ? $installation->advice() : [],
            'needsToken' => $this->expectedToken() !== '',
            'presets' => $repository->presets(),
            'import' => $import,
            'importStale' => $import !== null && LegacyImport::isStale($import),
            'canManageImport' => $import !== null && $this->canManageImport(),
        ]);
    }

    /**
     * Esegue il controllo di un passo; se fallisce riporta l'utente lì.
     *
     * @template T
     *
     * @param  callable(): T  $check
     * @return T
     */
    private function at(string $step, callable $check): mixed
    {
        try {
            return $check();
        } catch (ValidationException $e) {
            $this->step = $step;

            throw $e;
        }
    }

    private function guardStep(Installation $installation): void
    {
        $this->abortIfInstalled($installation);
        abort_unless($this->databaseReady && $this->step !== 'import', 404);
        $this->checkToken();
        $this->resetErrorBag();
    }

    private function validateData(): void
    {
        $this->projectName = trim($this->projectName);
        $this->validate(['origin' => ['required', Rule::in(['new', 'legacy'])]]);

        if ($this->origin === 'legacy') {
            $this->validateLegacy();

            return;
        }
        $this->validate([
            'projectName' => ['required', 'string', 'max:128'],
            'categories' => ['required', 'string', 'max:2000'],
        ], [], ['projectName' => __('nome del progetto'), 'categories' => __('categorie')]);
        if ($this->categoryNames() === []) {
            throw ValidationException::withMessages(['categories' => __('Scrivi almeno una categoria.')]);
        }
    }

    private function validateLegacy(): void
    {
        foreach (['legacyHost', 'legacyPort', 'legacyDatabase', 'legacyUsername', 'legacyFiles'] as $field) {
            $this->{$field} = trim($this->{$field});
        }
        $this->validate([
            'legacyHost' => ['required', 'string', 'max:191', 'regex:/^[A-Za-z0-9.:_-]+$/'],
            'legacyPort' => ['required', 'integer', 'between:1,65535'],
            'legacyDatabase' => ['required', 'string', 'max:255', 'regex:/^[^;]+$/'],
            'legacyUsername' => ['required', 'string', 'max:191'],
            'legacyPassword' => ['nullable', 'string', 'max:500'],
            'legacyFiles' => ['nullable', 'string', 'max:500', function (string $attribute, string $value, callable $fail): void {
                if (! is_dir($value) || ! is_readable($value)) {
                    $fail(__('Tracker non riesce a leggere questa cartella: deve essere un percorso del server su cui gira Tracker.'));
                }
            }],
        ], [], ['legacyHost' => 'server', 'legacyPort' => __('porta'), 'legacyDatabase' => 'database', 'legacyUsername' => __('nome utente'), 'legacyPassword' => 'password', 'legacyFiles' => __('cartella degli allegati')]);
    }

    private function analyse(): void
    {
        if ($this->legacyPassword !== '') {
            $this->legacySecret = Crypt::encryptString($this->legacyPassword);
            $this->reset('legacyPassword');
        }

        $config = [
            'host' => $this->legacyHost, 'port' => (int) $this->legacyPort, 'database' => $this->legacyDatabase,
            'username' => $this->legacyUsername, 'password' => $this->legacySecret === '' ? '' : Crypt::decryptString($this->legacySecret),
        ];
        try {
            $this->analysis = LegacySource::analyse(LegacySource::connect($config), $this->legacyFiles === '' ? null : $this->legacyFiles);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['legacy' => __('Vecchio tracker non raggiungibile: :error', ['error' => Str::limit($e->getMessage(), 300)])]);
        } finally {
            DB::purge('legacy');
        }

        if ($this->step === 'data') {
            $this->preset = app(LegacyStatusRows::class)->suggestPreset($this->analysis['statuses']);
            $this->prepareRows();
        }
    }

    private function prepareRows(): void
    {
        $statuses = $this->origin === 'legacy' ? ($this->analysis['statuses'] ?? []) : [];
        $this->rows = app(LegacyStatusRows::class)->rows($this->preset, $statuses);
        $this->rowsFor = $this->origin;
        $this->selected = '';

        $uids = array_column(array_filter($this->rows, fn (array $row): bool => $row['legacy_id'] !== null), 'uid', 'legacy_id');
        $this->statusMap = [];
        foreach ($statuses as $status) {
            $this->statusMap[$status['number']] = $uids[$status['number']] ?? '';
        }
    }

    /** @return array<int, string> numero dello stato del vecchio tracker → chiave in Tracker */
    private function validatedStatusMap(): array
    {
        $keys = array_column($this->rows, 'key', 'uid');
        $map = [];
        $errors = [];
        foreach ($this->analysis['statuses'] ?? [] as $status) {
            $key = $keys[$this->statusMap[$status['number']] ?? ''] ?? null;
            if ($key === null) {
                $errors['statusMap.'.$status['number']] = __('Scegli lo stato di Tracker per queste anomalie.');
            } else {
                $map[$status['number']] = $key;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $map;
    }

    /** @return SourceConfig */
    private function sourceConfig(): array
    {
        return [
            'host' => $this->legacyHost, 'port' => (int) $this->legacyPort, 'database' => $this->legacyDatabase, 'username' => $this->legacyUsername,
            'password' => $this->legacySecret === '' ? '' : Crypt::decryptString($this->legacySecret),
            'prefix' => $this->analysis['prefix'] ?? '', 'suffix' => $this->analysis['suffix'] ?? '',
            'files' => $this->legacyFiles === '' ? null : $this->legacyFiles,
        ];
    }

    private function createProject(): void
    {
        $project = Project::query()->create(['name' => $this->projectName]);
        foreach ($this->categoryNames() as $name) {
            Category::query()->create(['project_id' => $project->id, 'name' => $name]);
        }
    }

    /** @return list<string> */
    private function categoryNames(): array
    {
        $names = [];
        foreach (preg_split('/[,\n]/', $this->categories) ?: [] as $name) {
            $name = Str::limit(trim($name), 128, '');
            if ($name !== '') {
                $names[mb_strtolower($name)] ??= $name;
            }
        }

        return array_values($names);
    }

    /** @return State|null */
    private function importState(): ?array
    {
        try {
            return Schema::hasTable('settings') ? LegacyImport::state() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function canManageImport(): bool
    {
        return Auth::user()?->hasPermission('config.set') ?? false;
    }

    /**
     * Import non ancora partito, fallito o interrotto, se chi chiede è l'amministratore.
     *
     * @return State
     */
    private function manageableImport(): array
    {
        abort_unless($this->canManageImport(), 403);
        $state = $this->importState();
        abort_unless($state !== null && (in_array($state['status'], ['pending', 'failed'], true) || LegacyImport::isStale($state)), 409);
        $this->resetErrorBag();

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    private function adminRules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:191'],
            // Obbligatoria finché non è stata confermata una volta; poi solo se la si vuole cambiare.
            'password' => [$this->passwordHash === '' ? 'required' : 'nullable', 'string', 'confirmed', Password::min(12)],
        ];
    }

    /**
     * Livewire non applica TrimStrings: uno spazio finale nel nome utente
     * impedirebbe poi l'accesso dal modulo di login, che invece lo toglie.
     */
    private function trimAdminFields(): void
    {
        $this->username = trim($this->username);
        $this->name = trim($this->name);
        $this->email = trim($this->email);
    }

    private function checkToken(): void
    {
        $expected = $this->expectedToken();

        if ($expected !== '' && ! hash_equals($expected, $this->token)) {
            throw ValidationException::withMessages(['token' => __('Codice di installazione non valido.')]);
        }
    }

    private function expectedToken(): string
    {
        return (string) config('tracker.general.install_token');
    }

    private function abortIfInstalled(Installation $installation): void
    {
        try {
            $installed = $installation->isComplete();
        } catch (Throwable) {
            // Database non raggiungibile: lo mostra il controllo dei requisiti.
            $installed = false;
        }

        abort_if($installed, 404);
    }
}
