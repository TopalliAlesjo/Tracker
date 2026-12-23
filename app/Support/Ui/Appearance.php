<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Models\Status;
use App\Support\Projects\AccessCache;
use App\Support\Settings;
use Throwable;

/**
 * Aspetto comune a tutte le pagine: palette globale (Gestisci → Aspetto, come
 * ui_palette del vecchio tracker) e colori degli stati (css/status_config.php).
 */
final class Appearance
{
    public const PALETTES = ['black', 'blue', 'red', 'orange', 'purple', 'teal'];

    public const PALETTE_LABELS = [
        'black' => 'Rosso e nero', 'blue' => 'Blu', 'red' => 'Rosso',
        'orange' => 'Arancione', 'purple' => 'Viola', 'teal' => 'Petrolio',
    ];

    public static function palette(): string
    {
        try {
            $palette = app(AccessCache::class)->remember('ui_palette', fn () => Settings::get('ui_palette', 'black'));
        } catch (Throwable) {
            // Prima dell'installazione la tabella delle impostazioni non c'è ancora.
            return 'black';
        }

        return in_array($palette, self::PALETTES, true) ? (string) $palette : 'black';
    }

    /**
     * Classi .status-{id}-fg / .status-{id}-bg con il colore di ogni stato.
     */
    public static function statusCss(): string
    {
        try {
            $statuses = Status::query()->get(['id', 'color']);
        } catch (Throwable) {
            return '';
        }

        $css = '';
        foreach ($statuses as $status) {
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $status->color) === 1) {
                $css .= ".status-{$status->id}-fg { color: {$status->color}; }\n";
                $css .= ".status-{$status->id}-bg { background-color: {$status->color}; }\n";
            }
        }

        return $css;
    }
}
