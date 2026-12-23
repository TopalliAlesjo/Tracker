<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\Project;
use App\Models\Status;
use App\Support\Fields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Tickets\AttachmentStore;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copia i dati del vecchio tracker in Tracker. Legge soltanto dal database del vecchio tracker.
 *
 * - Ticket, note, allegati e relazioni mantengono lo stesso numero: «#123» e
 *   «~456» nei testi continuano a funzionare.
 * - Utenti, progetti, versioni e categorie sono abbinati per legacy_id o nome:
 *   si possono creare a mano prima, l'import li riconosce.
 * - Si può rieseguire: aggiorna quanto già importato. La cronologia dei ticket
 *   importati viene riscritta, quindi va completato prima di usare Tracker.
 * - Le password MD5 del vecchio tracker restano valide: al primo accesso diventano bcrypt.
 */
final class LegacyImporter
{
    private const DEVELOPER_LEVEL = 55;

    private const LEGACY_PRIVATE = 50;

    /** @var array<int, int> utente del vecchio tracker → utente Tracker */
    private array $users = [];

    /** @var array<int, int> */
    private array $projects = [];

    /** @var array<int, int> */
    private array $categories = [];

    /** @var array<string, int> "progetto|nome" → versione */
    private array $versions = [];

    /** @var array<int, int> stato del vecchio tracker → stato Tracker */
    private array $statuses = [];

    /** @var array<int, string> */
    private array $statusKeys = [];

    /** @var array<string, array{0: int, 1: string}> nome del campo del vecchio tracker → [campo Tracker, tipo] */
    private array $customFields = [];

    /** Tipi di custom_field_table.type. */
    private const CUSTOM_TYPES = [0 => 'string', 1 => 'numeric', 2 => 'float', 3 => 'enum', 4 => 'email', 5 => 'checkbox', 6 => 'list', 7 => 'multilist', 8 => 'date', 9 => 'radio', 10 => 'textarea'];

    private ?int $unknownUser = null;

    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $warnings = [];

    /**
     * @param  Closure(string): void  $progress
     * @param  array<int, int>  $statusMap  stato del vecchio tracker → stato Tracker; per gli altri vale il legacy_id
     * @param  int|null  $keepUserId  amministratore dell'installazione: nome, email, ruolo e accessi restano i suoi
     * @param  Closure(array<string, int>): void|null  $tick  chiamata a ogni gruppo di record copiati
     */
    public function __construct(
        private Connection $legacy,
        private string $prefix,
        private string $suffix,
        private ?string $filesPath = null,
        private bool $dryRun = false,
        private ?Closure $progress = null,
        private array $statusMap = [],
        private ?int $keepUserId = null,
        private ?Closure $tick = null,
    ) {}

    public function table(string $name): string
    {
        return $this->prefix.$name.$this->suffix;
    }

    /**
     * Controlla prima di scrivere: tabelle presenti e stati tutti abbinati.
     *
     * @return list<string> errori bloccanti
     */
    public function check(): array
    {
        $errors = $this->missingTables();
        if ($errors !== []) {
            return $errors;
        }

        $known = $this->statusIds();
        $used = $this->legacy->table($this->table('bug'))->distinct()->pluck('status')->map(fn ($s) => (int) $s)->all();

        foreach ($used as $status) {
            if (! isset($known[$status])) {
                $errors[] = __('Lo stato :status del vecchio tracker è usato dai ticket ma nessuno stato di Tracker gli corrisponde (Gestisci → Stati e workflow).', ['status' => $status]);
            }
        }

        return $errors;
    }

