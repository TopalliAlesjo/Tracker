<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Support\Formatting\TextFormatter;
use Illuminate\Support\HtmlString;

/**
 * Testi degli utenti dentro le email: stessa formattazione sicura delle pagine,
 * con link completi e senza immagini (gli allegati chiedono l'accesso).
 */
final class MailContent
{
    private const MAX_LENGTH = 1500;

    public static function html(string $text): HtmlString
    {
        $html = (string) app(TextFormatter::class)->toHtml(self::excerpt($text));
        $html = preg_replace_callback(
            '/<img src="[^"]*" alt="([^"]*)"[^>]*>/',
            fn (array $match): string => $match[1] !== '' ? __('Immagine: :name', ['name' => $match[1]]) : __('Apri l\'immagine'),
            $html,
        ) ?? '';

        // «#123» e gli allegati sono link relativi: in un'email non porterebbero da nessuna parte.
        return new HtmlString(preg_replace('#href="/(?!/)#', 'href="'.e(url('/')).'/', $html) ?? '');
    }

    public static function excerpt(string $text): string
    {
        return mb_strlen($text) > self::MAX_LENGTH ? rtrim(mb_substr($text, 0, self::MAX_LENGTH)).'…' : $text;
    }
}
