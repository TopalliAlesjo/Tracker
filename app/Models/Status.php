<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StatusType;
use App\Support\Color;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property array<string, string|null> $labels
 * @property string $color
 * @property StatusType $type
 * @property int $position
 * @property bool $is_initial
 * @property bool $is_active
 * @property int|null $legacy_id
 */
#[Fillable(['key', 'labels', 'color', 'type', 'position', 'is_initial', 'is_active', 'legacy_id'])]
class Status extends Model
{
    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'type' => StatusType::class,
            'position' => 'integer',
            'is_initial' => 'boolean',
            'is_active' => 'boolean',
            'legacy_id' => 'integer',
        ];
    }

    /**
     * Stati in cui si può passare da questo.
     *
     * @return BelongsToMany<Status, $this>
     */
    public function nextStatuses(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'status_transitions', 'from_status_id', 'to_status_id');
    }

    /**
     * Ruoli che possono portare un ticket in questo stato.
     *
     * @return HasMany<StatusRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(StatusRole::class);
    }

    /**
     * @param  Builder<Status>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function label(?string $locale = null): string
    {
        return Locales::pick($this->labels, $locale) ?? $this->key;
    }

    public function textColor(): string
    {
        return Color::readableTextOn($this->color);
    }
}
