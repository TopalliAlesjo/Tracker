<?php

declare(strict_types=1);

namespace App\Support\System;

use App\Models\Tag;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Database\Eloquent\Builder;

/**
 * Etichette che un utente trova in Gestisci → Etichette: quelle comuni e quelle
 * dei progetti che può aprire. I nomi degli altri progetti non devono uscire.
 */
final class ManagedTags
{
    /**
     * @return Builder<Tag>
     */
    public static function query(User $user): Builder
    {
        $query = Tag::query();
        if (ProjectPermissions::isUnrestricted($user)) {
            return $query;
        }
        $projects = ProjectPermissions::visibleProjectList($user)->modelKeys();

        return $query->where(fn (Builder $q) => $q->whereNull('tags.project_id')->orWhereIn('tags.project_id', $projects));
    }
}
