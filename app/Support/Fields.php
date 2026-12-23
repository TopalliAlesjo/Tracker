<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Etichette di priorità, gravità, motivazione… definite in config/tracker/fields.php.
 */
final class Fields
{
    /**
     * Etichette nella lingua in uso.
     *
     * @return array<int, string>
     */
    public static function labels(string $list): array
    {
        /** @var array<int, string> $labels */
        $labels = config('tracker.fields.'.$list, []);

        return array_map(static fn (string $label): string => __($label), $labels);
    }

    /**
     * @return array<int, string>
     */
    public static function priorities(): array
    {
        return self::labels('priorities');
    }

    /**
     * @return array<int, string>
     */
    public static function severities(): array
    {
        return self::labels('severities');
    }

    public static function priorityLabel(int $value): string
    {
        return self::priorities()[$value] ?? (string) $value;
    }

    public static function severityLabel(int $value): string
    {
        return self::severities()[$value] ?? (string) $value;
    }
}
