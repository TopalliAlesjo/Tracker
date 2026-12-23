<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Fields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $category_id
 * @property int $reporter_id
 * @property int|null $handler_id
 * @property int $status_id
 * @property int $priority
 * @property int $severity
 * @property int $reproducibility
 * @property int $resolution
 * @property int $projection
 * @property int $eta
 * @property bool $is_sticky
 * @property string $summary
 * @property string $description
 * @property string|null $steps_to_reproduce
 * @property string|null $additional_info
 * @property int|null $version_id
 * @property int|null $target_version_id
 * @property int|null $fixed_in_version_id
 * @property Carbon|null $due_date
 * @property bool $is_private
 * @property Carbon|null $status_changed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Project $project
 * @property-read Category|null $category
 * @property-read User $reporter
 * @property-read User|null $handler
 * @property-read Status $status
 * @property-read ProjectVersion|null $version
 * @property-read ProjectVersion|null $targetVersion
 * @property-read ProjectVersion|null $fixedInVersion
 */
#[Fillable([
    'id', 'project_id', 'category_id', 'reporter_id', 'handler_id', 'status_id', 'priority', 'severity', 'reproducibility', 'resolution', 'projection', 'eta', 'is_sticky',
    'summary', 'description', 'steps_to_reproduce', 'additional_info',
    'version_id', 'target_version_id', 'fixed_in_version_id', 'due_date', 'is_private', 'status_changed_at',
    'created_at', 'updated_at',
])]
class Ticket extends Model
{
    protected $attributes = ['is_private' => false, 'is_sticky' => false, 'reproducibility' => 70, 'resolution' => 10, 'projection' => 10, 'eta' => 10];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'severity' => 'integer',
            'reproducibility' => 'integer',
            'resolution' => 'integer',
            'projection' => 'integer',
            'eta' => 'integer',
            'is_sticky' => 'boolean',
            'is_private' => 'boolean',
            'due_date' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_id');
    }

    /** @return BelongsTo<Status, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /** @return BelongsTo<ProjectVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class, 'version_id');
    }

    /** @return BelongsTo<ProjectVersion, $this> */
    public function targetVersion(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class, 'target_version_id');
    }

    /** @return BelongsTo<ProjectVersion, $this> */
    public function fixedInVersion(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class, 'fixed_in_version_id');
    }

    /** @return HasMany<TicketNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<TicketHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(TicketHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('created_at');
    }

    /** @return HasMany<CustomFieldValue, $this> */
    public function customValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'ticket_tag')->withPivot(['user_id', 'created_at'])->orderBy('name');
    }

    /**
     * Numero come lo mostra il vecchio tracker: 7 cifre con zeri iniziali (0000123).
     */
    public function displayId(): string
    {
        return self::formatId($this->id);
    }

    /** Codice leggibile «PRJ-120» se il progetto ha un codice, altrimenti null. */
    public function key(): ?string
    {
        $code = $this->project->code;

        return $code !== null && $code !== '' ? $code.'-'.$this->id : null;
    }

    public static function formatId(int $id): string
    {
        return str_pad((string) $id, 7, '0', STR_PAD_LEFT);
    }

    /** @return BelongsToMany<User, $this> */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_watchers');
    }

    /**
     * Voti «+1».
     *
     * @return BelongsToMany<User, $this>
     */
    public function voters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_votes')->withPivot('created_at');
    }

    /**
     * Collaboratori oltre all'assegnatario.
     *
     * @return BelongsToMany<User, $this>
     */
    public function collaborators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_collaborators')->orderBy('name');
    }

    public function priorityLabel(): string
    {
        return Fields::priorityLabel($this->priority);
    }

    public function severityLabel(): string
    {
        return Fields::severityLabel($this->severity);
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null && $this->due_date->isPast() && $this->status->type->value === 'open';
    }

    public function url(): string
    {
        return route('tickets.show', $this);
    }
}
