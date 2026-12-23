<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\McpGateway;
use App\Mcp\TrackerServer;
use Laravel\Mcp\Facades\Mcp;

/*
 * Endpoint MCP per gli assistenti AI. Autenticazione: header
 * "Authorization: Bearer <token>" con un token creato da «Assistenti AI».
 * Configurazione in config/tracker/mcp.php.
 */
if (config('tracker.mcp.enabled')) {
    Mcp::web('/mcp', TrackerServer::class)
        ->middleware([EnsureInstalled::class, 'auth:sanctum', 'abilities:mcp', 'can:mcp.use', 'throttle:mcp', McpGateway::class])
        ->name('mcp');
}
