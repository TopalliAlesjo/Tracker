<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suggerimenti per «@» nelle note: utenti attivi il cui nome utente o una
 * parola del nome inizia con quanto scritto.
 */
final class MentionSuggestionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Gli stessi caratteri riconosciuti come menzione (niente % per LIKE).
            'q' => ['nullable', 'string', 'max:50', 'regex:/^[\pL\pN_.\- ]*$/u'],
            'project' => ['nullable', 'integer'],
        ]);

        $me = $request->user();
        assert($me instanceof User);

        $query = User::query()->where('is_active', true);

        $term = trim((string) ($data['q'] ?? ''));
        $like = $term;
        if ($term !== '') {
            $query->where(fn (Builder $q) => $q
                ->where('username', 'like', $like.'%')
                ->orWhere('name', 'like', $like.'%')
                ->orWhere('name', 'like', '% '.$like.'%'));
        }

        // Si suggeriscono solo persone che vedono il progetto della nota; senza
        // progetto, un cliente vede solo chi lavora sui suoi progetti.
        $projectIds = null;
        if (isset($data['project'])) {
            $project = Project::query()->find((int) $data['project']);
            if ($project === null || ! ProjectPermissions::canAccess($me, $project)) {
                return response()->json([]);
            }
            $projectIds = [$project->id];
        } elseif (! ProjectPermissions::isUnrestricted($me)) {
            $projectIds = $me->projects()->pluck('projects.id')->all();
        }

        if ($projectIds !== null) {
            $query->where(fn (Builder $q) => $q
                ->where('all_projects', true)
                ->orWhereIn('role', self::rolesWithAllPermissions())
                ->orWhereHas('projects', fn (Builder $p) => $p->whereIn('projects.id', $projectIds)));
        }

        $users = $query
            ->orderByRaw('case when username like ? then 0 else 1 end', [$like.'%'])
            ->orderBy('username')
            ->limit((int) config('tracker.users.mention_suggestions', 8))
            ->get(['username', 'name']);

        return response()->json($users->map(fn (User $user): array => ['username' => $user->username, 'name' => $user->name])->values());
    }

    /**
     * @return list<string>
     */
    private static function rolesWithAllPermissions(): array
    {
        return array_values(array_filter(Roles::keys(), static fn (string $role): bool => Roles::allows($role, '*')));
    }
}
