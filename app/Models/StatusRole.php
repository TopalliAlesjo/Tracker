<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $status_id
 * @property string $role
 */
#[Fillable(['status_id', 'role'])]
class StatusRole extends Model
{
    public $timestamps = false;
}
