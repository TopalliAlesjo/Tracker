<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una modifica di un ticket: campo, valore precedente e nuovo (testo leggibile).
 *
 * @property int $id
 * @property int $ticket_id
 * @property int|null $user_id
 * @property string $field
 * @property string|null $old_value
 * @property string|null $new_value
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read Ticket|null $ticket
 */
#[Fillable(['ticket_id', 'user_id', 'field', 'old_value', 'new_value', 'created_at'])]
class TicketHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ticket_history';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
