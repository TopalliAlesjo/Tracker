<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header di sicurezza su ogni risposta, indipendenti dal server web.
 *
 * Content-Security-Policy: script solo da Tracker e con nonce (niente script
 * iniettati nei testi), nessuna risorsa esterna, nessun incorporamento.
 * 'unsafe-eval' serve ad Alpine/Livewire per le espressioni nelle viste.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Il nonce va creato prima delle viste: Livewire e layouts.head lo leggono.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        // Le pagine non si possono incorporare in siti esterni (clickjacking).
        // L'anteprima degli allegati si incorpora nel popup di Tracker (SAMEORIGIN).
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self'",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
