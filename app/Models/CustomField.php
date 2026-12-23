<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Campo personalizzato (custom_field_table del vecchio tracker).
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property string|null $possible_values
 * @property string|null $default_value
 * @property string|null $valid_regexp
 * @property int $length_min
 * @property int $length_max
 * @property string $read_role
 * @property string $write_role
 * @property bool $display_report
 * @property bool $display_update
 * @property bool $display_resolved
 * @property bool $display_closed
 * @property bool $require_report
 * @property bool $require_update
 * @property bool $require_resolved
 * @property bool $require_closed
 * @property int|null $legacy_id
 */
#[Fillable([
    'name', 'type', 'possible_values', 'default_value', 'valid_regexp', 'length_min', 'length_max', 'read_role', 'write_role',
    'display_report', 'display_update', 'display_resolved', 'display_closed',
    'require_report', 'require_update', 'require_resolved', 'require_closed', 'legacy_id',
])]
class CustomField extends Model
{
    protected $attributes = [
        'length_min' => 0, 'length_max' => 0, 'read_role' => 'viewer', 'write_role' => 'reporter',
        'display_report' => true, 'display_update' => true, 'display_resolved' => false, 'display_closed' => false,
        'require_report' => false, 'require_update' => false, 'require_resolved' => false, 'require_closed' => false,
    ];

    protected function casts(): array
    {
        return [
            'length_min' => 'integer', 'length_max' => 'integer',
            'display_report' => 'boolean', 'display_update' => 'boolean', 'display_resolved' => 'boolean', 'display_closed' => 'boolean',
            'require_report' => 'boolean', 'require_update' => 'boolean', 'require_resolved' => 'boolean', 'require_closed' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'custom_field_project')->withPivot('sequence');
    }

    /**
     * @return HasMany<CustomFieldValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /**
     * Valori possibili per liste, caselle e pulsanti («a|b|c»).
     *
     * @return list<string>
     */
    public function options(): array
    {
        return array_values(array_filter(array_map('trim', explode('|', (string) $this->possible_values)), fn (string $v): bool => $v !== ''));
    }
}
