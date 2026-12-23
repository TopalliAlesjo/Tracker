<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Fields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Carbon\CarbonInterface;

/**
 * Oggetti JSON nello stesso formato dell'API REST del vecchio tracker (api/rest), così
 * i client esistenti (es. client esistenti) funzionano anche con Tracker.
 * «name» è il nome inglese del vecchio tracker, «label» l'etichetta mostrata.
 */
final class RestJson
{
    /** Nomi delle enumerazioni del vecchio tracker (config_defaults_inc.php). */
    public const NAMES = [
        'priorities' => [10 => 'none', 20 => 'low', 30 => 'normal', 40 => 'high', 50 => 'urgent', 60 => 'immediate'],
        'severities' => [10 => 'feature', 20 => 'trivial', 30 => 'text', 40 => 'tweak', 50 => 'minor', 60 => 'major', 70 => 'crash', 80 => 'block'],
        'reproducibilities' => [10 => 'always', 30 => 'sometimes', 50 => 'random', 70 => 'have not tried', 90 => 'unable to reproduce', 100 => 'N/A'],
        'resolutions' => [10 => 'open', 20 => 'fixed', 30 => 'reopened', 40 => 'unable to reproduce', 50 => 'not fixable', 60 => 'duplicate', 70 => 'not a bug', 80 => 'suspended', 90 => 'wont fix'],
        'projections' => [10 => 'none', 30 => 'tweak', 50 => 'minor fix', 70 => 'major rework', 90 => 'redesign'],
        'etas' => [10 => 'none', 20 => '< 1 day', 30 => '2-3 days', 40 => '< 1 week', 50 => '< 1 month', 60 => '> 1 month'],
    ];

    /** Livelli di accesso del vecchio tracker per ciascun ruolo. */
    private const ACCESS_LEVELS = ['viewer' => 10, 'reporter' => 25, 'updater' => 40, 'developer' => 55, 'manager' => 70, 'administrator' => 90];

    /** Tipi di relazione del vecchio tracker: [id, nome] dal lato sorgente e dal lato destinazione. */
    private const RELATIONS = [
        'duplicate_of' => [[0, 'duplicate-of'], [4, 'has-duplicate']],
        'related' => [[1, 'related-to'], [1, 'related-to']],
        'parent_of' => [[2, 'parent-of'], [3, 'child-of']],
    ];

    /** @return array<string, mixed>|null */
    public static function user(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        // L'email solo a sé stessi e a chi gestisce gli utenti, come nel profilo (show_user_email_threshold).
        $viewer = auth()->user();
        $showEmail = $viewer instanceof User && ($viewer->id === $user->id || $viewer->hasPermission('users.manage'));

        return ['id' => $user->id, 'name' => $user->username, 'real_name' => $user->name] + ($showEmail ? ['email' => $user->email] : []);
    }

    /**
     * users/me: l'utente del token con livello di accesso e progetti visibili.
     *
     * @return array<string, mixed>
     */
    public static function me(User $user): array
    {
        $account = $user->preferences['account'] ?? [];

        return self::user($user) + [
            'language' => $user->preferredLocale(),
            'timezone' => is_array($account) && is_string($account['timezone'] ?? null) ? $account['timezone'] : (string) config('tracker.general.timezone', 'Europe/Rome'),
            'access_level' => ['id' => self::ACCESS_LEVELS[$user->role] ?? 0, 'name' => $user->role, 'label' => Roles::label($user->role)],
            'created_at' => self::date($user->created_at),
            'projects' => ProjectPermissions::visibleProjectList($user)
                ->map(fn (Project $project): array => ['id' => $project->id, 'name' => $project->name])->values()->all(),
        ];
    }

    /** Nomi inglesi degli stati di progetto del vecchio tracker. */
    private const PROJECT_STATUSES = [10 => 'development', 30 => 'release', 50 => 'stable', 70 => 'obsolete'];

