<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\McpCall;
use App\Models\User;
use App\Support\Mcp\McpSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Davanti all'endpoint /mcp: rispetta l'interruttore di Gestisci → AI e MCP e
 * registra ogni chiamata (strumento, esito, durata) per la pagina di amministrazione.
 * Non salva mai argomenti né risposte: possono contenere testi dei ticket.
 */
final class McpGateway
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! McpSettings::enabled()) {
            return response()->json(['message' => __('L\'accesso AI è disattivato dall\'amministratore.')], 503);
        }

        $started = hrtime(true);
        $response = $next($request);

        try {
            $this->log($request, $response, (int) ((hrtime(true) - $started) / 1_000_000));
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function log(Request $request, Response $response, int $ms): void
    {
        $payload = $request->json()->all();
        $method = is_string($payload['method'] ?? null) ? $payload['method'] : 'unknown';
        // Le notifiche del protocollo (initialized, ping…) non interessano.
        if (str_starts_with($method, 'notifications/') || $method === 'ping') {
            return;
        }

        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        $tool = $method === 'tools/call' && is_string($payload['params']['name'] ?? null) ? $payload['params']['name'] : null;

        [$ok, $error] = $this->outcome($response);

        McpCall::query()->create([
            'user_id' => $user instanceof User ? $user->id : null,
            'token_id' => $token instanceof PersonalAccessToken ? $token->id : null,
            'method' => Str::limit($method, 60, ''),
            'tool' => $tool !== null ? Str::limit($tool, 80, '') : null,
            'ok' => $ok,
            'error' => $error !== null ? Str::limit($error, 300) : null,
            'duration_ms' => max(0, $ms),
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{0: bool, 1: string|null}
     */
    private function outcome(Response $response): array
    {
        if ($response->getStatusCode() >= 400) {
            return [false, 'HTTP '.$response->getStatusCode()];
        }
        $body = json_decode((string) $response->getContent(), true);
        if (! is_array($body)) {
            return [true, null];
        }
        if (isset($body['error'])) {
            return [false, is_string($body['error']['message'] ?? null) ? $body['error']['message'] : __('Errore')];
        }
        if (($body['result']['isError'] ?? false) === true) {
            $text = $body['result']['content'][0]['text'] ?? null;

            return [false, is_string($text) ? $text : __('Errore dello strumento')];
        }

        return [true, null];
    }
}
