<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relazione tra due ticket. Tipi: related, duplicate_of, parent_of.
 *
 * @property int $id
 * @property int $source_id
 * @property int $target_id
 * @property string $type
 * @property-read Ticket $source
 * @property-read Ticket $target
 */
#[Fillable(['id', 'source_id', 'target_id', 'type'])]
class TicketRelation extends Model
{
    /**
     * Tipo => [descrizione dal lato sorgente, descrizione dal lato destinazione]
     * (relationship_get_description_src_side / _dest_side del vecchio tracker).
     */
    public const TYPES = [
        'related' => ['in relazione con', 'in relazione con'],
        'duplicate_of' => ['duplicato di', 'duplicata da'],
        'parent_of' => ['madre di', 'figlia di'],
    ];

    /**
     * Valori della tendina «Questa anomalia è» (rel_type del vecchio tracker):
     * numero => [tipo, true se questa anomalia è la sorgente].
     */
    public const LEGACY_TYPES = [
        2 => ['parent_of', true],
        3 => ['parent_of', false],
        0 => ['duplicate_of', true],
        4 => ['duplicate_of', false],
        1 => ['related', true],
    ];

    public $timestamps = false;

    /** @return BelongsTo<Ticket, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'source_id');
    }

    /** @return BelongsTo<Ticket, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'target_id');
    }
}
