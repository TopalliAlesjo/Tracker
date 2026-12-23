<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Filtro dell'elenco ticket salvato da un utente. «is_default» = la sua vista iniziale.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property array<string, mixed> $criteria
 * @property bool $is_default
 * @property bool $is_public
 * @property int|null $project_id
 * @property-read User $user
 */
#[Fillable(['user_id', 'project_id', 'name', 'criteria', 'is_default', 'is_public'])]
class SavedFilter extends Model
{
    protected function casts(): array
    {
        return ['criteria' => 'array', 'is_default' => 'boolean', 'is_public' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Filtri che l'utente può usare: i suoi e quelli pubblici, del progetto
     * corrente o di tutti i progetti (filter_db_get_available_queries).
     *
     * @return Builder<SavedFilter>
     */
    public static function availableTo(User $user, ?int $projectId): Builder
    {
        return self::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('is_public', true))
            ->where(fn ($q) => $q->whereNull('project_id')->when($projectId !== null, fn ($p) => $p->orWhere('project_id', $projectId)))
            ->orderBy('name');
    }
}
