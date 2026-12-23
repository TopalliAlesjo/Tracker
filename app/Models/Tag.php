<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Etichetta (tag del vecchio tracker), comune a tutti i progetti.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $description
 * @property int|null $project_id
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'name', 'description', 'project_id'])]
class Tag extends Model
{
    protected $attributes = ['project_id' => null];

    /**
     * Etichette usabili in un progetto: quelle comuni e quelle del progetto.
     *
     * @param  Builder<Tag>  $query
     * @return Builder<Tag>
     */
    public function scopeUsableIn(Builder $query, ?int $projectId): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('project_id')->when($projectId !== null, fn ($p) => $p->orWhere('project_id', $projectId)));
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Ticket, $this> */
    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_tag')->withPivot(['user_id', 'created_at']);
    }
}
