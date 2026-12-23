<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Impostazioni dell'applicazione salvate nel database (tabella settings).
 */
final class Settings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $default : (string) $value;
    }

    /**
     * Legge il valore bloccando la riga fino alla fine della transazione corrente.
     */
    public static function getForUpdate(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->lockForUpdate()->value('value');

        return $value === null ? null : (string) $value;
    }

    public static function put(string $key, ?string $value): void
    {
        DB::table('settings')->upsert(
            [['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );
    }
}
