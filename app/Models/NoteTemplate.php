<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Testo predefinito da inserire nelle note (risposte frequenti ai clienti).
 * user_id null = condiviso; project_id null = tutti i progetti.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $project_id
 * @property string $name
 * @property string $body
 */
#[Fillable(['user_id', 'project_id', 'name', 'body'])]
class NoteTemplate extends Model
{
    protected $attributes = ['user_id' => null, 'project_id' => null];

    /**
     * I propri e quelli condivisi, per il progetto (o per tutti i progetti).
     *
     * @param  Builder<NoteTemplate>  $query
     * @return Builder<NoteTemplate>
     */
    public function scopeAvailableTo(Builder $query, User $user, ?int $projectId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where(fn (Builder $q) => $q->whereNull('project_id')->when($projectId !== null, fn (Builder $p) => $p->orWhere('project_id', $projectId)))
            ->orderBy('name');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
