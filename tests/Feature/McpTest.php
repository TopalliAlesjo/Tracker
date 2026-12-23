<?php

use App\Mcp\Tools\CurrentUser;
use App\Mcp\Tools\ListStatuses;
use App\Mcp\TrackerServer;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => installTracker());

/**
 * Chiamata JSON-RPC all'endpoint /mcp, come la fa un client MCP.
 */
function mcpCall(?string $token, string $method, array $params = []): TestResponse
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = "Bearer $token";
    }

    return test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], $headers);
}

it('rifiuta le richieste senza token o con un token non valido', function () {
    mcpCall(null, 'tools/list')->assertUnauthorized()->assertHeader('WWW-Authenticate');
    mcpCall('1|non-valido', 'tools/list')->assertUnauthorized();
});

it('non accetta la sessione del browser al posto del token', function () {
    $this->actingAs(User::factory()->role('developer')->create(), 'web');

    mcpCall(null, 'tools/list')->assertUnauthorized();
});

it('elenca gli strumenti con un token valido', function () {
    $token = User::factory()->role('developer')->create()->createToken('test', ['mcp'])->plainTextToken;

    mcpCall($token, 'tools/list')
        ->assertOk()
        ->assertJsonPath('result.tools.0.name', 'current-user')
        ->assertJsonCount(19, 'result.tools');
});

it('rifiuta token scaduti, senza l\'abilità mcp o di ruoli senza permesso', function () {
    $developer = User::factory()->role('developer')->create();

    mcpCall($developer->createToken('scaduto', ['mcp'], now()->subMinute())->plainTextToken, 'tools/list')->assertUnauthorized();
    mcpCall($developer->createToken('altro uso', ['api'])->plainTextToken, 'tools/list')->assertForbidden();

    $reporter = User::factory()->create(['role' => 'reporter']);
    mcpCall($reporter->createToken('test', ['mcp'])->plainTextToken, 'tools/list')->assertForbidden();
});

it('smette di funzionare quando il ruolo perde il permesso o MCP viene disattivato', function () {
    $token = User::factory()->role('developer')->create()->createToken('test', ['mcp'])->plainTextToken;

    config(['tracker.roles.developer.can' => []]);
    mcpCall($token, 'tools/list')->assertForbidden();

    config(['tracker.roles.developer.can' => ['mcp.use'], 'tracker.mcp.enabled' => false]);
    mcpCall($token, 'tools/list')->assertForbidden();
});

it('limita le richieste al minuto', function () {
    config(['tracker.mcp.requests_per_minute' => 2]);
    $token = User::factory()->role('developer')->create()->createToken('test', ['mcp'])->plainTextToken;

    mcpCall($token, 'tools/list')->assertOk();
    mcpCall($token, 'tools/list')->assertOk();
    // Un messaggio utile con l'attesa, mai lo stack trace (anche con APP_DEBUG).
    config(['app.debug' => true]);
    mcpCall($token, 'tools/list')->assertTooManyRequests()
        ->assertJsonStructure(['message', 'retry_after'])->assertJsonMissingPath('trace')->assertHeader('Retry-After');
});

it('dice all\'AI per conto di chi lavora', function () {
    $user = User::factory()->role('developer')->create(['username' => 'mario']);

    TrackerServer::actingAs($user)->tool(CurrentUser::class)
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('username', 'mario')
            ->where('role', 'developer')
            ->where('permissions', array_values(array_filter(Roles::PERMISSIONS, fn ($p) => Roles::allows('developer', $p))))
            ->etc());
});

it('elenca gli stati con il workflow dell\'utente', function () {
    $developer = User::factory()->role('developer')->create();

    TrackerServer::actingAs($developer)->tool(ListStatuses::class)
        ->assertOk()
        ->assertStructuredContent(function ($json) {
            $json->where('initial', 'new')->has('types')->has('statuses', 15)
                ->has('statuses.0', fn ($status) => $status
                    ->where('key', 'documentation')
                    ->where('label', 'Documentazione')
                    ->where('color', '#ffe118')
                    ->etc());
        });
});

it('restituisce solo le transizioni consentite al ruolo', function () {
    $response = mcpCall(User::factory()->role('developer')->create()->createToken('t', ['mcp'])->plainTextToken, 'tools/call', ['name' => 'list-statuses', 'arguments' => []])
        ->assertOk();

    $statuses = collect($response->json('result.structuredContent.statuses'))->keyBy('key');

    // Dal preset: da "new" lo sviluppatore può assegnare, ma chiudere è riservato ai manager.
    expect($statuses['new']['next'])->toContain('assigned', 'closed')
        ->and($statuses['new']['you_can_move_to'])->toContain('assigned')
        ->and($statuses['new']['you_can_move_to'])->not->toContain('closed')
        ->and($statuses['closed']['roles'])->toBe(['manager', 'administrator']);
});
