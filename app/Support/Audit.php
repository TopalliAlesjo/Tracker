<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Registro delle attività amministrative (utenti, accessi, progetti, stati, accessi falliti).
 */
final class Audit
{
    /** Azioni riunite per argomento: servono al filtro del registro. */
    public const GROUPS = [
        'Utenti' => [
            'user.created' => 'Utente creato',
            'user.updated' => 'Utente modificato',
            'user.access_changed' => 'Accessi ai progetti modificati',
            'user.deactivated' => 'Utente disattivato',
            'user.activated' => 'Utente riattivato',
            'user.password_reset' => 'Nuova password generata',
            'user.invited' => 'Invito inviato',
        ],
        'Accessi e sicurezza' => [
            'login.failed' => 'Accesso fallito',
            'login.legacy_password' => 'Password del vecchio tracker convertita',
            'user.two_factor_enabled' => 'Verifica in due passaggi attivata',
            'user.two_factor_disabled' => 'Verifica in due passaggi disattivata',
            'user.two_factor_recovery' => 'Codice di recupero usato',
            'user.two_factor_reset' => 'Verifica in due passaggi azzerata dall\'amministratore',
        ],
        'Progetti' => [
            'project.created' => 'Progetto creato',
            'project.updated' => 'Progetto modificato',
            'category.created' => 'Categoria aggiunta',
            'category.updated' => 'Categoria modificata',
            'category.deleted' => 'Categoria eliminata',
            'version.created' => 'Versione aggiunta',
            'version.updated' => 'Versione modificata',
            'version.deleted' => 'Versione eliminata',
        ],
        'Anomalie' => [
            'statuses.saved' => 'Stati e workflow salvati',
            'custom_field.created' => 'Campo personalizzato creato',
            'custom_field.updated' => 'Campo personalizzato modificato',
            'custom_field.deleted' => 'Campo personalizzato eliminato',
            'tag.created' => 'Etichetta creata',
            'tag.updated' => 'Etichetta modificata',
            'tag.deleted' => 'Etichetta eliminata',
            'ticket.deleted' => 'Anomalia eliminata',
        ],
        'Integrazioni' => [
            'webhook.saved' => 'Webhook salvato',
            'webhook.deleted' => 'Webhook eliminato',
            'mcp.enabled' => 'Accesso AI acceso',
            'mcp.disabled' => 'Accesso AI spento',
            'mcp.tool_enabled' => 'Strumento AI attivato',
            'mcp.tool_disabled' => 'Strumento AI disattivato',
            'mcp.token_created' => 'Token AI creato',
            'mcp.token_revoked' => 'Token AI revocato',
        ],
        'Sistema' => [
            'settings.updated' => 'Impostazioni cambiate',
            'appearance.updated' => 'Colori cambiati',
        ],
    ];

    /**
     * @param  array<string, mixed>  $details
     */
    public static function log(string $action, ?Model $subject = null, array $details = []): void
    {
        AuditEntry::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject === null ? null : class_basename($subject),
            'subject_id' => $subject?->getKey(),
            'details' => $details === [] ? null : $details,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function actions(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function label(string $action): string
    {
        return __(self::actions()[$action] ?? $action);
    }
}
