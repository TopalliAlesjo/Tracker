<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Date e ore mostrate all'utente. Nel database restano in UTC; si convertono
 * qui nel fuso di config/tracker/general.php ("timezone").
 */
final class LocalTime
{
    public static function format(?CarbonInterface $date, string $format = 'd/m/Y H:i'): ?string
    {
        return Locales::date($date?->copy()->setTimezone(self::zone()), $format);
    }

    /**
     * Data e ora scritte dall'utente nel suo fuso («2026-11-12 10:00»), in UTC
     * per il database. Null se vuota o non valida.
     */
    public static function parse(?string $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value, self::zone())->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Adesso, con giorno, settimana e mese dell'utente (non quelli in UTC): da
     * usare per «oggi». Per confrontarlo con il database serve ->utc().
     */
    public static function now(): Carbon
    {
        return now()->setTimezone(self::zone());
    }

    /**
     * Fuso dell'utente collegato (Preferenze → Fuso orario) o quello dell'app.
     */
    public static function zone(): string
    {
        $user = auth()->user();
        $zone = $user instanceof User ? ($user->preferences['account']['timezone'] ?? null) : null;

        return is_string($zone) && in_array($zone, \DateTimeZone::listIdentifiers(), true)
            ? $zone
            : (string) config('tracker.general.timezone', 'Europe/Rome');
    }
}