    /** @return array<int, int> stato del vecchio tracker → stato Tracker */
    private function statusIds(): array
    {
        return $this->statusMap + Status::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Allegati salvati su disco (non nel database) e quanti non si trovano nella
     * cartella indicata, guardando al massimo i primi 200.
     *
     * @return array{0: int, 1: int}
     */
    public function diskFiles(): array
    {
        $query = $this->legacy->table($this->table('bug_file'))->where(fn ($q) => $q->whereNull('content')->orWhere('content', ''));
        $total = (clone $query)->count();
        if ($total === 0 || $this->filesPath === null) {
            return [$total, $total];
        }

        $missing = 0;
        foreach ($query->orderBy('id')->limit(200)->get(['diskfile', 'folder']) as $row) {
            $missing += $this->diskFile($row) === null ? 1 : 0;
        }

        return [$total, $missing];
    }

    /** @return list<string> */
    public function missingTables(): array
    {
        $errors = [];

        foreach (['user', 'project', 'project_user_list', 'project_version', 'category', 'bug', 'bug_text', 'bugnote', 'bugnote_text', 'bug_history', 'bug_file', 'bug_relationship', 'bug_monitor'] as $table) {
            if (! $this->legacy->getSchemaBuilder()->hasTable($this->table($table))) {
                $errors[] = __('Tabella del vecchio tracker mancante: :table', ['table' => $this->table($table)]);
            }
        }

        return $errors;
    }

    /**
     * Quanti record ci sono nel vecchio tracker, per la prova (--dry-run).
     *
     * @return array<string, int>
     */
    public function sourceCounts(): array
    {
        $counts = [];
        foreach (['user', 'project', 'project_version', 'category', 'bug', 'bugnote', 'bug_revision', 'bug_history', 'bug_file', 'bug_relationship', 'bug_monitor', 'tag', 'custom_field'] as $table) {
            $counts[$table] = $this->legacy->getSchemaBuilder()->hasTable($this->table($table))
                ? $this->legacy->table($this->table($table))->count()
                : 0;
        }

        return $counts;
    }

    public function run(): void
    {
        if ($this->dryRun) {
            throw new RuntimeException(__('Con --dry-run non si scrive nulla.'));
        }

        $this->statuses = $this->statusIds();
        $keys = Status::query()->pluck('key', 'id')->all();
        $this->statusKeys = array_map(fn (int $id): string => (string) $keys[$id], $this->statuses);

        $this->importUsers();
        $this->importProjects();
        $this->importProjectAccess();
        $this->importCategories();
        $this->importVersions();
        $this->importTickets();
        $this->importCustomFields();
        $this->importNotes();
        $this->importNoteRevisions();
        $this->importHistory();
        $this->importRelations();
        $this->importMonitors();
        $this->importAttachments();
        $this->importTags();

        // Accessi e progetti sono stati scritti senza i modelli.
        ProjectPermissions::flush();
    }

    private function importUsers(): void
    {
        $this->say(__('Utenti…'));
        $levels = $this->roleLevels();
        $usedEmails = DB::table('users')->pluck('email')->map(fn ($e) => strtolower((string) $e))->flip()->all();

        foreach ($this->legacy->table($this->table('user'))->orderBy('id')->cursor() as $row) {
            $legacyId = (int) $row->id;
            $username = Str::limit(trim((string) $row->username), 50, '');
            $existing = DB::table('users')->where('legacy_id', $legacyId)->first()
                ?? DB::table('users')->whereNull('legacy_id')->where('username', $username)->first()
                ?? $this->keptUserByEmail((string) $row->email);

            if ($existing !== null && (int) $existing->id === $this->keepUserId) {
                DB::table('users')->where('id', $existing->id)->update(['legacy_id' => $legacyId]);
                $this->users[$legacyId] = (int) $existing->id;
                $this->count('utenti');

                continue;
            }

            $username = $this->freeUsername($username, $legacyId, $existing === null ? null : (int) $existing->id);

            $email = strtolower(trim((string) $row->email));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || (isset($usedEmails[$email]) && ($existing === null || strtolower((string) $existing->email) !== $email))) {
                $replacement = Str::slug($username, '.').'.'.$legacyId.'@import.invalid';
                $this->warnings[] = __('Utente «:username»: email mancante o già usata (:email), sostituita con :replacement.', ['username' => $username, 'email' => $email, 'replacement' => $replacement]);
                $email = $replacement;
            }
            $usedEmails[$email] = true;

            $md5 = preg_match('/^[a-f0-9]{32}$/i', (string) $row->password) === 1 ? strtolower((string) $row->password) : null;
            if ($md5 === null && $existing === null) {
                $this->warnings[] = __('Utente «:username»: password non MD5, dovrà usare «Password dimenticata».', ['username' => $username]);
            }

            $data = [
                'username' => $username,
                'name' => trim((string) ($row->realname ?? '')) !== '' ? trim((string) $row->realname) : $username,
                'email' => $email,
                'role' => $this->roleFor((int) $row->access_level, $levels),
                'is_active' => (bool) $row->enabled,
                'legacy_id' => $legacyId,
                'updated_at' => now(),
            ];

            if ($existing === null) {
                $id = DB::table('users')->insertGetId($data + [
                    'password' => Hash::make(Str::random(40)),
                    'legacy_password' => $md5,
                    'all_projects' => false,
                    'created_at' => self::time($row->date_created ?? null) ?? now(),
                ]);
            } else {
                $id = (int) $existing->id;
                // Utente già presente in Tracker: non si tocca la sua password.
                DB::table('users')->where('id', $id)->update(array_merge($data, $existing->legacy_id === null ? ['role' => $existing->role, 'is_active' => $existing->is_active] : []));
            }

            $this->users[$legacyId] = $id;
            $this->count('utenti');
        }
    }

    /**
     * Nomi più lunghi di 50 caratteri si accorciano: se così due utenti diventano
     * uguali, il secondo prende in coda il suo numero del vecchio tracker.
     */
    private function freeUsername(string $username, int $legacyId, ?int $ownId): string
    {
        $taken = static fn (string $name): bool => DB::table('users')->where('username', $name)->when($ownId !== null, fn ($q) => $q->where('id', '!=', $ownId))->exists();
        if (! $taken($username)) {
            return $username;
        }

        $suffix = '.'.$legacyId;
        do {
            $free = mb_substr($username, 0, 50 - strlen($suffix)).$suffix;
            $suffix .= '.1';
        } while ($taken($free));
        $this->warnings[] = __('Utente «:username»: nome già usato, importato come «:free».', ['username' => $username, 'free' => $free]);

        return $free;
    }

    /**
     * L'amministratore dell'installazione che nel vecchio tracker ha un altro nome utente
     * ma la stessa email. Se un utente del vecchio tracker ha il suo nome, è quello.
     */
    private function keptUserByEmail(string $email): ?\stdClass
    {
        $email = trim($email);
        if ($this->keepUserId === null || $email === '') {
            return null;
        }
        $user = DB::table('users')->where('id', $this->keepUserId)->whereNull('legacy_id')->where('email', $email)->first();

        return $user !== null && $this->legacy->table($this->table('user'))->where('username', $user->username)->doesntExist() ? $user : null;
    }

