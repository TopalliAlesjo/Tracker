<?php

use App\Http\Controllers\Api\RestController;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\RestApiToken;
use Illuminate\Support\Facades\Route;

/*
 * API REST compatibile con quella del vecchio tracker, sotto /api/rest.
 * Autenticazione: «Authorization: <token>» (o «Bearer <token>») con un token
 * creato da «Assistenti AI». Ogni chiamata ha i permessi dell'utente del token.
 */
Route::middleware([EnsureInstalled::class, RestApiToken::class, 'auth:sanctum', 'ability:api,mcp', 'can:mcp.use', 'throttle:mcp'])
    ->group(function (): void {
        Route::get('users/me', [RestController::class, 'me']);
        Route::get('issues', [RestController::class, 'index']);
        Route::get('issues/{issue}', [RestController::class, 'show'])->whereNumber('issue');
        Route::post('issues/{issue}/notes', [RestController::class, 'addNote'])->whereNumber('issue');
        Route::post('issues/{issue}/files', [RestController::class, 'addFiles'])->whereNumber('issue');
        Route::get('issues/{issue}/files', [RestController::class, 'files'])->whereNumber('issue');
        Route::get('issues/{issue}/files/{file}', [RestController::class, 'files'])->whereNumber(['issue', 'file']);
        Route::get('projects', [RestController::class, 'projects']);
        Route::get('projects/{project}', [RestController::class, 'project'])->whereNumber('project');
        Route::post('issues', [RestController::class, 'store']);
        Route::patch('issues/{issue}', [RestController::class, 'update'])->whereNumber('issue');
        Route::delete('issues/{issue}', [RestController::class, 'destroy'])->whereNumber('issue');
        Route::post('issues/{issue}/tags', [RestController::class, 'addTags'])->whereNumber('issue');
        Route::delete('issues/{issue}/tags/{tag}', [RestController::class, 'removeTag'])->whereNumber(['issue', 'tag']);
        Route::post('issues/{issue}/relationships', [RestController::class, 'addRelationship'])->whereNumber('issue');
        Route::delete('issues/{issue}/relationships/{relationship}', [RestController::class, 'removeRelationship'])->whereNumber(['issue', 'relationship']);
        Route::post('issues/{issue}/monitors', [RestController::class, 'addMonitors'])->whereNumber('issue');
    });
