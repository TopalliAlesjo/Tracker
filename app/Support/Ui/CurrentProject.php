<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;

/**
 * Progetto scelto nel selettore della barra in alto (nel vecchio tracker: cookie del
 * progetto e preferenza «progetto predefinito»). Null = «Tutti i progetti».
 *
 * Resta salvato sull'utente, così vale anche nelle sessioni successive.
 */
final class CurrentProject
{
    public static function get(?User $user): ?Project
    {
        if ($user === null || $user->current_project_id === null) {
            return null;
        }

        return $user->is_active ? ProjectPermissions::visibleProjectList($user)->firstWhere('id', $user->current_project_id) : null;
    }

    public static function id(?User $user): ?int
    {
        return self::get($user)?->id;
    }

    public static function set(User $user, ?int $projectId): void
    {
        if ($projectId !== null) {
            $project = Project::query()->findOrFail($projectId);
            abort_unless(ProjectPermissions::canAccess($user, $project), 404);
        }

        $user->forceFill(['current_project_id' => $projectId])->save();
    }

    /**
     * Permesso nel progetto corrente, o nel ruolo generale con «Tutti i
     * progetti» (come access_has_project_level del vecchio tracker).
     */
    public static function can(User $user, string $permission): bool
    {
        $project = self::get($user);

        return $project !== null
            ? ProjectPermissions::can($user, $project, $permission)
            : Roles::allows($user->role, $permission);
    }

    /**
     * Permesso in almeno un progetto visibile (access_has_any_project_level).
     */
    public static function canAny(User $user, string $permission): bool
    {
        if (Roles::allows($user->role, $permission)) {
            return true;
        }

        return ProjectPermissions::visibleProjectList($user)
            ->contains(fn (Project $project): bool => ProjectPermissions::can($user, $project, $permission));
    }
}