    private function importProjects(): void
    {
        $this->say(__('Progetti…'));

        foreach ($this->legacy->table($this->table('project'))->orderBy('id')->cursor() as $row) {
            $legacyId = (int) $row->id;
            $name = Str::limit(trim((string) $row->name), 128, '');
            $existing = DB::table('projects')->where('legacy_id', $legacyId)->first()
                ?? DB::table('projects')->whereNull('legacy_id')->where('name', $name)->first();

            $data = [
                'name' => $name,
                'description' => trim((string) ($row->description ?? '')) ?: null,
                'is_active' => (bool) $row->enabled,
                'is_private' => (int) ($row->view_state ?? 10) === self::LEGACY_PRIVATE,
                'status' => array_key_exists($status = (int) ($row->status ?? 10), Project::STATUSES) ? $status : 10,
                'inherit_global_categories' => (bool) ($row->inherit_global ?? true),
                'legacy_id' => $legacyId,
                'updated_at' => now(),
            ];

            $this->projects[$legacyId] = $existing === null
                ? DB::table('projects')->insertGetId($data + ['created_at' => now()])
                : (DB::table('projects')->where('id', $existing->id)->update($data) >= 0 ? (int) $existing->id : 0);

            $this->count('progetti');
        }

        // Sottoprogetti (legacy_project_hierarchy_table): figlio => padre.
        $hierarchy = $this->table('project_hierarchy');
        if ($this->legacy->getSchemaBuilder()->hasTable($hierarchy)) {
            foreach ($this->legacy->table($hierarchy)->get() as $row) {
                $child = $this->projects[(int) $row->child_id] ?? null;
                $parent = $this->projects[(int) $row->parent_id] ?? null;
                if ($child !== null && $parent !== null && $child !== $parent) {
                    DB::table('projects')->where('id', $child)->update(['parent_id' => $parent]);
                }
            }
        }
    }

