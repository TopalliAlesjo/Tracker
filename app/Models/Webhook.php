<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Webhook in uscita (Gestisci → Webhook).
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $format json | slack | teams
 * @property string|null $secret
 * @property list<string> $events
 * @property int|null $project_id
 * @property bool $is_active
 * @property int|null $last_status
 * @property string|null $last_error
 * @property Carbon|null $last_called_at
 */
#[Fillable(['name', 'url', 'format', 'secret', 'events', 'project_id', 'is_active', 'last_status', 'last_error', 'last_called_at'])]
#[Hidden(['secret'])]
class Webhook extends Model
{
    /** Eventi che si possono inviare. */
    public const EVENTS = [
        'ticket_created' => 'Anomalia creata',
        'ticket_updated' => 'Anomalia modificata (stato, assegnazione, campi)',
        'note_added' => 'Nota aggiunta (solo le note pubbliche)',
    ];

    public const FORMATS = ['json' => 'JSON (con firma HMAC)', 'slack' => 'Slack / Mattermost (testo)', 'teams' => 'Microsoft Teams (scheda)'];

    protected $attributes = ['format' => 'json', 'secret' => null, 'project_id' => null, 'is_active' => true, 'last_status' => null, 'last_error' => null, 'last_called_at' => null];

    protected function casts(): array
    {
        return ['events' => 'array', 'is_active' => 'boolean', 'secret' => 'encrypted', 'last_called_at' => 'datetime', 'last_status' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
