<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property int|null $legacy_id
 * @property int|null $parent_id
 * @property bool $is_private
 * @property int $status
 * @property bool $inherit_global_categories
 * @property string|null $code
 * @property-read Project|null $parent
 */
#[Fillable(['name', 'description', 'is_active', 'legacy_id', 'parent_id', 'is_private', 'status', 'inherit_global_categories', 'code'])]
class Project extends Model
{
    protected $attributes = ['is_active' => true, 'is_private' => false, 'status' => 10, 'inherit_global_categories' => true, 'code' => null];

    /** Stati del progetto (project_status_enum_string). */
    public const STATUSES = [10 => 'sviluppo', 30 => 'rilascio', 50 => 'stabile', 70 => 'obsoleto'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'legacy_id' => 'integer',
            'parent_id' => 'integer',
            'is_private' => 'boolean',
            'status' => 'integer',
            'inherit_global_categories' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'parent_id');
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Project::class, 'parent_id')->orderBy('name');
    }

    /**
     * @return HasMany<ProjectVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ProjectVersion::class)->orderBy('name');
    }

    /**
     * Campi personalizzati collegati, nell'ordine scelto per il progetto.
     *
     * @return BelongsToMany<CustomField, $this>
     */
    public function customFields(): BelongsToMany
    {
        return $this->belongsToMany(CustomField::class, 'custom_field_project')->withPivot('sequence')
            ->orderBy('custom_field_project.sequence')->orderBy('custom_fields.name');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('name');
    }

    /**
     * Utenti assegnati esplicitamente (i clienti). Gli interni con
     * «tutti i progetti» non compaiono qui.
     *
     * @return BelongsToMany<User, $this, ProjectAccess>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(ProjectAccess::class)
            ->withPivot(['id', 'role', 'can_view_private_notes', 'only_own_tickets', 'version_id'])
            ->withTimestamps();
    }
}
