<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Chiave del feed RSS (rss_api.php del vecchio tracker): permette a un lettore di feed
 * di leggere le anomalie che l'utente vede, senza password né sessione.
 * Non è salvata: si ricava da APP_KEY e da un sale per utente; cambiando il
 * sale («Nuova chiave») gli indirizzi vecchi smettono di funzionare.
 */
final class Rss
{
    public static function key(User $user): string
    {
        return hash_hmac('sha256', 'rss|'.$user->id.'|'.self::salt($user), (string) config('app.key'));
    }

    public static function matches(User $user, string $key): bool
    {
        return $user->is_active && hash_equals(self::key($user), $key);
    }

    public static function url(User $user, ?int $projectId = null): string
    {
        return route('rss.issues', array_filter(['username' => $user->username, 'key' => self::key($user), 'project_id' => $projectId]));
    }

    public static function reset(User $user): void
    {
        $user->updatePreferences(static fn (array $preferences): array => ['rss_salt' => Str::random(32)] + $preferences);
    }

    private static function salt(User $user): string
    {
        $salt = $user->preferences['rss_salt'] ?? null;
        if (! is_string($salt) || $salt === '') {
            // Se un'altra richiesta l'ha appena creato vale quello: gli indirizzi già mostrati restano validi.
            $user->updatePreferences(static fn (array $preferences): array => $preferences + ['rss_salt' => Str::random(32)]);
            $salt = $user->preferences['rss_salt'] ?? '';
        }

        return is_string($salt) ? $salt : '';
    }
}
