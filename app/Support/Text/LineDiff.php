<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * Differenze riga per riga tra due testi (sottosequenza comune più lunga),
 * per mostrare cosa è cambiato tra una versione di una nota e la successiva.
 */
final class LineDiff
{
    /** Oltre questo numero di righe per lato il confronto costerebbe troppo. */
    private const MAX_LINES = 600;

    /**
     * @return list<array{type: 'same'|'added'|'removed', text: string}>|null null se i testi sono troppo lunghi
     */
    public static function compute(string $old, string $new): ?array
    {
        $a = self::lines($old);
        $b = self::lines($new);
        if (count($a) > self::MAX_LINES || count($b) > self::MAX_LINES) {
            return null;
        }

        // Righe uguali in testa e in coda: non serve confrontarle.
        $head = [];
        while ($a !== [] && $b !== [] && $a[0] === $b[0]) {
            $head[] = ['type' => 'same', 'text' => array_shift($a)];
            array_shift($b);
        }
        $tail = [];
        while ($a !== [] && $b !== [] && end($a) === end($b)) {
            array_unshift($tail, ['type' => 'same', 'text' => (string) array_pop($a)]);
            array_pop($b);
        }

        $n = count($a);
        $m = count($b);
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $middle = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $middle[] = ['type' => 'same', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $middle[] = ['type' => 'removed', 'text' => $a[$i++]];
            } else {
                $middle[] = ['type' => 'added', 'text' => $b[$j++]];
            }
        }
        while ($i < $n) {
            $middle[] = ['type' => 'removed', 'text' => $a[$i++]];
        }
        while ($j < $m) {
            $middle[] = ['type' => 'added', 'text' => $b[$j++]];
        }

        return array_merge($head, $middle, $tail);
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return $text === '' ? [] : explode("\n", $text);
    }
}
