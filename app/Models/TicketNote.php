<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ticket_id
 * @property int $user_id
 * @property string $body
 * @property bool $is_private
 * @property string $note_type
 * @property string|null $note_attr
 * @property int $time_minutes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Ticket $ticket
 * @property-read User $user
 */
#[Fillable(['id', 'ticket_id', 'user_id', 'body', 'is_private', 'note_type', 'note_attr', 'time_minutes', 'created_at', 'updated_at'])]
class TicketNote extends Model
{
    protected $attributes = ['is_private' => false, 'note_type' => 'note', 'note_attr' => null, 'time_minutes' => 0];

    /**
     * Destinatari di un promemoria.
     *
     * @return list<int>
     */
    public function reminderRecipients(): array
    {
        return array_values(array_map('intval', array_filter(explode('|', (string) $this->note_attr))));
    }

    protected function casts(): array
    {
        return ['is_private' => 'boolean', 'time_minutes' => 'integer'];
    }

    /**
     * Versioni del testo, dalla più vecchia alla più recente.
     *
     * @return HasMany<NoteRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(NoteRevision::class, 'note_id')->orderBy('created_at')->orderBy('id');
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'note_id');
    }
}
