<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valore di un campo personalizzato per un'anomalia (custom_field_string_table).
 * Liste multiple e caselle si salvano come nel vecchio tracker: «|a|b|».
 *
 * @property int $id
 * @property int $custom_field_id
 * @property int $ticket_id
 * @property string $value
 */
#[Fillable(['custom_field_id', 'ticket_id', 'value'])]
class CustomFieldValue extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<CustomField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomField::class, 'custom_field_id');
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
