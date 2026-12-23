<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Support\Install\Installation;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Lingue dell'interfaccia e dei nomi degli stati, da config/tracker/general.php.
 *
 * I testi sono scritti in italiano nel codice, dentro __(); le traduzioni stanno
 * in lang/<codice>.json. Un testo senza traduzione resta in italiano.
 */
final class Locales
{
    /** Cookie con la lingua scelta prima di entrare. */
    public const COOKIE = 'tracker_language';

    /**
     * @return array<string, string> codice => nome della lingua
     */
    public static function all(): array
    {
        $locales = config('tracker.general.locales', []);

        return $locales === [] ? ['it' => 'Italiano'] : $locales;
    }

    /** La lingua, se è tra quelle disponibili. */
    public static function valid(mixed $locale): ?string
    {
        return is_string($locale) && isset(self::all()[$locale]) ? $locale : null;
    }

    /** Lingua di chi non ne ha scelta una: Gestisci → Impostazioni, oppure APP_LOCALE. */
    public static function default(): string
    {
        return self::valid(config('tracker.general.locale')) ?? (string) array_key_first(self::all());
    }

    /**
     * Nome da mostrare tra quelli scritti in più lingue (stati, ruoli): nella lingua
     * in uso, altrimenti in quella predefinita, altrimenti il primo che c'è.
     *
     * @param  array<string, string|null>  $names
     */
    public static function pick(array $names, ?string $locale = null): ?string
    {
        return $names[$locale ?? app()->getLocale()] ?? $names[self::default()] ?? array_values(array_filter($names))[0] ?? null;
    }

    /** Lingua della pagina: quella dell'utente, o quella scelta prima di entrare. */
    public static function forRequest(Request $request): string
    {
        $user = $request->user();
        if ($user instanceof User) {
            return $user->preferredLocale();
        }

        return self::valid($request->cookie(self::COOKIE))
            // Durante l'installazione nessuno ha ancora deciso: vale la lingua del browser,
            // o l'inglese se Tracker non ce l'ha.
            ?? (app(Installation::class)->isComplete() || ! $request->headers->has('Accept-Language') ? null
                : $request->getPreferredLanguage(array_unique(array_filter([self::valid('en'), ...array_keys(self::all())]))))
            ?? self::default();
    }

    /**
     * Data scritta come si usa nella lingua: 23/12/2026 in italiano, 2026-12-23 altrimenti (12/23 e 23/12 si confonderebbero).
     *
     * @return ($date is null ? null : string)
     */
    public static function date(?CarbonInterface $date, string $format): ?string
    {
        return app()->getLocale() === 'it' ? $date?->format($format) : $date?->translatedFormat(strtr($format, ['d/m/Y' => 'Y-m-d', 'd/m' => 'M j']));
    }

    /** Numero con i separatori della lingua in uso: 1.234,5 in italiano, 1,234.5 altrimenti. */
    public static function number(int|float $number, int $decimals = 0): string
    {
        return app()->getLocale() === 'it' ? number_format($number, $decimals, ',', '.') : number_format($number, $decimals);
    }
}
