<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una versione del testo di una nota (bug_revision_table del vecchio tracker).
 *
 * @property int $id
 * @property int $note_id
 * @property int|null $user_id
 * @property string $body
 * @property int|null $legacy_id
 * @property Carbon|null $created_at
 * @property-read TicketNote $note
 * @property-read User|null $user
 */
#[Fillable(['note_id', 'user_id', 'body', 'legacy_id', 'created_at'])]
class NoteRevision extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<TicketNote, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(TicketNote::class, 'note_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
