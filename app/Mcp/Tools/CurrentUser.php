<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Restituisce l\'utente per conto del quale agisci: nome utente, nome, ruolo e permessi.')]
#[IsReadOnly]
#[IsIdempotent]
final class CurrentUser extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        return Response::structured([
            'username' => $user->username,
            'name' => $user->name,
            'role' => $user->role,
            'role_label' => $user->roleLabel(),
            'permissions' => array_values(array_filter(
                Roles::PERMISSIONS,
                fn (string $permission): bool => $user->hasPermission($permission),
            )),
        ]);
    }

    /**
     * @return array<string, never>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
