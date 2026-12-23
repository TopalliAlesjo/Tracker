<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Support\Roles;

/**
 * Spiega i ruoli in parole semplici partendo dai permessi di
 * config/tracker/roles.php: se i ruoli cambiano, cambiano anche i testi.
 */
final class RoleGuide
{
    /**
     * Ogni permesso come «può …», riunito per argomento. L'ordine dentro
     * HEADLINES decide che cosa si nomina per primo nelle frasi brevi.
     */
    private const GROUPS = [
        'Anomalie' => [
            'tickets.report' => 'aprire anomalie',
            'tickets.update' => 'modificare le anomalie',
            'tickets.update_readonly' => 'modificare anche le anomalie risolte o chiuse',
            'tickets.assign' => 'assegnare le anomalie',
            'tickets.reopen' => 'riaprire le anomalie risolte',
            'tickets.move' => 'spostare un\'anomalia in un altro progetto',
            'tickets.delete' => 'eliminare le anomalie',
            'tickets.bulk' => 'modificare più anomalie insieme',
            'tickets.view_private' => 'vedere le anomalie private degli altri',
            'tickets.set_private' => 'rendere un\'anomalia privata o pubblica',
            'tickets.sticky' => 'fissare un\'anomalia in cima all\'elenco',
            'tickets.monitor' => 'seguire un\'anomalia',
            'tickets.monitor_others' => 'aggiungere altri osservatori',
            'tickets.remind' => 'mandare promemoria via email',
            'due_date.update' => 'impostare le scadenze',
            'history.view' => 'vedere la cronologia delle modifiche',
            'tickets.print' => 'stampare gli elenchi',
        ],
        'Note e allegati' => [
            'notes.add' => 'scrivere note',
            'notes.edit_own' => 'correggere le proprie note',
            'notes.edit_any' => 'correggere le note di tutti',
            'notes.private' => 'vedere le note private',
            'notes.revisions' => 'vedere le versioni precedenti delle note',
            'attachments.upload' => 'allegare file',
            'attachments.delete' => 'eliminare gli allegati degli altri',
        ],
        'Organizzazione' => [
            'tags.attach' => 'mettere etichette',
            'tags.detach' => 'togliere etichette',
            'tags.manage' => 'gestire le etichette',
            'filters.create' => 'salvare filtri',
            'filters.share' => 'condividere filtri con gli altri',
            'recap.view' => 'vedere il recap delle anomalie in attesa',
            'summary.view' => 'vedere il sommario con i numeri',
            'time.track' => 'registrare il tempo impiegato',
            'time.report' => 'vedere il resoconto del tempo',
            'mcp.use' => 'collegare un assistente AI',
        ],
        'Amministrazione' => [
            'manage.view' => 'aprire il menu Gestisci',
            'users.manage' => 'gestire gli utenti',
            'projects.manage' => 'gestire i progetti',
            'statuses.manage' => 'gestire stati e workflow',
            'custom_fields.manage' => 'gestire i campi personalizzati',
            'webhooks.manage' => 'gestire i webhook',
            'mcp.manage' => 'gestire AI e MCP',
            'config.manage' => 'configurare i singoli progetti',
            'config.set' => 'cambiare le impostazioni di Tracker',
            'system.view' => 'vedere lo stato del sistema',
            'audit.view' => 'vedere il registro delle attività',
        ],
    ];

    private const HEADLINES = [
        'tickets.report', 'notes.add', 'attachments.upload', 'tickets.update', 'tickets.assign', 'notes.private',
        'tickets.delete', 'due_date.update', 'recap.view', 'summary.view', 'users.manage', 'projects.manage', 'statuses.manage',
    ];

    /** Frase breve per la scelta del ruolo. */
    public static function describe(string $role): string
    {
        if (Roles::allows($role, '*')) {
            return __('Può fare tutto, in tutti i progetti: anche gestire utenti e impostazioni.');
        }

        $own = self::granted($role);
        if ($own === []) {
            return __('Può solo leggere: non apre anomalie e non scrive note.');
        }

        $base = self::baseRole($role, $own);
        if ($base === null) {
            return __('Può :abilities.', ['abilities' => self::phrases($own, 5)]);
        }

        return __('Come :role, e in più può :abilities.', ['role' => Roles::label($base), 'abilities' => self::phrases(array_values(array_diff($own, self::granted($base))), 4)]);
    }

    /** Continuazione di «… e potrà …». */
    public static function abilities(string $role): string
    {
        if (Roles::allows($role, '*')) {
            return __('fare tutto, anche gestire utenti e impostazioni');
        }

        $own = self::granted($role);

        return $own === [] ? __('solo leggere') : self::phrases($own, 5);
    }

    /**
     * Tutti i permessi, con quelli concessi al ruolo.
     *
     * @return array<string, list<array{label: string, granted: bool}>>
     */
    public static function table(string $role): array
    {
        $table = [];

        foreach (self::GROUPS as $group => $permissions) {
            foreach ($permissions as $permission => $label) {
                $table[__($group)][] = ['label' => ucfirst(__($label)), 'granted' => Roles::allows($role, $permission)];
            }
        }

        return $table;
    }

    /**
     * True se il ruolo non ha permessi che mancano a $holder: chi gestisce gli
     * utenti non può dare (o toccare) più potere di quanto ne abbia lui.
     */
    public static function within(string $role, string $holder): bool
    {
        return Roles::allows($holder, '*')
            || (! Roles::allows($role, '*') && array_diff(self::granted($role), self::granted($holder)) === []);
    }

    /**
     * Elenco a parole: «a, b e c», oppure «a, b e altri 3».
     *
     * @param  list<string>  $items
     */
    public static function join(array $items, int $max, string $more = 'altri :count'): string
    {
        // Per un solo elemento in più non vale la pena abbreviare.
        if (count($items) > $max + 1) {
            return implode(', ', array_slice($items, 0, $max)).' '.__('e').' '.__($more, ['count' => count($items) - $max]);
        }

        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' '.__('e').' '.$last;
    }

    /**
     * @param  list<string>  $permissions
     */
    private static function phrases(array $permissions, int $max): string
    {
        $labels = array_merge(...array_values(self::GROUPS));
        $ordered = [...array_intersect(self::HEADLINES, $permissions), ...array_diff($permissions, self::HEADLINES)];

        return self::join(array_map(static fn (string $p): string => __($labels[$p] ?? $p), $ordered), $max, 'altro');
    }

    /**
     * @return list<string>
     */
    private static function granted(string $role): array
    {
        return array_values(array_filter(Roles::PERMISSIONS, static fn (string $p): bool => Roles::allows($role, $p)));
    }

    /**
     * Il ruolo più alto di cui questo ha tutti i permessi, e qualcuno in più.
     *
     * @param  list<string>  $own
     */
    private static function baseRole(string $role, array $own): ?string
    {
        foreach (array_reverse(Roles::ordered()) as $other) {
            $permissions = self::granted($other);
            if ($other !== $role && $permissions !== [] && count($permissions) < count($own) && array_diff($permissions, $own) === []) {
                return $other;
            }
        }

        return null;
    }
}
