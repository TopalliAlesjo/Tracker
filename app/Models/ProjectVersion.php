<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property bool $is_released
 * @property string|null $description
 * @property Carbon|null $released_at
 * @property bool $is_obsolete
 */
#[Fillable(['project_id', 'name', 'is_released', 'description', 'released_at', 'is_obsolete'])]
class ProjectVersion extends Model
{
    protected $attributes = ['is_released' => false, 'is_obsolete' => false];

    protected function casts(): array
    {
        return ['is_released' => 'boolean', 'released_at' => 'date', 'is_obsolete' => 'boolean'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
