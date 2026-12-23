<?php

declare(strict_types=1);

namespace App\Support\Mcp;

use App\Support\Settings;

/**
 * Impostazioni dell'accesso AI modificabili da Gestisci → AI e MCP: endpoint
 * attivo o spento e strumenti disattivati. Il file config/tracker/mcp.php resta
 * l'interruttore principale (se lì è spento, la pagina non lo può riaccendere).
 */
final class McpSettings
{
    private const ENABLED = 'mcp.enabled';

    private const DISABLED_TOOLS = 'mcp.disabled_tools';

    public static function enabled(): bool
    {
        return (bool) config('tracker.mcp.enabled') && Settings::get(self::ENABLED, '1') === '1';
    }

    public static function setEnabled(bool $enabled): void
    {
        Settings::put(self::ENABLED, $enabled ? '1' : '0');
    }

    /**
     * @return list<string>
     */
    public static function disabledTools(): array
    {
        $decoded = json_decode((string) Settings::get(self::DISABLED_TOOLS, '[]'), true);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    public static function toolEnabled(string $name): bool
    {
        return ! in_array($name, self::disabledTools(), true);
    }

    public static function setToolEnabled(string $name, bool $enabled): void
    {
        $disabled = array_values(array_diff(self::disabledTools(), [$name]));
        if (! $enabled) {
            $disabled[] = $name;
        }
        Settings::put(self::DISABLED_TOOLS, (string) json_encode($disabled));
    }
}
