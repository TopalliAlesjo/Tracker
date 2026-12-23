<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * view_user_page.php: dati di un utente. L'email solo a chi gestisce gli
 * utenti ($g_show_user_email_threshold); un cliente vede solo chi lavora sui suoi progetti.
 */
final class UserProfileController extends Controller
{
    public function __invoke(Request $request, User $user): View
    {
        $viewer = $request->user();
        assert($viewer instanceof User);

        if (! ProjectPermissions::isUnrestricted($viewer) && $viewer->id !== $user->id) {
            $projectIds = ProjectPermissions::visibleProjectList($viewer)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $shared = ProjectPermissions::usersAllowedIn($projectIds)->contains('id', $user->id);
            abort_unless($shared, 404);
        }

        return view('users.show', [
            'title' => __('Informazioni utente'),
            'shown' => $user,
            'showEmail' => $viewer->hasPermission('users.manage') || $viewer->id === $user->id,
            'role' => Roles::label($user->role),
            'canManage' => $viewer->hasPermission('users.manage'),
        ]);
    }
}
