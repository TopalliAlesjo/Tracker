<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Accesso di un utente a un progetto, con le sue limitazioni.
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property string|null $role
 * @property bool $can_view_private_notes
 * @property bool $only_own_tickets
 * @property int|null $version_id
 */
class ProjectAccess extends Pivot
{
    protected $table = 'project_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'can_view_private_notes' => 'boolean',
            'only_own_tickets' => 'boolean',
            'version_id' => 'integer',
        ];
    }
}
