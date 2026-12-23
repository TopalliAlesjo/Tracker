<?php

declare(strict_types=1);

namespace App\Support;

final class Color
{
    /**
     * Accetta "#abc", "abc", "#AABBCC" e restituisce "#aabbcc", oppure null se non valido.
     */
    public static function normalize(string $value): ?string
    {
        $hex = strtolower(ltrim(trim($value), '#'));

        if (preg_match('/^[0-9a-f]{3}$/', $hex) === 1) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9a-f]{6}$/', $hex) === 1 ? '#'.$hex : null;
    }

    /**
     * Colore del testo (nero o bianco) con il contrasto WCAG più alto sullo sfondo dato.
     */
    public static function readableTextOn(string $background): string
    {
        $luminance = self::luminance(self::normalize($background) ?? '#ffffff');

        $contrastWithBlack = ($luminance + 0.05) / 0.05;
        $contrastWithWhite = 1.05 / ($luminance + 0.05);

        return $contrastWithBlack >= $contrastWithWhite ? '#000000' : '#ffffff';
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(
            static function (string $pair): float {
                $c = hexdec($pair) / 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($hex, 1), 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