    /**
     * Interni («tutti i progetti») = livello sviluppatore o più e accesso a ogni
     * progetto. Gli altri ricevono l'elenco dei progetti che vedevano nel vecchio tracker:
     * i pubblici più i privati in cui erano iscritti, con il ruolo di progetto.
     */
    private function importProjectAccess(): void
    {
        $this->say(__('Accessi ai progetti…'));
        $levels = $this->roleLevels();
        $public = $this->legacy->table($this->table('project'))->where('view_state', '!=', self::LEGACY_PRIVATE)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $allProjects = array_keys($this->projects);

        $lists = [];
        foreach ($this->legacy->table($this->table('project_user_list'))->cursor() as $row) {
            $lists[(int) $row->user_id][(int) $row->project_id] = (int) $row->access_level;
        }

        foreach ($this->legacy->table($this->table('user'))->orderBy('id')->cursor() as $row) {
            $userId = $this->users[(int) $row->id] ?? null;
            if ($userId === null || $userId === $this->keepUserId) {
                continue;
            }

            $user = DB::table('users')->where('id', $userId)->first();
            if ($user === null || $user->legacy_id === null) {
                continue;
            }

            $level = (int) $row->access_level;
            $listed = $lists[(int) $row->id] ?? [];
            $administrator = Roles::allows($this->roleFor($level, $levels), '*');
            $visible = $administrator ? $allProjects : array_values(array_unique([...$public, ...array_keys($listed)]));
            $all = $level >= self::DEVELOPER_LEVEL && array_diff($allProjects, $visible) === [];

            DB::table('users')->where('id', $userId)->update(['all_projects' => $all]);
            DB::table('project_user')->where('user_id', $userId)->delete();

            if ($all) {
                continue;
            }

            foreach ($visible as $legacyProject) {
                $projectId = $this->projects[$legacyProject] ?? null;
                if ($projectId === null) {
                    continue;
                }

                $role = isset($listed[$legacyProject]) ? $this->roleFor($listed[$legacyProject], $levels) : (string) $user->role;

                DB::table('project_user')->insert([
                    'project_id' => $projectId,
                    'user_id' => $userId,
                    'role' => $role !== $user->role ? $role : null,
                    'can_view_private_notes' => Roles::allows($role, 'notes.private'),
                    'only_own_tickets' => false,
                    'version_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->count(__('accessi ai progetti'));
            }
        }
    }

    private function importCategories(): void
    {
        $this->say(__('Categorie…'));

        foreach ($this->legacy->table($this->table('category'))->orderBy('id')->cursor() as $row) {
            $projectId = (int) $row->project_id === 0 ? null : ($this->projects[(int) $row->project_id] ?? null);
            if ((int) $row->project_id !== 0 && $projectId === null) {
                continue;
            }

            $name = Str::limit(trim((string) $row->name), 128, '');
            $existing = DB::table('categories')->where('project_id', $projectId)->where('name', $name)->value('id');

            $this->categories[(int) $row->id] = $existing !== null
                ? (int) $existing
                : DB::table('categories')->insertGetId(['project_id' => $projectId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            $this->count('categorie');
        }
    }

    private function importVersions(): void
    {
        $this->say(__('Versioni…'));

        foreach ($this->legacy->table($this->table('project_version'))->orderBy('id')->cursor() as $row) {
            $projectId = $this->projects[(int) $row->project_id] ?? null;
            if ($projectId !== null) {
                $versionId = $this->versionId($projectId, (string) $row->version, (bool) $row->released);
                if ($versionId !== null) {
                    DB::table('project_versions')->where('id', $versionId)->update([
                        'is_released' => (bool) $row->released,
                        'is_obsolete' => (bool) ($row->obsolete ?? false),
                        'description' => trim((string) ($row->description ?? '')) ?: null,
                        'released_at' => self::day($row->date_order ?? null),
                    ]);
                }
                $this->count('versioni');
            }
        }
    }

    private function importTickets(): void
    {
        $this->say(__('Ticket…'));
        $bug = $this->table('bug');
        $text = $this->table('bug_text');
        $history = $this->table('bug_history');
        $priorities = Fields::priorities();
        $severities = Fields::severities();

        $this->legacy->table($bug)
            ->leftJoin($text, "$text.id", '=', "$bug.bug_text_id")
            ->select("$bug.*", "$text.description", "$text.steps_to_reproduce", "$text.additional_information")
            ->orderBy("$bug.id")
            ->chunk(500, function ($rows) use ($history, $priorities, $severities): void {
                $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
                $statusChanges = $this->legacy->table($history)
                    ->whereIn('bug_id', $ids)->where('field_name', 'status')->where('type', 0)->whereColumn('old_value', '!=', 'new_value')
                    ->groupBy('bug_id')->selectRaw('bug_id, MAX(date_modified) AS changed')->pluck('changed', 'bug_id');

                $records = [];
                foreach ($rows as $row) {
                    $projectId = $this->projects[(int) $row->project_id] ?? null;
                    $statusId = $this->statuses[(int) $row->status] ?? null;
                    if ($projectId === null || $statusId === null) {
                        $this->warnings[] = __('Ticket #:id saltato: progetto o stato non abbinato.', ['id' => $row->id]);

                        continue;
                    }

                    $records[] = [
                        'id' => (int) $row->id,
                        'project_id' => $projectId,
                        'category_id' => $this->categories[(int) $row->category_id] ?? null,
                        'reporter_id' => $this->userOrUnknown((int) $row->reporter_id),
                        'handler_id' => (int) $row->handler_id > 0 ? ($this->users[(int) $row->handler_id] ?? null) : null,
                        'status_id' => $statusId,
                        'priority' => isset($priorities[(int) $row->priority]) ? (int) $row->priority : (int) config('tracker.fields.default_priority'),
                        'severity' => isset($severities[(int) $row->severity]) ? (int) $row->severity : (int) config('tracker.fields.default_severity'),
                        'reproducibility' => self::enum('reproducibilities', $row->reproducibility ?? null, 70),
                        'resolution' => self::enum('resolutions', $row->resolution ?? null, 10),
                        'projection' => self::enum('projections', $row->projection ?? null, 10),
                        'eta' => self::enum('etas', $row->eta ?? null, 10),
                        'is_sticky' => (bool) ($row->sticky ?? false),
                        'summary' => Str::limit((string) $row->summary, 255, ''),
                        'description' => (string) ($row->description ?? ''),
                        'steps_to_reproduce' => trim((string) ($row->steps_to_reproduce ?? '')) ?: null,
                        'additional_info' => trim((string) ($row->additional_information ?? '')) ?: null,
                        'version_id' => $this->versionIdOrNull($projectId, $row->version ?? null),
                        'target_version_id' => $this->versionIdOrNull($projectId, $row->target_version ?? null),
                        'fixed_in_version_id' => $this->versionIdOrNull($projectId, $row->fixed_in_version ?? null),
                        'due_date' => (int) ($row->due_date ?? 1) > 1 ? self::time($row->due_date) : null,
                        'is_private' => (int) $row->view_state === self::LEGACY_PRIVATE,
                        'status_changed_at' => isset($statusChanges[$row->id]) ? self::time($statusChanges[$row->id]) : null,
                        'created_at' => self::time($row->date_submitted) ?? now(),
                        'updated_at' => self::time($row->last_updated) ?? now(),
                    ];
                }

                if ($records !== []) {
                    DB::table('tickets')->upsert($records, ['id'], array_diff(array_keys($records[0]), ['id']));
                    $this->count('ticket', count($records));
                }
            });
    }

    /**
     * custom_field_table, custom_field_project_table e custom_field_string_table.
     * Le soglie di accesso diventano ruoli; le date (timestamp) diventano AAAA-MM-GG.
     */
    private function importCustomFields(): void
    {
        $schema = $this->legacy->getSchemaBuilder();
        if (! $schema->hasTable($this->table('custom_field'))) {
            return;
        }
        $this->say(__('Campi personalizzati…'));
        $levels = $this->roleLevels();
        /** @var array<int, array{0: int, 1: string}> $legacy */
        $legacy = [];

        foreach ($this->legacy->table($this->table('custom_field'))->orderBy('id')->cursor() as $row) {
            $type = self::CUSTOM_TYPES[(int) $row->type] ?? 'string';
            $name = Str::limit(trim((string) $row->name), 64, '');
            $possible = trim((string) ($row->possible_values ?? ''));
            if (str_starts_with($possible, '=')) {
                $this->warnings[] = __('Campo «:name»: valori dinamici «:possible» non supportati, da compilare a mano.', ['name' => $name, 'possible' => $possible]);
            }

            $data = [
                'name' => $name,
                'type' => $type,
                'possible_values' => $possible !== '' ? $possible : null,
                'default_value' => Str::limit(trim((string) ($row->default_value ?? '')), 255, '') ?: null,
                'valid_regexp' => Str::limit(trim((string) ($row->valid_regexp ?? '')), 255, '') ?: null,
                'length_min' => max(0, (int) ($row->length_min ?? 0)),
                'length_max' => max(0, (int) ($row->length_max ?? 0)),
                'read_role' => $this->roleFor((int) ($row->access_level_r ?? 10), $levels),
                'write_role' => $this->roleFor((int) ($row->access_level_rw ?? 25), $levels),
                'updated_at' => now(),
            ];
            foreach (['report', 'update', 'resolved', 'closed'] as $context) {
                $data['display_'.$context] = (bool) ($row->{'display_'.$context} ?? false);
                $data['require_'.$context] = (bool) ($row->{'require_'.$context} ?? false);
            }

            $existing = DB::table('custom_fields')->where('legacy_id', (int) $row->id)->value('id')
                ?? DB::table('custom_fields')->where('name', $name)->value('id');
            if ($existing !== null) {
                DB::table('custom_fields')->where('id', $existing)->update($data + ['legacy_id' => (int) $row->id]);
                $id = (int) $existing;
            } else {
                $id = DB::table('custom_fields')->insertGetId($data + ['legacy_id' => (int) $row->id, 'created_at' => now()]);
            }
            $this->customFields[(string) $row->name] = [$id, $type];
            $legacy[(int) $row->id] = [$id, $type];
            $this->count(__('campi personalizzati'));
        }

        if ($legacy === []) {
            return;
        }

        if ($schema->hasTable($this->table('custom_field_project'))) {
            foreach ($this->legacy->table($this->table('custom_field_project'))->cursor() as $row) {
                $projectId = $this->projects[(int) $row->project_id] ?? null;
                if ($projectId !== null && isset($legacy[(int) $row->field_id])) {
                    DB::table('custom_field_project')->upsert([[
                        'custom_field_id' => $legacy[(int) $row->field_id][0], 'project_id' => $projectId, 'sequence' => max(0, (int) ($row->sequence ?? 0)),
                    ]], ['custom_field_id', 'project_id'], ['sequence']);
                }
            }
        }

        if (! $schema->hasTable($this->table('custom_field_string'))) {
            return;
        }
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();
        $this->legacy->table($this->table('custom_field_string'))->orderBy('bug_id')->orderBy('field_id')
            ->chunk(2000, function ($rows) use ($legacy, $tickets): void {
                $records = [];
                foreach ($rows as $row) {
                    if (! isset($legacy[(int) $row->field_id], $tickets[(int) $row->bug_id])) {
                        continue;
                    }
                    [$fieldId, $type] = $legacy[(int) $row->field_id];
                    // Dalla 2.0 le aree di testo stanno nella colonna «text».
                    $value = self::customValue($type, (string) ($type === 'textarea' && isset($row->text) && $row->text !== '' ? $row->text : ($row->value ?? '')));
                    if ($value !== null) {
                        $records[] = ['custom_field_id' => $fieldId, 'ticket_id' => (int) $row->bug_id, 'value' => $value];
                    }
                }
                foreach (array_chunk($records, 500) as $chunk) {
                    DB::table('custom_field_values')->upsert($chunk, ['custom_field_id', 'ticket_id'], ['value']);
                }
                $this->count(__('valori dei campi personalizzati'), count($records));
            });
    }

    /** Valore del vecchio tracker nel formato di Tracker (null = vuoto). */
    private static function customValue(string $type, string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($type === 'date') {
            return self::day($value);
        }
        if (in_array($type, ['checkbox', 'multilist'], true)) {
            $items = array_values(array_filter(explode('|', $value), fn (string $v): bool => $v !== ''));

            return $items === [] ? null : '|'.implode('|', $items).'|';
        }

        return $value;
    }

    private function importNotes(): void
    {
        $this->say(__('Note…'));
        $note = $this->table('bugnote');
        $text = $this->table('bugnote_text');
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();

        $this->legacy->table($note)
            ->leftJoin($text, "$text.id", '=', "$note.bugnote_text_id")
            ->select("$note.*", "$text.note")
            ->orderBy("$note.id")
            ->chunk(1000, function ($rows) use ($tickets): void {
                $records = [];
                foreach ($rows as $row) {
                    if (! isset($tickets[(int) $row->bug_id])) {
                        continue;
                    }

                    $records[] = [
                        'id' => (int) $row->id,
                        'ticket_id' => (int) $row->bug_id,
                        'user_id' => $this->userOrUnknown((int) $row->reporter_id),
                        'body' => (string) ($row->note ?? ''),
                        'is_private' => (int) $row->view_state === self::LEGACY_PRIVATE,
                        'created_at' => self::time($row->date_submitted) ?? now(),
                        'updated_at' => self::time($row->last_modified ?? $row->date_submitted) ?? now(),
                    ];
                }

                if ($records !== []) {
                    DB::table('ticket_notes')->upsert($records, ['id'], ['ticket_id', 'user_id', 'body', 'is_private', 'created_at', 'updated_at']);
                    $this->count('note', count($records));
                }
            });
    }

    /** Tipo «nota» in bug_revision_table (REV_BUGNOTE del vecchio tracker). */
    private const LEGACY_REV_BUGNOTE = 4;

    /**
     * Versioni delle note (bug_revision_table, tipo nota): ogni modifica fatta
     * nel vecchio tracker resta consultabile. Le versioni di descrizione, passaggi e
     * informazioni aggiuntive non hanno un equivalente e vengono contate.
     */
    private function importNoteRevisions(): void
    {
        $table = $this->table('bug_revision');
        if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
            return;
        }
        $this->say(__('Versioni delle note…'));
        $notes = DB::table('ticket_notes')->pluck('id')->flip()->all();

        $this->legacy->table($table)->where('type', self::LEGACY_REV_BUGNOTE)->orderBy('id')
            ->chunk(2000, function ($rows) use ($notes): void {
                $records = [];
                foreach ($rows as $row) {
                    if (! isset($notes[(int) $row->bugnote_id])) {
                        continue;
                    }
                    $records[] = [
                        'legacy_id' => (int) $row->id,
                        'note_id' => (int) $row->bugnote_id,
                        'user_id' => $this->userOrUnknown((int) $row->user_id),
                        'body' => (string) ($row->value ?? ''),
                        'created_at' => self::time($row->timestamp) ?? now(),
                    ];
                }
                if ($records !== []) {
                    DB::table('note_revisions')->upsert($records, ['legacy_id'], ['note_id', 'user_id', 'body', 'created_at']);
                    $this->count(__('versioni delle note'), count($records));
                }
            });

        $others = $this->legacy->table($table)->where('type', '!=', self::LEGACY_REV_BUGNOTE)->count();
        if ($others > 0) {
            $this->warnings[] = sprintf(__('%d versioni di descrizione/passaggi/informazioni aggiuntive non importate (Tracker conserva le versioni solo per le note).'), $others);
        }
    }

    private function importHistory(): void
    {
        $this->say(__('Cronologia…'));
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();
        $usernames = DB::table('users')->pluck('username', 'id')->all();

        // La cronologia dei ticket importati viene riscritta: rieseguire l'import non la duplica.
        $imported = $this->legacy->table($this->table('bug'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (array_chunk($imported, 500) as $ids) {
            DB::table('ticket_history')->whereIn('ticket_id', $ids)->delete();
        }

        $this->legacy->table($this->table('bug_history'))->orderBy('id')->chunk(2000, function ($rows) use ($tickets, $usernames): void {
            $records = [];

            foreach ($rows as $row) {
                if (! isset($tickets[(int) $row->bug_id])) {
                    continue;
                }

                [$field, $old, $new] = $this->historyEntry($row, $usernames);
                $records[] = [
                    'ticket_id' => (int) $row->bug_id,
                    'user_id' => $this->users[(int) $row->user_id] ?? null,
                    'field' => $field,
                    'old_value' => $old,
                    'new_value' => $new,
                    'created_at' => self::time($row->date_modified) ?? now(),
                ];
            }

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('ticket_history')->insert($chunk);
            }

            $this->count(__('righe di cronologia'), count($records));
        });
    }

    /**
     * @param  array<int|string, string>  $usernames
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    private function historyEntry(\stdClass $row, array $usernames): array
    {
        $type = (int) $row->type;
        $old = $row->old_value === '' ? null : (string) $row->old_value;
        $new = $row->new_value === '' ? null : (string) $row->new_value;

        if ($type === 0) {
            $field = (string) $row->field_name;

            // La cronologia si salva in italiano e si traduce quando si mostra.
            return match ($field) {
                'status' => ['status', $this->statusKeys[(int) $old] ?? $old, $this->statusKeys[(int) $new] ?? $new],
                'handler_id' => ['handler_id', $usernames[$this->users[(int) $old] ?? 0] ?? null, $usernames[$this->users[(int) $new] ?? 0] ?? null],
                'priority' => ['priority', $old === null ? null : (config('tracker.fields.priorities')[(int) $old] ?? $old), $new === null ? null : (config('tracker.fields.priorities')[(int) $new] ?? $new)],
                'severity' => ['severity', $old === null ? null : (config('tracker.fields.severities')[(int) $old] ?? $old), $new === null ? null : (config('tracker.fields.severities')[(int) $new] ?? $new)],
                'view_state' => ['is_private', (int) $old === self::LEGACY_PRIVATE ? 'Privato' : 'Pubblico', (int) $new === self::LEGACY_PRIVATE ? 'Privato' : 'Pubblico'],
                'version' => ['version_id', $old, $new],
                'target_version' => ['target_version_id', $old, $new],
                'fixed_in_version' => ['fixed_in_version_id', $old, $new],
                'due_date' => ['due_date', self::day($old), self::day($new)],
                'category' => ['category_id', $old, $new],
                'project_id' => ['project_id', $old, $new],
                default => isset($this->customFields[$field])
                    ? ['cf:'.$this->customFields[$field][0], self::customHistory($this->customFields[$field][1], $old), self::customHistory($this->customFields[$field][1], $new)]
                    : [$field, $old, $new],
            };
        }

        return match ($type) {
            1 => ['created', null, null],
            2 => ['note_added', null, $old !== null ? '~'.$old : null],
            3 => ['note_edited', null, $old !== null ? '~'.$old : null],
            4 => ['note_deleted', $old !== null ? '~'.$old : null, null],
            6 => ['description', null, '(testo modificato)'],
            7 => ['additional_info', null, '(testo modificato)'],
            8 => ['steps_to_reproduce', null, '(testo modificato)'],
            9 => ['file_added', null, $old],
            10 => ['file_deleted', $old, null],
            // Visibilità di una nota: il nuovo valore (10 o 50) e il numero della nota.
            11 => ['note_visibility', null, trim(($new !== null ? '~'.$new : '').': '.((int) $old === self::LEGACY_PRIVATE ? 'privato' : 'pubblico'), ': ')],
            12 => ['monitor_added', null, $usernames[$this->users[(int) $old] ?? 0] ?? $old],
            13 => ['monitor_removed', $usernames[$this->users[(int) $old] ?? 0] ?? $old, null],
            18 => ['relation_added', null, '#'.$new],
            19 => ['relation_removed', '#'.$new, null],
            20 => ['copied_to', null, $new !== null ? '#'.$new : null],
            21 => ['copied_from', null, $new !== null ? '#'.$new : null],
            25 => ['tag_added', null, $old ?? $new],
            26 => ['tag_removed', $old ?? $new, null],
            default => ['legacy_'.$type, $old, $new],
        };
    }

    private function importRelations(): void
    {
        $this->say(__('Relazioni…'));
        $types = [0 => 'duplicate_of', 1 => 'related', 2 => 'parent_of'];
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();
        $records = [];

        foreach ($this->legacy->table($this->table('bug_relationship'))->orderBy('id')->cursor() as $row) {
            $source = (int) $row->source_bug_id;
            $target = (int) $row->destination_bug_id;

            if (! isset($tickets[$source], $tickets[$target], $types[(int) $row->relationship_type]) || $source === $target) {
                continue;
            }

            $records[] = ['id' => (int) $row->id, 'source_id' => $source, 'target_id' => $target, 'type' => $types[(int) $row->relationship_type]];
        }

        foreach (array_chunk($records, 500) as $chunk) {
            DB::table('ticket_relations')->upsert($chunk, ['source_id', 'target_id'], ['type']);
        }

        $this->count('relazioni', count($records));
    }

    private function importMonitors(): void
    {
        $this->say(__('Osservatori…'));
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();
        $records = [];

        foreach ($this->legacy->table($this->table('bug_monitor'))->cursor() as $row) {
            $userId = $this->users[(int) $row->user_id] ?? null;
            if ($userId !== null && isset($tickets[(int) $row->bug_id])) {
                $records[] = ['ticket_id' => (int) $row->bug_id, 'user_id' => $userId];
            }
        }

        foreach (array_chunk($records, 500) as $chunk) {
            DB::table('ticket_watchers')->insertOrIgnore($chunk);
        }

        $this->count('osservatori', count($records));
    }

    private function importAttachments(): void
    {
        $this->say(__('Allegati…'));
        $tickets = DB::table('tickets')->pluck('id')->flip()->all();
        $notes = DB::table('ticket_notes')->pluck('id')->flip()->all();
        $hasNoteColumn = $this->legacy->getSchemaBuilder()->hasColumn($this->table('bug_file'), 'bugnote_id');
        $disk = Storage::disk(AttachmentStore::disk());

        // Il contenuto può essere grande: un file alla volta.
        foreach ($this->legacy->table($this->table('bug_file'))->select('id')->orderBy('id')->cursor() as $ref) {
            $row = $this->legacy->table($this->table('bug_file'))->where('id', $ref->id)->first();
            if ($row === null || ! isset($tickets[(int) $row->bug_id])) {
                continue;
            }

            $filename = AttachmentStore::safeName((string) $row->filename);
            $path = 'attachments/import/'.(int) $row->id.'-'.Str::slug(pathinfo($filename, PATHINFO_FILENAME)).'.'.strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $existing = DB::table('attachments')->where('id', (int) $row->id)->first();

            if ($existing === null || ! $disk->exists((string) $existing->path)) {
                $content = $this->attachmentContent($row);
                if ($content === null) {
                    $this->warnings[] = __('Allegato :id (:filename) del ticket #:bug_id: file non trovato, saltato. Usa --files con la cartella degli allegati del vecchio tracker.', ['id' => $row->id, 'filename' => $filename, 'bug_id' => $row->bug_id]);

                    continue;
                }
                $disk->put($path, $content);
            } else {
                $path = (string) $existing->path;
            }

            $noteId = $hasNoteColumn && (int) ($row->bugnote_id ?? 0) > 0 && isset($notes[(int) $row->bugnote_id]) ? (int) $row->bugnote_id : null;

            DB::table('attachments')->upsert([[
                'id' => (int) $row->id,
                'ticket_id' => (int) $row->bug_id,
                'note_id' => $noteId,
                'user_id' => $this->users[(int) ($row->user_id ?? 0)] ?? null,
                'filename' => $filename,
                'path' => $path,
                'size' => (int) $row->filesize,
                'mime' => Str::limit((string) ($row->file_type ?? ''), 128, '') ?: null,
                'created_at' => self::time($row->date_added) ?? now(),
                'updated_at' => now(),
            ]], ['id'], ['ticket_id', 'note_id', 'user_id', 'filename', 'path', 'size', 'mime']);
            $this->count('allegati');
        }
    }

    private function attachmentContent(\stdClass $row): ?string
    {
        $content = $row->content ?? null;
        if (is_string($content) && $content !== '') {
            return $content;
        }
        if (is_resource($content)) {
            return (string) stream_get_contents($content);
        }

        $file = $this->diskFile($row);

        return $file === null ? null : (string) file_get_contents($file);
    }

    /** File su disco di un allegato, solo dentro la cartella indicata. */
    private function diskFile(\stdClass $row): ?string
    {
        $root = $this->filesPath === null ? false : realpath($this->filesPath);
        if ($root === false) {
            return null;
        }

        $candidates = [];
        $diskfile = (string) ($row->diskfile ?? '');
        if ($diskfile !== '') {
            $candidates[] = $root.'/'.basename($diskfile);
            $candidates[] = $root.'/'.ltrim($diskfile, '/');
        }
        $folder = (string) ($row->folder ?? '');
        if ($folder !== '') {
            $candidates[] = $root.'/'.basename(rtrim($folder, '/')).'/'.basename($diskfile);
        }

        foreach ($candidates as $file) {
            // «diskfile» arriva da un altro database: niente percorsi che escono dalla cartella.
            $real = realpath($file);
            if ($real !== false && str_starts_with($real, $root.'/') && is_file($real) && is_readable($real)) {
                return $real;
            }
        }

        return null;
    }

    /**
     * Valore di un campo a scelta del vecchio tracker, o il predefinito se non previsto.
     */
    private static function enum(string $list, mixed $value, int $default): int
    {
        return array_key_exists((int) $value, (array) config('tracker.fields.'.$list)) ? (int) $value : $default;
    }

    /**
     * Etichette (legacy_tag_table) e loro assegnazioni (legacy_bug_tag_table).
     */
    private function importTags(): void
    {
        $schema = $this->legacy->getSchemaBuilder();
        if (! $schema->hasTable($this->table('tag')) || ! $schema->hasTable($this->table('bug_tag'))) {
            return;
        }

        $this->say(__('Etichette…'));
        $tags = [];
        foreach ($this->legacy->table($this->table('tag'))->orderBy('id')->cursor() as $row) {
            $name = Str::limit(trim((string) $row->name), 100, '');
            if ($name === '') {
                continue;
            }
            DB::table('tags')->upsert([[
                'name' => $name,
                'description' => trim((string) ($row->description ?? '')) ?: null,
                'user_id' => $this->users[(int) ($row->user_id ?? 0)] ?? null,
                'created_at' => self::time($row->date_created ?? null) ?? now(),
                'updated_at' => self::time($row->date_updated ?? null) ?? now(),
            ]], ['name'], ['description', 'user_id', 'updated_at']);
            $tags[(int) $row->id] = (int) DB::table('tags')->where('name', $name)->value('id');
            $this->count('etichette');
        }

        $tickets = DB::table('tickets')->pluck('id')->flip();
        foreach ($this->legacy->table($this->table('bug_tag'))->orderBy('bug_id')->cursor() as $row) {
            $tagId = $tags[(int) $row->tag_id] ?? null;
            if ($tagId === null || ! isset($tickets[(int) $row->bug_id])) {
                continue;
            }
            DB::table('ticket_tag')->upsert([[
                'ticket_id' => (int) $row->bug_id,
                'tag_id' => $tagId,
                'user_id' => $this->users[(int) ($row->user_id ?? 0)] ?? null,
                'created_at' => self::time($row->date_attached ?? null) ?? now(),
            ]], ['ticket_id', 'tag_id'], ['user_id']);
            $this->count(__('etichette assegnate'));
        }
    }

    private function versionId(int $projectId, string $name, bool $released = true): ?int
    {
        $name = Str::limit(trim($name), 64, '');
        if ($name === '') {
            return null;
        }

        $key = $projectId.'|'.mb_strtolower($name);
        if (! isset($this->versions[$key])) {
            $existing = DB::table('project_versions')->where('project_id', $projectId)->where('name', $name)->value('id');
            $this->versions[$key] = $existing !== null
                ? (int) $existing
                : DB::table('project_versions')->insertGetId(['project_id' => $projectId, 'name' => $name, 'is_released' => $released, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $this->versions[$key];
    }

    private function versionIdOrNull(int $projectId, mixed $name): ?int
    {
        return is_string($name) && trim($name) !== '' ? $this->versionId($projectId, $name) : null;
    }

    /**
     * Ticket e note di utenti eliminati nel vecchio tracker: un utente segnaposto disattivato.
     */
    private function userOrUnknown(int $legacyUserId): int
    {
        if (isset($this->users[$legacyUserId])) {
            return $this->users[$legacyUserId];
        }

        if ($this->unknownUser === null) {
            $this->unknownUser = (int) (DB::table('users')->where('username', 'utente.sconosciuto')->value('id') ?? DB::table('users')->insertGetId([
                'username' => 'utente.sconosciuto',
                'name' => __('Utente eliminato'),
                'email' => 'utente.sconosciuto@import.invalid',
                'password' => Hash::make(Str::random(40)),
                'role' => 'viewer',
                'all_projects' => false,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $this->warnings[] = __('Alcuni ticket o note erano di utenti eliminati nel vecchio tracker: attribuiti a «utente.sconosciuto» (disattivato).');
        }

        return $this->unknownUser;
    }

    /**
     * @return array<string, int> ruolo => livello del vecchio tracker
     */
    private function roleLevels(): array
    {
        $levels = [];
        foreach (Roles::all() as $key => $role) {
            $levels[$key] = (int) ($role['legacy_level'] ?? 0);
        }
        asort($levels);

        return $levels;
    }

    /**
     * Ruolo con il livello del vecchio tracker più alto non superiore a quello dato.
     *
     * @param  array<string, int>  $levels
     */
    private function roleFor(int $level, array $levels): string
    {
        $role = (string) array_key_first($levels);
        foreach ($levels as $key => $legacy) {
            if ($legacy <= $level) {
                $role = $key;
            }
        }

        return $role;
    }

    /** Valore di un campo personalizzato nella cronologia, come lo mostra Tracker. */
    private static function customHistory(string $type, ?string $value): ?string
    {
        $value = $value === null ? null : self::customValue($type, $value);

        return $value === null ? null : (in_array($type, ['checkbox', 'multilist'], true) ? implode(', ', array_filter(explode('|', $value))) : $value);
    }

    private static function time(mixed $timestamp): ?Carbon
    {
        return is_numeric($timestamp) && (int) $timestamp > 1 ? Carbon::createFromTimestamp((int) $timestamp, 'UTC') : null;
    }

    /** Giorno di una data del vecchio tracker, che salva la mezzanotte del suo fuso (in UTC è il giorno prima). */
    private static function day(mixed $timestamp): ?string
    {
        return self::time($timestamp)?->setTimezone((string) config('tracker.general.timezone', 'Europe/Rome'))->format('Y-m-d');
    }

    private function count(string $what, int $n = 1): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $n;
        if ($this->tick !== null) {
            ($this->tick)($this->counts);
        }
    }

    private function say(string $message): void
    {
        if ($this->progress !== null) {
            ($this->progress)($message);
        }
    }
}
