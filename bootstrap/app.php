<?php

use App\Http\Middleware\CleanInput;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\RestApiToken;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/rest',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prima di tutto si verifica che l'app sia installata, poi l'autenticazione.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureInstalled::class);
        // Il token senza «Bearer», come nel vecchio tracker, va convertito prima che Sanctum lo legga.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RestApiToken::class);

        // La lingua prima di EnsureInstalled e degli altri controlli, che possono rispondere con un messaggio.
        $middleware->prependToPriorityList(before: EnsureInstalled::class, prepend: SetLocale::class);

        $middleware->append(SecurityHeaders::class);
        $middleware->append(CleanInput::class);

        // Cambiata la password, le altre sessioni aperte si chiudono con qualunque
        // driver di sessione (la sessione ricorda l'hash della password).
        $middleware->web(append: [AuthenticateSession::class, SetLocale::class]);

        // "abilities:mcp": il token deve essere stato creato per MCP.
        // "ability:api,mcp": basta una delle due (API REST compatibile con il vecchio tracker).
        $middleware->alias(['abilities' => CheckAbilities::class, 'ability' => CheckForAnyAbility::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );
        // Agli assistenti AI un messaggio utile, mai lo stack trace (neanche con APP_DEBUG).
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('mcp')) {
                return null;
            }
            $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return response()->json(['message' => "Troppe richieste: riprova tra {$retry} secondi.", 'retry_after' => $retry], 429, $e->getHeaders());
        });
        $exceptions->render(function (MissingAbilityException $e, Request $request) {
            return $request->is('mcp')
                ? response()->json(['message' => 'Questo token non è abilitato all\'accesso AI: creane uno da Assistenti AI.'], 403)
                : null;
        });
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->is('mcp')) {
                return null;
            }
            // Laravel trasforma il permesso mancante in 403: la causa originale dice quale dei due casi è.
            $missingAbility = $e instanceof MissingAbilityException || $e->getPrevious() instanceof MissingAbilityException;

            return response()->json(['message' => $missingAbility
                ? 'Questo token non è abilitato all\'accesso AI: creane uno da Assistenti AI.'
                : 'Il tuo ruolo non può usare l\'accesso AI (serve il permesso «mcp.use»). Chiedi a un amministratore.'], 403);
        });
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('mcp') || $e instanceof HttpExceptionInterface
                || $e instanceof AuthenticationException || $e instanceof AuthorizationException
                || $e instanceof ValidationException) {
                return null;
            }

            return response()->json(['message' => 'Errore interno del Tracker. Riprova; se continua, avvisa l\'amministratore.'], 500);
        });
    })->create();
