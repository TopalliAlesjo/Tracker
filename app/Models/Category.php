<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $project_id
 * @property string $name
 */
#[Fillable(['project_id', 'name'])]
class Category extends Model
{
    /**
     * Categorie disponibili in un progetto: le sue e quelle comuni.
     *
     * @param  Builder<Category>  $query
     */
    public function scopeForProject(Builder $query, int $projectId): void
    {
        // Le categorie comuni valgono solo se il progetto le eredita (inherit_global_categories).
        $query->where(fn (Builder $q) => $q->where('project_id', $projectId)->orWhere(fn (Builder $global) => $global
            ->whereNull('project_id')
            ->whereExists(fn ($p) => $p->from('projects')->where('projects.id', $projectId)->where('projects.inherit_global_categories', true))))
            ->orderBy('name');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * category_full_name() del vecchio tracker: il nome, preceduto da «[progetto] »
     * se la categoria è di un altro progetto o comune a tutti.
     */
    public function fullName(int $ticketProjectId): string
    {
        if ($this->project_id === $ticketProjectId) {
            return $this->name;
        }

        $project = $this->project_id === null ? __('Tutti i progetti') : (string) Project::query()->whereKey($this->project_id)->value('name');

        return '['.$project.'] '.$this->name;
    }
}
