<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\StatusType;
use App\Events\TicketActivity;
use App\Listeners\NotifyTicketParticipants;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\Fields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Statuses\Workflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Tutte le modifiche ai ticket passano da qui: controlla i permessi (tramite
 * ProjectPermissions e Workflow), scrive la cronologia e avvisa le notifiche.
 */
final readonly class TicketService
{
    /** Campi modificabili e permesso richiesto. */
    private const FIELD_PERMISSIONS = [
        'summary' => 'tickets.update',
        'description' => 'tickets.update',
        'steps_to_reproduce' => 'tickets.update',
        'additional_info' => 'tickets.update',
        'category_id' => 'tickets.update',
        'priority' => 'tickets.update',
        'severity' => 'tickets.update',
        'version_id' => 'tickets.update',
        'target_version_id' => 'tickets.update',
        'fixed_in_version_id' => 'tickets.update',
        'reproducibility' => 'tickets.update',
        'resolution' => 'tickets.update',
        'projection' => 'tickets.update',
        'eta' => 'tickets.update',
        'is_private' => 'tickets.set_private',
        'is_sticky' => 'tickets.sticky',
        'handler_id' => 'tickets.assign',
        'due_date' => 'due_date.update',
        'project_id' => 'tickets.move',
    ];

    public function __construct(private Workflow $workflow, private ActivityRecorder $activity) {}

    /**
     * Testo su una riga (riassunti, etichette): senza a capo, caratteri di
     * controllo e inversioni di direzione (U+202A–U+202E, U+2066–U+2069) che
     * farebbero sembrare un titolo diverso da quello che è.
     */
    public static function singleLine(string $text): string
    {
        $text = (string) preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', '', $text);
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }

    /** Permesso richiesto per modificare un campo (null se il campo non è modificabile). */
    public static function fieldPermission(string $field): ?string
    {
        return self::FIELD_PERMISSIONS[$field] ?? null;
    }

    /**
     * Più modifiche dallo stesso modulo in una transazione, con una sola
     * notifica per ticket alla fine (vedi ActivityRecorder).
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function batch(\Closure $work): mixed
    {
        return $this->activity->batch($work);
    }

    /**
     * @param  array<string, mixed>  $data  project_id, summary, description, … (vedi FIELD_PERMISSIONS)
     * @param  list<int>  $attachmentIds  allegati già caricati dall'utente (immagini incollate)
     */
    public function create(User $actor, array $data, array $attachmentIds = []): Ticket
    {
        $project = Project::query()->findOrFail((int) $data['project_id']);
        $this->authorize(ProjectPermissions::can($actor, $project, 'tickets.report'));
        // I moduli inviano testo: da qui in poi i riferimenti sono numeri (o null).
        foreach (['category_id', 'handler_id', 'version_id', 'target_version_id'] as $field) {
            $data[$field] = self::reference($data[$field] ?? null);
        }

        $initial = $this->workflow->initial() ?? throw ValidationException::withMessages(['status' => __('Nessuno stato iniziale configurato.')]);
        $this->validateReferences($project, $data);

        if (! ProjectPermissions::can($actor, $project, 'tickets.assign')) {
            $data['handler_id'] = null;
        }
        if (! ProjectPermissions::can($actor, $project, 'due_date.update')) {
            unset($data['due_date']);
        }
        // Scadenza automatica per priorità (SLA), se non indicata.
        $slaHours = config('tracker.fields.due_hours_by_priority', [])[(int) ($data['priority'] ?? config('tracker.fields.default_priority'))] ?? null;
        if (($data['due_date'] ?? null) === null && is_numeric($slaHours) && (int) $slaHours > 0) {
            $data['due_date'] = now()->addHours((int) $slaHours);
        }
        // Un cliente limitato a una versione vede solo le anomalie di quella
        // versione: la sua segnalazione la riceve sempre, così non gli sparisce.
        $restricted = ProjectPermissions::restrictedVersionId($actor, $project);
        if ($restricted !== null && ! in_array($restricted, [$data['version_id'], $data['target_version_id']], true)) {
            $data['version_id'] = $restricted;
        }

        $ticket = DB::transaction(function () use ($actor, $data, $project, $initial, $attachmentIds): Ticket {
            $ticket = Ticket::query()->create([
                'project_id' => $project->id,
                'category_id' => $data['category_id'],
                'reporter_id' => $actor->id,
                'handler_id' => $data['handler_id'],
                'status_id' => $initial->id,
                'priority' => (int) ($data['priority'] ?? config('tracker.fields.default_priority')),
                'severity' => (int) ($data['severity'] ?? config('tracker.fields.default_severity')),
                'reproducibility' => (int) ($data['reproducibility'] ?? config('tracker.fields.default_reproducibility', 70)),
                'resolution' => (int) config('tracker.fields.default_resolution', 10),
                'summary' => self::singleLine((string) $data['summary']),
                'description' => self::text($data['description']),
                'steps_to_reproduce' => self::nullIfBlank($data['steps_to_reproduce'] ?? null),
                'additional_info' => self::nullIfBlank($data['additional_info'] ?? null),
                'version_id' => $data['version_id'],
                'target_version_id' => $data['target_version_id'],
                'due_date' => $data['due_date'] ?? null,
                'is_private' => (bool) ($data['is_private'] ?? config('tracker.fields.private_by_default')),
                'status_changed_at' => now(),
            ]);

            $this->history($ticket, $actor, 'created', null, null);
            $this->attachOnce($ticket->watchers(), $actor->id);
            $this->claimAttachments($actor, $ticket, null, $attachmentIds);

            return $ticket;
        });

        $this->activity->record(new TicketActivity('ticket_created', $ticket, $actor));

        return $ticket;
    }

    /**
     * Modifica dei campi. Solo i campi effettivamente cambiati finiscono in cronologia.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(User $actor, Ticket $ticket, array $changes): Ticket
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket));
        $applied = [];

        foreach ($changes as $field => $value) {
            if (! array_key_exists($field, self::FIELD_PERMISSIONS)) {
                throw new \InvalidArgumentException("Campo non modificabile: $field");
            }

            $value = match ($field) {
                'summary' => self::singleLine((string) $value),
                'steps_to_reproduce', 'additional_info' => self::nullIfBlank($value),
                'description' => self::text($value),
                'priority', 'severity', 'reproducibility', 'resolution', 'projection', 'eta' => (int) $value,
                'is_private', 'is_sticky' => (bool) $value,
                'due_date' => $value === null || $value === '' ? null : Carbon::parse((string) $value),
                // category_id, handler_id, version_id, target_version_id, fixed_in_version_id, project_id
                default => self::reference($value),
            };

            $current = $ticket->getAttribute($field);
            $same = $field === 'due_date'
                ? ($current === null || $value === null ? $current === $value : $current->equalTo($value))
                : $current === $value;

            if ($same) {
                continue;
            }

            $this->authorize(ProjectPermissions::can($actor, $ticket->project, self::FIELD_PERMISSIONS[$field]));
            $applied[$field] = [$current, $value];
        }

        if ($applied === []) {
            return $ticket;
        }
        // Mettere in primo piano resta possibile anche in sola lettura (bug_stick.php).
        if (array_keys($applied) !== ['is_sticky']) {
            $this->assertWritable($actor, $ticket);
        }

        $newProjectId = isset($applied['project_id']) && is_int($applied['project_id'][1]) ? $applied['project_id'][1] : null;
        $project = $newProjectId !== null ? Project::query()->whereKey($newProjectId)->firstOrFail() : $ticket->project;
        if (isset($applied['project_id'])) {
            $this->authorize(ProjectPermissions::can($actor, $project, 'tickets.report'));

            // Spostando l'anomalia, le versioni del vecchio progetto non valgono più e la
            // categoria resta solo se nel nuovo progetto ce n'è una con lo stesso nome.
            foreach (['version_id', 'target_version_id', 'fixed_in_version_id'] as $versionField) {
                if (! isset($applied[$versionField]) && $ticket->getAttribute($versionField) !== null) {
                    $applied[$versionField] = [$ticket->getAttribute($versionField), null];
                }
            }
            if (! isset($applied['category_id']) && $ticket->category_id !== null
                && ! Category::query()->forProject($project->id)->whereKey($ticket->category_id)->exists()) {
                $name = Category::query()->whereKey($ticket->category_id)->value('name');
                $applied['category_id'] = [$ticket->category_id, Category::query()->forProject($project->id)->where('name', $name)->value('id')];
            }
            // Chi non può lavorare nel nuovo progetto non resta assegnatario di un'anomalia che non vede.
            // Gli utenti disattivati restano: dicono chi se n'era occupato.
            $canWork = static fn (User $user): bool => ! $user->is_active || ProjectPermissions::can($user, $project, 'tickets.assign');
            $handler = $ticket->handler_id !== null ? User::query()->find($ticket->handler_id) : null;
            if (! isset($applied['handler_id']) && $handler instanceof User && ! $canWork($handler)) {
                $applied['handler_id'] = [$ticket->handler_id, null];
            }
            $leaving = $ticket->collaborators()->get()->reject($canWork);
        }
        $leaving ??= collect();
        // Si controllano solo i valori cambiati: un assegnatario già presente resta com'è.
        $this->validateReferences($project, array_map(fn (array $pair) => $pair[1], $applied));

        // Chi è limitato a una versione non può togliere all'anomalia quella versione
        // (non la vedrebbe più).
        $restricted = ProjectPermissions::restrictedVersionId($actor, $project);
        if ($restricted !== null) {
            $final = fn (string $field): mixed => array_key_exists($field, $applied) ? $applied[$field][1] : $ticket->getAttribute($field);
            if (! in_array($restricted, [$final('version_id'), $final('target_version_id'), $final('fixed_in_version_id')], true)) {
                throw ValidationException::withMessages(['version_id' => __('Puoi lavorare solo sulle anomalie della tua versione: lasciala indicata.')]);
            }
        }

        if (isset($applied['summary']) && $applied['summary'][1] === '') {
            throw ValidationException::withMessages(['summary' => __('Il riassunto è obbligatorio.')]);
        }

        DB::transaction(function () use ($actor, $ticket, $applied, $leaving): void {
            foreach ($applied as $field => [$old, $new]) {
                $ticket->setAttribute($field, $new);
                $this->history($ticket, $actor, $field, $this->describe($field, $old), $this->describe($field, $new));
            }

            $ticket->save();

            // Spostando l'anomalia, le etichette riservate al vecchio progetto non valgono più.
            if (isset($applied['project_id'])) {
                foreach ($ticket->tags()->whereNotNull('tags.project_id')->where('tags.project_id', '!=', $ticket->project_id)->get() as $tag) {
                    $ticket->tags()->detach($tag->id);
                    $this->history($ticket, $actor, 'tag_removed', $tag->name, null);
                }
                foreach ($leaving as $collaborator) {
                    $ticket->collaborators()->detach($collaborator->id);
                    $this->history($ticket, $actor, 'collaborator_removed', $collaborator->username, null);
                }
            }

            if (isset($applied['handler_id']) && $ticket->handler_id !== null) {
                $this->attachOnce($ticket->watchers(), $ticket->handler_id);
            }
        });

        $ticket->refresh();
        $this->activity->record(new TicketActivity('ticket_updated', $ticket, $actor, $applied));

        return $ticket;
    }

    /**
     * Valori dei campi personalizzati (custom_field_set_value). Servono il
     * permesso di scrittura del campo e il collegamento al progetto; con
     * $initial (segnalazione) non si scrive la cronologia, come nel vecchio tracker.
     *
     * @param  array<int, string|null>  $values  id del campo => valore già controllato da CustomFields::validate
     */
    public function setCustomFields(User $actor, Ticket $ticket, array $values, bool $initial = false): Ticket
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket));
        if ($values === []) {
            return $ticket;
        }

        if (! $initial) {
            $this->assertWritable($actor, $ticket);
        }
        $linked = CustomFields::forProject($ticket->project)->keyBy('id');
        $current = CustomFields::values($ticket->loadMissing('customValues'));
        $applied = [];

        foreach ($values as $id => $value) {
            $field = $linked->get($id);
            if (! $field instanceof CustomField) {
                throw ValidationException::withMessages(['custom_field_'.$id => __('Campo personalizzato non disponibile in questo progetto.')]);
            }
            $this->authorize(CustomFields::canWrite($actor, $ticket->project, $field));

            $old = $current[$id] ?? null;
            if ($old !== $value) {
                $applied[$id] = [$field, $old, $value];
            }
        }

        if ($applied === []) {
            return $ticket;
        }

        DB::transaction(function () use ($actor, $ticket, $applied, $initial): void {
            foreach ($applied as $id => [$field, $old, $new]) {
                if ($new === null) {
                    CustomFieldValue::query()->where('custom_field_id', $id)->where('ticket_id', $ticket->id)->delete();
                } else {
                    CustomFieldValue::query()->updateOrCreate(['custom_field_id' => $id, 'ticket_id' => $ticket->id], ['value' => $new]);
                }
                if (! $initial) {
                    $this->history($ticket, $actor, 'cf:'.$id, CustomFields::display($field, $old) ?: null, CustomFields::display($field, $new) ?: null);
                }
            }
            if (! $initial) {
                $ticket->touch();
            }
        });

        $ticket->unsetRelation('customValues');
        if (! $initial) {
            $this->activity->record(new TicketActivity('ticket_updated', $ticket, $actor,
                collect($applied)->mapWithKeys(fn (array $change, int $id): array => ['cf:'.$id => [$change[1], $change[2]]])->all()));
        }

        return $ticket;
    }

    /**
     * Promemoria (bug_reminder.php): una nota con i destinatari, che diventano
     * osservatori e ricevono subito l'email.
     *
     * @param  list<int>  $recipientIds
     */
    public function sendReminder(User $actor, Ticket $ticket, array $recipientIds, string $body, bool $private = false): TicketNote
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'tickets.remind'));
        $this->assertWritable($actor, $ticket);
        $body = self::text($body);
        if (trim($body) === '') {
            throw ValidationException::withMessages(['bugnote_text' => __('Scrivi il testo del promemoria.')]);
        }

        $recipients = User::query()->whereIn('id', $recipientIds)->where('is_active', true)->get()
            ->filter(fn (User $u) => ProjectPermissions::canViewTicket($u, $ticket) && ProjectPermissions::can($u, $ticket->project, 'tickets.assign'));
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages(['to' => __('Nessun promemoria può essere inviato')]);
        }
        if ($private && ! ProjectPermissions::canViewPrivateNotes($actor, $ticket->project)) {
            $private = false;
        }

        $note = DB::transaction(function () use ($actor, $ticket, $recipients, $body, $private): TicketNote {
            $note = TicketNote::query()->create([
                'ticket_id' => $ticket->id, 'user_id' => $actor->id, 'body' => $body, 'is_private' => $private,
                'note_type' => 'reminder', 'note_attr' => '|'.$recipients->pluck('id')->implode('|').'|',
            ]);
            $this->history($ticket, $actor, 'note_added', null, '~'.$note->id);
            foreach ($recipients as $recipient) {
                $this->attachOnce($ticket->watchers(), $recipient->id);
            }

            return $note;
        });

        if (config('tracker.notifications.enabled')) {
            Notification::send($recipients, new TicketNotification(
                $ticket, 'reminder', __('Memorandum da :name', ['name' => NotifyTicketParticipants::displayName($actor)]), NotifyTicketParticipants::displayName($actor), $note->id,
            ));
        }

        return $note;
    }

    /**
     * Assegnazione (bug_assign del vecchio tracker): con auto_set_status_to_assigned,
     * un'anomalia in uno stato precedente ad «assegnata» passa in «assegnata».
     */
    public function assign(User $actor, Ticket $ticket, ?int $handlerId): Ticket
    {
        return $this->batch(fn (): Ticket => $this->assignNow($actor, $ticket, $handlerId));
    }

    private function assignNow(User $actor, Ticket $ticket, ?int $handlerId): Ticket
    {
        $ticket = $this->setHandler($actor, $ticket, $handlerId);
        $handlerId = $ticket->handler_id;

        $assigned = Status::query()->where('key', 'assigned')->where('is_active', true)->first();
        if ($handlerId !== null && $assigned !== null && $ticket->status_id !== $assigned->id && self::comesBefore($ticket->status, $assigned)) {
            $old = $ticket->status;
            DB::transaction(function () use ($actor, $ticket, $assigned, $old): void {
                $ticket->status_id = $assigned->id;
                $ticket->status_changed_at = now();
                $ticket->save();
                $this->history($ticket, $actor, 'status', $old->key, $assigned->key);
            });
            $ticket->refresh();
            $this->activity->record(new TicketActivity('ticket_updated', $ticket, $actor, ['status_id' => [$old->id, $assigned->id]]));
        }

        return $ticket;
    }

    /**
     * Cambia l'assegnatario senza toccare lo stato: se è assente e ha un sostituto
     * che può lavorare sull'anomalia, va al sostituto.
     */
    public function setHandler(User $actor, Ticket $ticket, ?int $handlerId): Ticket
    {
        // Qui e non solo in update(), che non controlla nulla se l'assegnatario resta lo stesso.
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'tickets.assign'));

        $replaced = null;
        $handler = $handlerId !== null ? User::query()->find($handlerId) : null;
        if ($handler instanceof User && $handler->isAbsent() && $handler->substitute_id !== null && $handlerId !== $actor->id) {
            $substitute = User::query()->where('is_active', true)->find($handler->substitute_id);
            if ($substitute instanceof User && ProjectPermissions::can($substitute, $ticket->project, 'tickets.assign') && ProjectPermissions::canViewTicket($substitute, $ticket)) {
                $replaced = [$handler->username, $substitute->username];
                $handlerId = $substitute->id;
            }
        }

        return $this->batch(function () use ($actor, $ticket, $handlerId, $replaced): Ticket {
            if ($replaced !== null) {
                $this->history($ticket, $actor, 'absence_substitute', ...$replaced);
            }

            return $this->update($actor, $ticket, ['handler_id' => $handlerId]);
        });
    }

    /**
     * Ordine degli stati come i valori numerici del vecchio tracker (legacy_id), o la
     * posizione per gli stati creati in Tracker.
     */
    public static function comesBefore(Status $a, Status $b): bool
    {
        return $a->legacy_id !== null && $b->legacy_id !== null ? $a->legacy_id < $b->legacy_id : $a->position < $b->position;
    }

    public function changeStatus(User $actor, Ticket $ticket, Status $to): Ticket
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket));

        if ($ticket->status_id === $to->id) {
            return $ticket;
        }

        $role = ProjectPermissions::roleIn($actor, $ticket->project);
        if (! $this->workflow->canMove($actor, $ticket->status, $to, $role)) {
            throw ValidationException::withMessages(['status' => __('Non puoi portare il ticket in «:status».', ['status' => $to->label()])]);
        }

        // In sola lettura si può solo chiudere o riaprire (BUG_UPDATE_TYPE_CLOSE/REOPEN).
        if ($to->type === StatusType::Resolved && self::isReadOnly($actor, $ticket)) {
            $this->assertWritable($actor, $ticket);
        }

        $old = $ticket->status;
        // Riapertura (da risolta/chiusa a uno stato aperto): reopen_bug_threshold,
        // o il segnalatore stesso come allow_reporter_reopen del vecchio tracker.
        $reopening = $old->type !== StatusType::Open && $to->type === StatusType::Open;
        if ($reopening && ! self::canReopen($actor, $ticket)) {
            throw ValidationException::withMessages(['status' => __('Non puoi riaprire questa anomalia.')]);
        }
        $this->assertRequiredFields($actor, $ticket, $to);
        $reopened = (int) config('tracker.fields.reopen_resolution', 30);
        $changes = ['status_id' => [$old->id, $to->id]];

        DB::transaction(function () use ($actor, $ticket, $to, $old, $reopening, $reopened, &$changes): void {
            $ticket->status_id = $to->id;
            $ticket->status_changed_at = now();
            $this->history($ticket, $actor, 'status', $old->key, $to->key);
            // Come bug_reopen del vecchio tracker: la risoluzione diventa «riaperta».
            if ($reopening && $ticket->resolution !== $reopened) {
                $this->history($ticket, $actor, 'resolution', $this->describe('resolution', $ticket->resolution), $this->describe('resolution', $reopened));
                $changes['resolution'] = [$ticket->resolution, $reopened];
                $ticket->resolution = $reopened;
            }
            $ticket->save();
        });

        $ticket->refresh();
        $this->activity->record(new TicketActivity('ticket_updated', $ticket, $actor, $changes));

        return $ticket;
    }

    /**
     * Campi personalizzati obbligatori alla risoluzione o alla chiusura: vale per ogni
     * via (pagina, modulo, azioni di gruppo, API, assistenti AI, Git). In sola lettura
     * non si possono compilare, quindi non si chiedono.
     */
    private function assertRequiredFields(User $actor, Ticket $ticket, Status $to): void
    {
        $context = CustomFields::statusContext($to);
        if ($context === null || self::isReadOnly($actor, $ticket)) {
            return;
        }

        $values = CustomFields::values($ticket->load('customValues'));
        $errors = [];
        foreach (CustomFields::editable($actor, $ticket->project, $context) as $field) {
            if (CustomFields::required($field, $context) && ($values[$field->id] ?? '') === '') {
                $errors[CustomFields::inputName($field)] = __('Per passare a «:status» compila il campo obbligatorio «:field» nella pagina «Cambia stato».', ['status' => $to->label(), 'field' => $field->name]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Anomalia in sola lettura (bug_is_readonly): da risolta in su
     * (bug_readonly_status_threshold) per chi non ha tickets.update_readonly
     * (update_readonly_bug_threshold). Restano possibili chiusura e riapertura.
     */
    public static function isReadOnly(User $actor, Ticket $ticket): bool
    {
        return self::isReadOnlyType($ticket->status->type) && ! ProjectPermissions::can($actor, $ticket->project, 'tickets.update_readonly');
    }

    /** Tipi di stato in sola lettura (tracker.fields.readonly_from). */
    public static function isReadOnlyType(StatusType $type): bool
    {
        return match (config('tracker.fields.readonly_from', 'resolved')) {
            'resolved' => $type !== StatusType::Open,
            'closed' => $type === StatusType::Closed,
            default => false,
        };
    }

    private function assertWritable(User $actor, Ticket $ticket): void
    {
        if (self::isReadOnly($actor, $ticket)) {
            throw new AuthorizationException(__('L\'anomalia :id è in sola lettura: va riaperta per modificarla.', ['id' => $ticket->displayId()]));
        }
    }

    public static function canReopen(User $actor, Ticket $ticket): bool
    {
        return ProjectPermissions::can($actor, $ticket->project, 'tickets.reopen')
            || ($ticket->reporter_id === $actor->id && (bool) config('tracker.fields.allow_reporter_reopen', true)
                && ProjectPermissions::canViewTicket($actor, $ticket));
    }

    /**
     * @param  list<int>  $attachmentIds
     */
    public function addNote(User $actor, Ticket $ticket, string $body, bool $private = false, array $attachmentIds = [], bool $withStatusChange = false, int $minutes = 0): TicketNote
    {
        if ($minutes > 0) {
            $this->authorize(TimeTracking::canTrack($actor, $ticket->project));
        }
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'notes.add'));
        $body = self::text($body);
        // La nota scritta chiudendo o riaprendo l'anomalia è ammessa anche in sola lettura.
        if (! $withStatusChange) {
            $this->assertWritable($actor, $ticket);
        }

        if (trim($body) === '') {
            throw ValidationException::withMessages(['body' => __('Scrivi il testo della nota.')]);
        }

        // Una nota privata la può scrivere solo chi può leggerle.
        if ($private && ! ProjectPermissions::canViewPrivateNotes($actor, $ticket->project)) {
            $private = false;
        }

        $note = DB::transaction(function () use ($actor, $ticket, $body, $private, $attachmentIds, $minutes): TicketNote {
            $note = TicketNote::query()->create([
                'ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'body' => $body,
                'is_private' => $private,
                'time_minutes' => max(0, $minutes),
            ]);

            $this->history($ticket, $actor, 'note_added', null, '~'.$note->id);
            $ticket->touch();
            $this->attachOnce($ticket->watchers(), $actor->id);
            $this->claimAttachments($actor, $ticket, $note, $attachmentIds);

            return $note;
        });

        $this->activity->record(new TicketActivity('note_added', $ticket, $actor, note: $note));

        return $note;
    }

    public function updateNote(User $actor, TicketNote $note, string $body, bool $private): TicketNote
    {
        $this->authorize(ProjectPermissions::canEditNote($actor, $note));
        $this->assertWritable($actor, $note->ticket);
        $body = self::text($body);

        if (trim($body) === '') {
            throw ValidationException::withMessages(['body' => __('Scrivi il testo della nota.')]);
        }

        if ($private && ! ProjectPermissions::canViewPrivateNotes($actor, $note->ticket->project)) {
            $private = $note->is_private;
        }

        if ($note->body !== $body || $note->is_private !== $private) {
            DB::transaction(function () use ($actor, $note, $body, $private): void {
                // Come bug_revision_add del vecchio tracker: alla prima modifica si salva anche
                // il testo originale, poi ogni nuova versione.
                if ($note->body !== $body) {
                    if (! $note->revisions()->exists()) {
                        $note->revisions()->create(['user_id' => $note->user_id, 'body' => $note->body, 'created_at' => $note->created_at]);
                    }
                    $note->revisions()->create(['user_id' => $actor->id, 'body' => $body, 'created_at' => now()]);
                }
                $note->update(['body' => $body, 'is_private' => $private]);
                $this->history($note->ticket, $actor, 'note_edited', null, '~'.$note->id);
            });
        }

        return $note;
    }

    public function deleteNote(User $actor, TicketNote $note): void
    {
        $this->authorize(ProjectPermissions::canEditNote($actor, $note));
        $this->assertWritable($actor, $note->ticket);

        // Gli allegati della nota se ne vanno con lei: senza nota diventerebbero
        // allegati dell'anomalia, visibili anche a chi non vedeva la nota privata.
        $files = $note->attachments()->get();
        DB::transaction(function () use ($actor, $note, $files): void {
            $this->history($note->ticket, $actor, 'note_deleted', '~'.$note->id, null);
            foreach ($files as $file) {
                $this->history($note->ticket, $actor, 'file_deleted', $file->filename, null);
                $file->delete();
            }
            $note->delete();
        });
        DB::afterCommit(static function () use ($files): void {
            foreach ($files as $file) {
                Storage::disk(AttachmentStore::disk())->delete($file->path);
            }
        });
    }

    public function delete(User $actor, Ticket $ticket, AttachmentStore $store): void
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'tickets.delete'));

        DB::transaction(function () use ($ticket, $store): void {
            foreach ($ticket->attachments()->get() as $attachment) {
                $store->delete($attachment);
            }
            Audit::log('ticket.deleted', $ticket, ['summary' => $ticket->summary, 'project_id' => $ticket->project_id]);
            $ticket->delete();
        });
    }

    /**
     * $ticket è la sorgente della relazione ($ticket «madre di»/«duplicato di» $other).
     * $from: l'anomalia dalla cui pagina si aggiunge (per il permesso), se diversa.
     */
    public function addRelation(User $actor, Ticket $ticket, Ticket $other, string $type, ?Ticket $from = null): void
    {
        $from ??= $ticket;
        $this->authorize(ProjectPermissions::can($actor, $from->project, 'tickets.update')
            && ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::canViewTicket($actor, $other));
        $this->assertWritable($actor, $from);

        if (! array_key_exists($type, TicketRelation::TYPES) || $ticket->id === $other->id) {
            throw ValidationException::withMessages(['relation' => __('Relazione non valida.')]);
        }

        $exists = TicketRelation::query()
            ->where(fn ($q) => $q->where('source_id', $ticket->id)->where('target_id', $other->id))
            ->orWhere(fn ($q) => $q->where('source_id', $other->id)->where('target_id', $ticket->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['relation' => __('I due ticket sono già collegati.')]);
        }

        try {
            DB::transaction(function () use ($actor, $ticket, $other, $type): void {
                TicketRelation::query()->create(['source_id' => $ticket->id, 'target_id' => $other->id, 'type' => $type]);
                // Come il vecchio tracker la relazione compare nella cronologia di entrambe le anomalie.
                $this->history($ticket, $actor, 'relation_added', null, TicketRelation::TYPES[$type][0].' #'.$other->id);
                $this->history($other, $actor, 'relation_added', null, TicketRelation::TYPES[$type][1].' #'.$ticket->id);
                $ticket->touch();
                $other->touch();
            });
        } catch (UniqueConstraintViolationException) {
            // Doppio clic: la richiesta simultanea ha già creato il legame.
            throw ValidationException::withMessages(['relation' => __('I due ticket sono già collegati.')]);
        }
    }

    public function removeRelation(User $actor, Ticket $ticket, TicketRelation $relation): void
    {
        $this->authorize(ProjectPermissions::can($actor, $ticket->project, 'tickets.update')
            && in_array($ticket->id, [$relation->source_id, $relation->target_id], true));
        $this->assertWritable($actor, $ticket);

        $isSource = $relation->source_id === $ticket->id;
        $other = Ticket::query()->findOrFail($isSource ? $relation->target_id : $relation->source_id);
        $labels = TicketRelation::TYPES[$relation->type] ?? ['', ''];
        DB::transaction(function () use ($actor, $ticket, $other, $relation, $labels, $isSource): void {
            $relation->delete();
            // Come il vecchio tracker, e come alla creazione, in entrambe le cronologie.
            $this->history($ticket, $actor, 'relation_removed', trim($labels[$isSource ? 0 : 1].' #'.$other->id), null);
            $this->history($other, $actor, 'relation_removed', trim($labels[$isSource ? 1 : 0].' #'.$ticket->id), null);
            $ticket->touch();
            $other->touch();
        });
    }

    /**
     * Salva un file sull'anomalia (o su una sua nota). I permessi si controllano prima
     * di scrivere: un file rifiutato non resta né su disco né nel database.
     */
    public function attach(User $actor, Ticket $ticket, UploadedFile $file, AttachmentStore $store, ?TicketNote $note = null): Attachment
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'notes.add')
            && ProjectPermissions::can($actor, $ticket->project, 'attachments.upload'));
        $this->assertWritable($actor, $ticket);

        return DB::transaction(function () use ($actor, $ticket, $file, $store, $note): Attachment {
            $attachment = $store->store($file, $actor, $ticket, $note);
            $this->history($ticket, $actor, 'file_added', null, $attachment->filename);
            $ticket->touch();

            return $attachment;
        });
    }

    public function deleteAttachment(User $actor, Attachment $attachment, AttachmentStore $store): void
    {
        $ticket = $attachment->ticket;
        $this->authorize($ticket !== null && ProjectPermissions::canViewTicket($actor, $ticket)
            // I propri allegati, o quelli di tutti con delete_attachments_threshold.
            && (($attachment->user_id === $actor->id && ProjectPermissions::can($actor, $ticket->project, 'attachments.upload'))
                || ProjectPermissions::can($actor, $ticket->project, 'attachments.delete')));
        assert($ticket !== null);
        $this->assertWritable($actor, $ticket);

        DB::transaction(function () use ($actor, $ticket, $attachment, $store): void {
            $this->history($ticket, $actor, 'file_deleted', $attachment->filename, null);
            $store->delete($attachment);
        });
    }

    /**
     * Copia l'anomalia in un progetto (bug_copy del vecchio tracker): campi, note con le
     * loro date, allegati ed etichette; lo stato riparte da quello iniziale.
     */
    public function copy(User $actor, Ticket $ticket, Project $project, AttachmentStore $store): Ticket
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket));

        return $this->batch(fn (): Ticket => $this->copyNow($actor, $ticket, $project, $store));
    }

    private function copyNow(User $actor, Ticket $ticket, Project $project, AttachmentStore $store): Ticket
    {
        $copy = $this->create($actor, [
            'project_id' => $project->id,
            'category_id' => $ticket->category_id !== null && Category::query()->forProject($project->id)->whereKey($ticket->category_id)->exists() ? $ticket->category_id : null,
            'priority' => $ticket->priority,
            'severity' => $ticket->severity,
            'reproducibility' => $ticket->reproducibility,
            'summary' => $ticket->summary,
            'description' => $ticket->description,
            'steps_to_reproduce' => $ticket->steps_to_reproduce,
            'additional_info' => $ticket->additional_info,
            'is_private' => $ticket->is_private,
        ]);

        DB::transaction(function () use ($ticket, $copy, $actor, $store): void {
            $notes = [];
            foreach (ProjectPermissions::visibleNotes($actor, $ticket)->get() as $note) {
                // Con la data originale: la conversazione resta leggibile in ordine.
                $copied = (new TicketNote)->forceFill(['ticket_id' => $copy->id, 'user_id' => $note->user_id, 'body' => $note->body, 'is_private' => $note->is_private,
                    'created_at' => $note->created_at, 'updated_at' => $note->updated_at]);
                $copied->save();
                $notes[$note->id] = $copied;
            }
            // Solo gli allegati dell'anomalia e delle note copiate (quelle che chi copia può leggere).
            $files = [];
            foreach ($ticket->attachments()->get() as $attachment) {
                $note = $notes[$attachment->note_id ?? 0] ?? null;
                if ($attachment->note_id === null || $note !== null) {
                    $files[$attachment->id] = $store->copy($attachment, $copy, $note?->id)?->id;
                }
            }
            $this->relinkFiles($copy, ['description', 'steps_to_reproduce', 'additional_info'], $files);
            foreach ($notes as $note) {
                $this->relinkFiles($note, ['body'], $files);
            }
            // Le etichette di un progetto non si usano negli altri.
            foreach ($ticket->tags()->usableIn($copy->project_id)->get() as $tag) {
                $copy->tags()->syncWithoutDetaching([$tag->id => ['user_id' => $actor->id, 'created_at' => now()]]);
            }
            // I campi personalizzati collegati anche al progetto di destinazione, tra quelli che
            // chi copia può leggere nell'originale (il ruolo può cambiare da un progetto all'altro).
            $linked = CustomFields::forProject($copy->project)->pluck('id')
                ->intersect(CustomFields::readable($actor, $ticket->project)->pluck('id'))->all();
            foreach ($ticket->customValues()->whereIn('custom_field_id', $linked)->get() as $value) {
                CustomFieldValue::query()->create(['custom_field_id' => $value->custom_field_id, 'ticket_id' => $copy->id, 'value' => $value->value]);
            }
            $this->history($copy, $actor, 'copied_from', null, '#'.$ticket->id);
            $this->history($ticket, $actor, 'copied_to', null, '#'.$copy->id);
        });

        return $copy;
    }

    /**
     * Le immagini incollate nel testo (/attachments/123) devono puntare ai file copiati:
     * chi legge la copia può non vedere l'originale, che può anche essere eliminato.
     *
     * @param  list<string>  $fields
     * @param  array<int, int|null>  $files  allegato originale => copia
     */
    private function relinkFiles(Ticket|TicketNote $model, array $fields, array $files): void
    {
        foreach ($fields as $field) {
            $text = $model->getAttribute($field);
            if (is_string($text) && $text !== '') {
                $model->setAttribute($field, preg_replace_callback('#(?<=/attachments/)\d+#', static fn (array $m): string => (string) ($files[(int) $m[0]] ?? $m[0]), $text) ?? $text);
            }
        }
        if ($model->isDirty()) {
            $model->timestamps = false;
            $model->save();
            $model->timestamps = true;
        }
    }

    /**
     * Assegna le etichette scritte separate da virgola, creando quelle nuove
     * (tag_attach_threshold / tag_create_threshold).
     */
    public function attachTags(User $actor, Ticket $ticket, string $names): void
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ProjectPermissions::can($actor, $ticket->project, 'tags.attach'));

        $names = array_values(array_unique(array_filter(array_map(fn (string $n): string => mb_substr(self::singleLine($n), 0, 100), explode(',', $names)))));
        foreach ($names as $name) {
            // Un'etichetta è una parola chiave: niente markup che possa sembrare HTML.
            if (preg_match('/[<>"`]/u', $name) === 1) {
                throw ValidationException::withMessages(['tag_string' => __('L\'etichetta «:tag» contiene caratteri non ammessi (< > " `).', ['tag' => $name])]);
            }
        }

        DB::transaction(function () use ($actor, $ticket, $names): void {
            foreach ($names as $name) {
                $tag = Tag::query()->firstOrCreate(['name' => $name], ['user_id' => $actor->id]);
                // Le etichette di un progetto non si usano negli altri.
                if ($tag->project_id !== null && $tag->project_id !== $ticket->project_id) {
                    throw ValidationException::withMessages(['tag_string' => __('L\'etichetta «:tag» appartiene a un altro progetto.', ['tag' => $tag->name])]);
                }
                if ($this->attachOnce($ticket->tags(), $tag->id, ['user_id' => $actor->id, 'created_at' => now()])) {
                    $this->history($ticket, $actor, 'tag_added', null, $tag->name);
                }
            }
            $ticket->touch();
        });
    }

    /**
     * Toglie un'etichetta: chi l'ha messa (tags.attach) o tags.detach.
     */
    public function detachTag(User $actor, Ticket $ticket, Tag $tag): void
    {
        $attachedBy = $ticket->tags()->whereKey($tag->id)->first()?->pivot?->getAttribute('user_id');
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && (
            ProjectPermissions::can($actor, $ticket->project, 'tags.detach')
            || ((int) $attachedBy === $actor->id && ProjectPermissions::can($actor, $ticket->project, 'tags.attach'))
        ));

        $ticket->tags()->detach($tag->id);
        $this->history($ticket, $actor, 'tag_removed', $tag->name, null);
        $ticket->touch();
    }

    /**
     * Aggiunge o toglie un altro utente dagli osservatori (monitor_add_others).
     */
    public function setMonitor(User $actor, Ticket $ticket, User $user, bool $monitor): void
    {
        $self = $actor->id === $user->id;
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && ($self
            ? ProjectPermissions::can($actor, $ticket->project, 'tickets.monitor')
            : ProjectPermissions::can($actor, $ticket->project, 'tickets.monitor_others')));

        if ($monitor && ! ProjectPermissions::canViewTicket($user, $ticket)) {
            throw ValidationException::withMessages(['username' => __('L\'utente non può vedere questa anomalia.')]);
        }

        $exists = $ticket->watchers()->whereKey($user->id)->exists();
        if ($monitor && ! $exists) {
            if ($this->attachOnce($ticket->watchers(), $user->id)) {
                $this->history($ticket, $actor, 'monitor_added', null, $user->username);
            }
        } elseif (! $monitor && $exists) {
            $ticket->watchers()->detach($user->id);
            $this->history($ticket, $actor, 'monitor_removed', $user->username, null);
        }
    }

    /** Voto «+1» (richiesta del vecchio tracker e Redmine): uno per utente, si toglie ripremendo. */
    public function toggleVote(User $actor, Ticket $ticket): bool
    {
        $this->authorize(ProjectPermissions::canViewTicket($actor, $ticket) && $ticket->reporter_id !== $actor->id);
        if ($ticket->voters()->whereKey($actor->id)->exists()) {
            $ticket->voters()->detach($actor->id);

            return false;
        }
        $this->attachOnce($ticket->voters(), $actor->id, ['created_at' => now()]);

        return true;
    }

    /**
     * Collaboratori: lavorano all'anomalia con l'assegnatario, ricevono gli
     * avvisi come osservatori. Servono gli stessi permessi dell'assegnazione.
     */
    public function setCollaborator(User $actor, Ticket $ticket, User $user, bool $add): void
    {
        $this->authorize(ProjectPermissions::can($actor, $ticket->project, 'tickets.assign'));
        $this->assertWritable($actor, $ticket);
        if ($add && (! ProjectPermissions::canViewTicket($user, $ticket) || ! ProjectPermissions::can($user, $ticket->project, 'tickets.assign'))) {
            throw ValidationException::withMessages(['collaborator' => __(':name non può lavorare su questa anomalia.', ['name' => $user->username])]);
        }
        $present = $ticket->collaborators()->whereKey($user->id)->exists();
        if ($present === $add) {
            return;
        }

        $changed = DB::transaction(function () use ($actor, $ticket, $user, $add): bool {
            if ($add) {
                // Già aggiunto da una richiesta simultanea: niente doppia cronologia né doppio avviso.
                if (! $this->attachOnce($ticket->collaborators(), $user->id)) {
                    return false;
                }
                $this->attachOnce($ticket->watchers(), $user->id);
            } else {
                $ticket->collaborators()->detach($user->id);
            }
            $this->history($ticket, $actor, $add ? 'collaborator_added' : 'collaborator_removed', $add ? null : $user->username, $add ? $user->username : null);
            $ticket->touch();

            return true;
        });
        if ($add && $changed) {
            $this->activity->record(new TicketActivity('ticket_updated', $ticket, $actor, ['collaborator' => [null, $user->id]]));
        }
    }

    public function toggleWatch(User $actor, Ticket $ticket): bool
    {
        $watching = $ticket->watchers()->whereKey($actor->id)->exists();
        $this->setMonitor($actor, $ticket, $actor, ! $watching);

        return ! $watching;
    }

    /**
     * Testo leggibile di un valore per la cronologia.
     */
    public function describe(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'handler_id' => User::query()->whereKey($value)->value('username'),
            'category_id' => Category::query()->whereKey($value)->value('name'),
            'version_id', 'target_version_id', 'fixed_in_version_id' => ProjectVersion::query()->whereKey($value)->value('name'),
            'project_id' => Project::query()->whereKey($value)->value('name'),
            'status_id' => Status::query()->find((int) $value)?->label(),
            // In italiano, come le altre etichette: le traduce HistoryLabels quando le mostra.
            'priority' => config('tracker.fields.priorities')[(int) $value] ?? (string) $value,
            'severity' => config('tracker.fields.severities')[(int) $value] ?? (string) $value,
            'reproducibility' => config('tracker.fields.reproducibilities')[(int) $value] ?? (string) $value,
            'resolution' => config('tracker.fields.resolutions')[(int) $value] ?? (string) $value,
            'projection' => config('tracker.fields.projections')[(int) $value] ?? (string) $value,
            'eta' => config('tracker.fields.etas')[(int) $value] ?? (string) $value,
            'is_private' => $value ? 'privato' : 'pubblico',
            'is_sticky' => $value ? 'Sì' : 'No',
            'due_date' => $value instanceof Carbon ? (string) LocalTime::format($value, 'Y-m-d') : (string) $value,
            'description', 'steps_to_reproduce', 'additional_info' => '(testo modificato)',
            default => (string) $value,
        };
    }

    /**
     * Aggiunge una riga alla tabella di collegamento se manca, senza errore 500 se
     * una richiesta simultanea (doppio clic) l'ha appena aggiunta. True se l'ha aggiunta questa.
     *
     * @param  BelongsToMany<covariant Model, Ticket>  $relation
     * @param  array<string, mixed>  $extra
     */
    private function attachOnce(BelongsToMany $relation, int $id, array $extra = []): bool
    {
        return DB::table($relation->getTable())->insertOrIgnore([
            $relation->getForeignPivotKeyName() => $relation->getParent()->getKey(),
            $relation->getRelatedPivotKeyName() => $id,
        ] + $extra) > 0;
    }

    private function history(Ticket $ticket, User $actor, string $field, ?string $old, ?string $new): void
    {
        TicketHistory::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
            'created_at' => now(),
        ]);
    }

    /**
     * Collega al ticket gli allegati caricati prima (immagini incollate nel modulo).
     *
     * @param  list<int>  $ids
     */
    private function claimAttachments(User $actor, Ticket $ticket, ?TicketNote $note, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Attachment::query()
            ->whereIn('id', $ids)
            ->where('user_id', $actor->id)
            ->where(fn ($q) => $q->whereNull('ticket_id')->orWhere('ticket_id', $ticket->id))
            ->whereNull('note_id')
            ->update(['ticket_id' => $ticket->id, 'note_id' => $note?->id]);
    }

    /**
     * Categoria, versioni e assegnatario devono appartenere al progetto.
     *
     * @param  array<string, mixed>  $data
     */
    private function validateReferences(Project $project, array $data): void
    {
        $errors = [];

        if (! empty($data['category_id']) && ! Category::query()->forProject($project->id)->whereKey($data['category_id'])->exists()) {
            $errors['category_id'] = __('Categoria non valida per il progetto.');
        }

        foreach (['version_id', 'target_version_id', 'fixed_in_version_id'] as $field) {
            if (! empty($data[$field]) && ! ProjectVersion::query()->where('project_id', $project->id)->whereKey($data[$field])->exists()) {
                $errors[$field] = __('Versione non valida per il progetto.');
            }
        }

        // Come nel vecchio tracker si assegna solo a chi può gestire le anomalie del progetto (handle_bug_threshold).
        if (! empty($data['handler_id']) && ! ProjectPermissions::usersAllowedIn([$project->id], 'tickets.assign')->contains('id', (int) $data['handler_id'])) {
            $errors['handler_id'] = __('L\'utente non può gestire le anomalie di questo progetto.');
        }

        foreach (['reproducibility' => 'reproducibilities', 'resolution' => 'resolutions', 'projection' => 'projections', 'eta' => 'etas'] as $field => $list) {
            if (isset($data[$field]) && ! array_key_exists((int) $data[$field], (array) config('tracker.fields.'.$list))) {
                $errors[$field] = __('Valore non valido.');
            }
        }

        if (isset($data['priority']) && ! array_key_exists((int) $data['priority'], Fields::priorities())) {
            $errors['priority'] = __('Priorità non valida.');
        }

        if (isset($data['severity']) && ! array_key_exists((int) $data['severity'], Fields::severities())) {
            $errors['severity'] = __('Gravità non valida.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Riferimento a un'altra riga: numero, o null se vuoto o zero («nessuno» nei moduli). */
    private static function reference(mixed $value): ?int
    {
        return ((int) (is_scalar($value) ? $value : 0)) ?: null;
    }

    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException(__('Operazione non consentita.'));
        }
    }

    private static function nullIfBlank(mixed $value): ?string
    {
        $value = $value === null ? null : self::text($value);

        return $value === null || trim($value) === '' ? null : $value;
    }

    /**
     * A capo sempre «\n»: i browser inviano «\r\n», e senza questa conversione
     * ogni salvataggio del modulo risultava una modifica del testo (cronologia e notifiche).
     */
    public static function text(mixed $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $value);
    }
}
