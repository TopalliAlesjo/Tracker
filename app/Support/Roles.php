<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Lettura dei ruoli definiti in config/tracker/roles.php.
 */
final class Roles
{
    /**
     * Permessi che si possono assegnare in roles.php ("can"). Un permesso nuovo
     * va aggiunto qui, così tracker:check-config segnala gli errori di battitura.
     */
    public const PERMISSIONS = [
        'statuses.manage', 'mcp.use', 'users.manage', 'projects.manage', 'audit.view',
        'notes.private', 'notes.add', 'notes.edit_any',
        'tickets.report', 'tickets.update', 'tickets.assign', 'tickets.view_private', 'tickets.bulk', 'tickets.delete',
        'due_date.update', 'recap.view',
        'notes.edit_own', 'tickets.monitor', 'tickets.monitor_others', 'tickets.move', 'tickets.set_private',
        'tickets.sticky', 'tickets.print', 'tickets.reopen', 'history.view', 'summary.view', 'manage.view',
        'attachments.upload', 'attachments.delete', 'tags.attach', 'tags.detach', 'tags.manage',
        'filters.create', 'filters.share', 'config.manage', 'config.set', 'tickets.remind', 'custom_fields.manage', 'tickets.update_readonly', 'time.track', 'time.report', 'webhooks.manage', 'system.view', 'notes.revisions', 'mcp.manage',
    ];

    /**
     * @return array<string, array{label: array<string, string>, can: list<string>, legacy_level?: int}>
     */
    public static function all(): array
    {
        return config('tracker.roles', []);
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $role): bool
    {
        return array_key_exists($role, self::all());
    }

    public static function label(string $role): string
    {
        $labels = self::all()[$role]['label'] ?? [];

        return Locales::pick($labels) ?? $role;
    }

    /**
     * Livello del ruolo come nel vecchio tracker (osservatore 10 … amministratore 90):
     * serve alle soglie dei campi personalizzati.
     */
    public static function level(string $role): int
    {
        return (int) (self::all()[$role]['legacy_level'] ?? 0);
    }

    /**
     * Ruoli dal più basso al più alto.
     *
     * @return list<string>
     */
    public static function ordered(): array
    {
        $keys = self::keys();
        usort($keys, fn (string $a, string $b): int => self::level($a) <=> self::level($b));

        return $keys;
    }

    public static function allows(string $role, string $permission): bool
    {
        $granted = self::all()[$role]['can'] ?? [];

        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }
}
