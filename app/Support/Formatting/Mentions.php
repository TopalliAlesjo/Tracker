<?php

declare(strict_types=1);

namespace App\Support\Formatting;

/**
 * Nomi utente menzionati con «@» in un testo, con le stesse regole di TextFormatter
 * (non dentro parole, indirizzi email o codice).
 */
final class Mentions
{
    /**
     * @return list<string>
     */
    public static function usernames(string $text): array
    {
        $text = (string) preg_replace('/```.*?(```|$)/s', ' ', $text);
        $text = (string) preg_replace('/`[^`\n]*`/', ' ', $text);

        preg_match_all('/(?<![\w@])@([\w\-.]*\w)(?![\w@])/u', $text, $matches);

        return array_values(array_unique($matches[1]));
    }
}
