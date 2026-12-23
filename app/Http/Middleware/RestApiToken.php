<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'API del vecchio tracker riceve il token così com'è («Authorization: <token>»),
 * Sanctum lo vuole come «Bearer <token>»: si accettano entrambe le forme.
 */
final class RestApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = trim((string) $request->header('Authorization', ''));
        if ($header !== '' && ! str_starts_with(strtolower($header), 'bearer ')) {
            $request->headers->set('Authorization', 'Bearer '.$header);
        }

        return $next($request);
    }
}
