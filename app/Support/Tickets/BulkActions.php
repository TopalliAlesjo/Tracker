<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Ui\CurrentProject;

/**
 * Azioni sulle anomalie selezionate nell'elenco (bug_actiongroup_page.php):
 * etichetta, permesso richiesto, titolo della domanda, testo del pulsante,
 * campo da chiedere e se si può aggiungere una nota.
 */
final class BulkActions
{
    /** @var array<string, array{label: string, permission: string, question: string, button: string, field: string|null, note: bool}> */
    public const ACTIONS = [
        'COPY' => ['label' => 'Copia', 'permission' => 'tickets.report', 'question' => 'Copia anomalia su', 'button' => 'Copia anomalie', 'field' => 'project_id', 'note' => false],
        'MOVE' => ['label' => 'Sposta', 'permission' => 'tickets.move', 'question' => 'Sposta anomalia su', 'button' => 'Sposta anomalie', 'field' => 'project_id', 'note' => true],
        'ASSIGN' => ['label' => 'Assegna', 'permission' => 'tickets.assign', 'question' => 'Assegna anomalie a', 'button' => 'Assegna anomalie', 'field' => 'handler_id', 'note' => false],
        'RESOLVE' => ['label' => 'Risolvi', 'permission' => 'tickets.update', 'question' => 'Scegli la risoluzione', 'button' => 'Risolvi anomalie', 'field' => 'resolution', 'note' => true],
        'CLOSE' => ['label' => 'Chiudi', 'permission' => 'tickets.update', 'question' => 'Confermi di voler chiudere queste anomalie?', 'button' => 'Chiudi anomalie', 'field' => null, 'note' => true],
        'UP_STATUS' => ['label' => 'Aggiorna stato', 'permission' => 'tickets.update', 'question' => 'Scegli lo stato', 'button' => 'Aggiorna stato', 'field' => 'status', 'note' => true],
        'EXT_ADD_NOTE' => ['label' => 'Aggiungi nota', 'permission' => 'notes.add', 'question' => 'Inserisci nota', 'button' => 'Inserisci nota', 'field' => null, 'note' => true],
        'EXT_ATTACH_TAGS' => ['label' => 'Assegna etichette', 'permission' => 'tags.attach', 'question' => 'Assegna etichette', 'button' => 'Assegna etichette', 'field' => 'tags', 'note' => false],
        'SET_STICKY' => ['label' => 'Imposta/resetta primo piano', 'permission' => 'tickets.sticky', 'question' => 'Sei sicuro di voler impostare/resettare le anomalie in primo piano?', 'button' => 'Imposta/resetta in primo piano', 'field' => null, 'note' => false],
        'UP_PRIOR' => ['label' => 'Aggiorna priorità', 'permission' => 'tickets.update', 'question' => 'Scegli la priorità dell\'anomalia', 'button' => 'Aggiorna priorità', 'field' => 'priority', 'note' => false],
        'EXT_UPDATE_SEVERITY' => ['label' => 'Aggiorna gravità', 'permission' => 'tickets.update', 'question' => 'Scegli la gravità dell\'anomalia', 'button' => 'Aggiorna gravità', 'field' => 'severity', 'note' => false],
        'UP_CATEGORY' => ['label' => 'Aggiorna categoria', 'permission' => 'tickets.update', 'question' => 'Seleziona categoria delle anomalie', 'button' => 'Aggiorna categoria', 'field' => 'category_id', 'note' => false],
        'VIEW_STATUS' => ['label' => 'Aggiorna stato visibilità', 'permission' => 'tickets.set_private', 'question' => 'Seleziona visibilità', 'button' => 'Cambia visibilità', 'field' => 'view_state', 'note' => false],
        'UP_DUE_DATE' => ['label' => 'Aggiorna data scadenza', 'permission' => 'due_date.update', 'question' => 'Aggiornata data scadenza a', 'button' => 'Aggiorna data scadenza', 'field' => 'due_date', 'note' => false],
        'UP_PRODUCT_VERSION' => ['label' => 'Aggiorna versione del prodotto', 'permission' => 'tickets.update', 'question' => 'Aggiorna la versione del prodotto a', 'button' => 'Aggiorna la versione del prodotto', 'field' => 'version_id', 'note' => false],
        'UP_FIXED_IN_VERSION' => ['label' => 'Aggiorna versione di risoluzione', 'permission' => 'tickets.update', 'question' => 'Risolte nella versione', 'button' => 'Aggiorna versione di risoluzione', 'field' => 'fixed_in_version_id', 'note' => false],
        'UP_TARGET_VERSION' => ['label' => 'Assegna a versione', 'permission' => 'tickets.assign', 'question' => 'Assegna a versione', 'button' => 'Aggiorna versione assegnata', 'field' => 'target_version_id', 'note' => false],
        'DELETE' => ['label' => 'Cancella', 'permission' => 'tickets.delete', 'question' => 'Confermi di voler eliminare queste anomalie?', 'button' => 'Elimina anomalie', 'field' => null, 'note' => false],
    ];

    /**
     * Azioni che l'utente può usare in almeno un progetto (le altre non compaiono).
     *
     * @return array<string, string>
     */
    public static function available(User $user): array
    {
        $actions = [];
        $multipleProjects = ProjectPermissions::visibleProjectList($user)->count() > 1;

        foreach (self::ACTIONS as $key => $action) {
            if ($key === 'MOVE' && ! $multipleProjects) {
                continue;
            }
            if (CurrentProject::canAny($user, $action['permission'])) {
                $actions[$key] = __($action['label']);
            }
        }

        return $actions;
    }
}