    /**
     * projects: progetto con categorie, versioni e campi personalizzati leggibili.
     *
     * @return array<string, mixed>
     */
    public static function project(User $viewer, Project $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'status' => ['id' => $project->status, 'name' => self::PROJECT_STATUSES[$project->status] ?? (string) $project->status, 'label' => __(Project::STATUSES[$project->status] ?? '')],
            'description' => (string) $project->description,
            'enabled' => $project->is_active,
            'view_state' => self::viewState($project->is_private),
            'parent' => $project->parent_id !== null ? ['id' => $project->parent_id] : null,
            'categories' => Category::query()->forProject($project->id)->orderBy('name')->get()
                ->map(fn (Category $c): array => ['id' => $c->id, 'name' => $c->name, 'project' => ['id' => $c->project_id ?? 1]])->values()->all(),
            'versions' => $project->versions
                ->map(fn ($v): array => [
                    'id' => $v->id, 'name' => $v->name, 'description' => (string) $v->description,
                    'released' => $v->is_released, 'obsolete' => $v->is_obsolete, 'timestamp' => self::date($v->released_at),
                ])->values()->all(),
            'custom_fields' => CustomFields::readable($viewer, $project)
                ->map(fn (CustomField $f): array => [
                    'id' => $f->id, 'name' => $f->name, 'type' => $f->type, 'default_value' => (string) $f->default_value,
                    'possible_values' => (string) $f->possible_values, 'valid_regexp' => (string) $f->valid_regexp,
                    'length_min' => $f->length_min, 'length_max' => $f->length_max,
                    'display_report' => $f->display_report, 'display_update' => $f->display_update,
                    'display_resolved' => $f->display_resolved, 'display_closed' => $f->display_closed,
                    'require_report' => $f->require_report, 'require_update' => $f->require_update,
                    'require_resolved' => $f->require_resolved, 'require_closed' => $f->require_closed,
                ])->values()->all(),
        ];
    }

    /**
     * @param  bool  $full  con note, allegati, relazioni ed etichette (dettaglio)
     * @return array<string, mixed>
     */
    public static function issue(User $viewer, Ticket $ticket, bool $full = true): array
    {
        $data = [
            'id' => $ticket->id,
            'summary' => $ticket->summary,
            'description' => $ticket->description,
            'steps_to_reproduce' => (string) $ticket->steps_to_reproduce,
            'additional_information' => (string) $ticket->additional_info,
            'project' => ['id' => $ticket->project->id, 'name' => $ticket->project->name],
            'category' => $ticket->category === null ? null : ['id' => $ticket->category->id, 'name' => $ticket->category->name],
            'reporter' => self::user($ticket->reporter),
            'handler' => self::user($ticket->handler),
            'status' => self::status($ticket->status),
            'resolution' => self::enum('resolutions', $ticket->resolution),
            'view_state' => self::viewState($ticket->is_private),
            'priority' => self::enum('priorities', $ticket->priority),
            'severity' => self::enum('severities', $ticket->severity),
            'reproducibility' => self::enum('reproducibilities', $ticket->reproducibility),
            'projection' => self::enum('projections', $ticket->projection),
            'eta' => self::enum('etas', $ticket->eta),
            'sticky' => $ticket->is_sticky,
            'version' => $ticket->version === null ? null : ['id' => $ticket->version->id, 'name' => $ticket->version->name],
            'target_version' => $ticket->targetVersion === null ? null : ['id' => $ticket->targetVersion->id, 'name' => $ticket->targetVersion->name],
            'fixed_in_version' => $ticket->fixedInVersion === null ? null : ['id' => $ticket->fixedInVersion->id, 'name' => $ticket->fixedInVersion->name],
            'due_date' => self::date($ticket->due_date),
            'created_at' => self::date($ticket->created_at),
            'updated_at' => self::date($ticket->updated_at),
        ];

        // Come il vecchio tracker: i campi collegati al progetto che l'utente può leggere, anche vuoti.
        $values = CustomFields::values($ticket);
        $data['custom_fields'] = CustomFields::readable($viewer, $ticket->project)
            ->map(fn (CustomField $field): array => ['field' => ['id' => $field->id, 'name' => $field->name], 'value' => (string) ($values[$field->id] ?? '')])
            ->values()->all();

        if (! $full) {
            return $data;
        }

        $notes = ProjectPermissions::visibleNotes($viewer, $ticket)->with(['user', 'attachments.user'])->get();
        $noteIds = $notes->pluck('id')->all();

        $data['attachments'] = $ticket->attachments
            ->filter(fn (Attachment $a): bool => $a->note_id === null || in_array($a->note_id, $noteIds, true))
            ->map(fn (Attachment $a): array => self::file($a))->values()->all();
        $data['notes'] = $notes->map(fn (TicketNote $note): array => self::note($note))->all();
        $data['relationships'] = self::relationships($viewer, $ticket);
        $data['tags'] = $ticket->tags->map(fn ($tag): array => ['id' => $tag->id, 'name' => $tag->name])->values()->all();

        return $data;
    }

    /** @return array<string, mixed> */
    public static function note(TicketNote $note): array
    {
        return [
            'id' => $note->id,
            'reporter' => self::user($note->user),
            'text' => $note->body,
            'view_state' => self::viewState($note->is_private),
            'attachments' => $note->attachments->map(fn (Attachment $a): array => self::file($a))->values()->all(),
            'type' => $note->note_type === 'reminder' ? 'reminder' : 'note',
            'created_at' => self::date($note->created_at),
            'updated_at' => self::date($note->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function file(Attachment $attachment, ?string $content = null): array
    {
        $data = [
            'id' => $attachment->id,
            'reporter' => self::user($attachment->user),
            'created_at' => self::date($attachment->created_at),
            'filename' => $attachment->filename,
            'size' => $attachment->size,
            'content_type' => $attachment->mime ?? 'application/octet-stream',
        ];

        return $content === null ? $data : $data + ['content' => base64_encode($content)];
    }

    /** @return list<array<string, mixed>> */
    private static function relationships(User $viewer, Ticket $ticket): array
    {
        $relations = TicketRelation::query()->where('source_id', $ticket->id)->orWhere('target_id', $ticket->id)
            ->with(['source.status', 'source.handler', 'target.status', 'target.handler'])->orderBy('id')->get();
        $visible = ProjectPermissions::visibleTickets($viewer)
            ->whereIn('tickets.id', $relations->flatMap(fn (TicketRelation $r) => [$r->source_id, $r->target_id])->all())
            ->pluck('tickets.id')->all();

        $rows = [];
        foreach ($relations as $relation) {
            $isSource = $relation->source_id === $ticket->id;
            $other = $isSource ? $relation->target : $relation->source;
            if (! in_array($other->id, $visible, true)) {
                continue;
            }
            [$id, $name] = self::RELATIONS[$relation->type][$isSource ? 0 : 1] ?? [1, 'related-to'];
            $rows[] = [
                'id' => $relation->id,
                'type' => ['id' => $id, 'name' => $name, 'label' => __(TicketRelation::TYPES[$relation->type][$isSource ? 0 : 1] ?? $name)],
                'issue' => [
                    'id' => $other->id,
                    'summary' => $other->summary,
                    'status' => self::status($other->status),
                    'resolution' => self::enum('resolutions', $other->resolution),
                    'handler' => self::user($other->handler),
                ],
            ];
        }

        return $rows;
    }

    /** @return array{id: int, name: string, label: string, color: string} */
    private static function status(Status $status): array
    {
        return ['id' => $status->id, 'name' => $status->key, 'label' => $status->label(), 'color' => $status->color];
    }

    /** @return array{id: int, name: string, label: string} */
    private static function enum(string $field, int $value): array
    {
        /** @var array<int, string> $labels */
        $labels = Fields::labels($field);

        return ['id' => $value, 'name' => self::NAMES[$field][$value] ?? (string) $value, 'label' => $labels[$value] ?? (string) $value];
    }

    /** @return array{id: int, name: string, label: string} */
    private static function viewState(bool $private): array
    {
        return $private ? ['id' => 50, 'name' => 'private', 'label' => __('privato')] : ['id' => 10, 'name' => 'public', 'label' => __('pubblico')];
    }

    private static function date(?CarbonInterface $date): ?string
    {
        return $date?->toIso8601String();
    }
}
