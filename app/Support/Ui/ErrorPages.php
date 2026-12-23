<?php

declare(strict_types=1);

namespace App\Support\Ui;

use Throwable;

/**
 * Aiuti per le pagine d'errore (resources/views/errors).
 */
final class ErrorPages
{
    /** Messaggi predefiniti di Laravel/Symfony, in inglese: non si mostrano. */
    private const DEFAULTS = ['Not Found', 'Forbidden', 'This action is unauthorized.', 'Unauthorized', 'Page Expired', 'Too Many Requests'];

    /**
     * Il messaggio scritto da Tracker (abort(403, '…')), se c'è; mai per gli
     * errori del server, che possono contenere dettagli interni.
     */
    public static function detail(?Throwable $exception): ?string
    {
        $message = trim((string) $exception?->getMessage());

        return $message === '' || in_array($message, self::DEFAULTS, true) || str_starts_with($message, 'No query results')
            || (str_starts_with($message, 'The route ') && str_ends_with($message, 'could not be found.')) ? null : $message;
    }

    /** Pagina precedente, solo se è di Tracker. */
    public static function back(): ?string
    {
        $referer = (string) request()->headers->get('referer', '');
        $root = rtrim((string) config('app.url'), '/');

        return $root !== '' && str_starts_with($referer, $root.'/') ? $referer : null;
    }
}
