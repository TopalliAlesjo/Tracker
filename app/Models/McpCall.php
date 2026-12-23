<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una chiamata all'endpoint MCP (tools/call, tools/list, initialize…).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $token_id
 * @property string $method
 * @property string|null $tool
 * @property bool $ok
 * @property string|null $error
 * @property int $duration_ms
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'token_id', 'method', 'tool', 'ok', 'error', 'duration_ms', 'created_at'])]
class McpCall extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'duration_ms' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
