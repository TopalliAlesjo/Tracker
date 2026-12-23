<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Support\CustomFields\CustomFields;
use App\Support\Projects\AccessCache;

/**
 * Righe della «Storia dell'anomalia» come history_localize_item() del vecchio tracker:
 * nome del campo (o descrizione dell'evento) e modifica «vecchio => nuovo».
 */
final class HistoryLabels
{
    /** Campi con valore vecchio e nuovo. */
    private const FIELDS = [
        'status' => 'Stato',
        'handler_id' => 'Assegnata a',
        'reporter_id' => 'Segnalata da',
        'priority' => 'Priorità',
        'severity' => 'Gravità',
        'reproducibility' => 'Riproducibilità',
        'resolution' => 'Motivazione',
        'projection' => 'Stima difficoltà',
        'eta' => 'Stima tempo necessario',
        'category_id' => 'Categoria',
        'summary' => 'Riassunto',
        'version_id' => 'Versione del prodotto',
        'target_version_id' => 'Assegnata alla versione',
        'fixed_in_version_id' => 'Risolta nella versione',
        'due_date' => 'Data di scadenza',
        'is_private' => 'Visibilità',
        'is_sticky' => 'In primo piano',
        'project_id' => 'Progetto',
    ];

    /** Eventi senza «vecchio => nuovo»: [testo, valore da mostrare dopo i due punti]. */
    private const EVENTS = [
        'created' => ['Nuova anomalia', null],
        'description' => ['Descrizione modificata', null],
        'steps_to_reproduce' => ['Passi per riprodurla modificati', null],
        'additional_info' => ['Informazioni addizionali modificate', null],
        'note_added' => ['Nota aggiunta', 'new'],
        'note_edited' => ['Nota modificata', 'new'],
        'note_deleted' => ['Nota eliminata', 'old'],
        'note_visibility' => ['Visibilità della nota', 'new'],
        'file_added' => ['Allegato aggiunto', 'new'],
        'file_deleted' => ['Allegato eliminato', 'old'],
        'relation_added' => ['Relazione aggiunta', 'new'],
        'relation_removed' => ['Relazione eliminata', 'old'],
        'monitor_added' => ['Anomalia sotto controllo', 'new'],
        'monitor_removed' => ['Anomalia non più sotto controllo', 'old'],
        'tag_added' => ['Etichetta assegnata', 'new'],
        'tag_removed' => ['Etichetta rimossa', 'old'],
        'copied_to' => ['Anomalia duplicata', 'new'],
        'copied_from' => ['Anomalia generata da', 'new'],
        'collaborator_added' => ['Collaboratore aggiunto', 'new'],
        'absence_substitute' => ['Assegnata al sostituto di un assente', 'new'],
        'collaborator_removed' => ['Collaboratore rimosso', 'old'],
    ];

    /** Eventi del vecchio tracker senza equivalente in Tracker, importati come «legacy_tipo». */
    private const IMPORTED = [
        'legacy_22' => 'Modifica al codice sorgente',
        'legacy_23' => 'Relazione sostituita',
        'legacy_27' => 'Etichetta rinominata',
        'legacy_28' => 'Revisione eliminata',
        'legacy_29' => 'Revisione di una nota eliminata',
        'legacy_100' => 'Evento di un plugin del vecchio tracker',
    ];

    private const TRANSLATED = ['priority', 'severity', 'reproducibility', 'resolution', 'projection', 'eta', 'is_private', 'is_sticky', 'description', 'steps_to_reproduce', 'additional_info'];

    public static function field(string $field): string
    {
        // Campi personalizzati: «cf:id», con il nome attuale del campo.
        if (str_starts_with($field, 'cf:')) {
            $customField = CustomFields::all()->get((int) substr($field, 3));

            return $customField !== null ? $customField->name : __('Campo personalizzato');
        }

        if (str_starts_with($field, 'legacy_')) {
            return __(self::IMPORTED[$field] ?? 'Evento del vecchio tracker');
        }

        return __(self::FIELDS[$field] ?? self::EVENTS[$field][0] ?? $field);
    }

    /**
     * @return array{0: string, 1: string} [campo, modifica]
     */
    public static function row(TicketHistory $row): array
    {
        if (array_key_exists($row->field, self::EVENTS)) {
            [$label, $value] = self::EVENTS[$row->field];
            $shown = $value === 'new' ? $row->new_value : ($value === 'old' ? $row->old_value : null);

            $label = __($label);
            // «duplicato di #5»: il tipo di relazione è salvato in italiano.
            if (in_array($row->field, ['relation_added', 'relation_removed'], true) && preg_match('/^(.+) (#\d+)$/', (string) $shown, $m) === 1) {
                $shown = __($m[1]).' '.$m[2];
            }

            return [$shown === null || $shown === '' ? $label : $label.': '.self::formatRef($shown), ''];
        }

        if ($row->field === 'status') {
            return [self::field('status'), self::statusLabel($row->old_value).' => '.self::statusLabel($row->new_value)];
        }

        if ((string) $row->old_value === '' && (string) $row->new_value === '') {
            return [self::field($row->field), ''];
        }

        // Le etichette dei campi fissi sono salvate in italiano; nomi e testi scritti dalle persone non si traducono.
        $translate = in_array($row->field, self::TRANSLATED, true);

        return [self::field($row->field), implode(' => ', array_map(
            static fn (?string $value): string => $translate && (string) $value !== '' ? __((string) $value) : (string) $value,
            [$row->old_value, $row->new_value],
        ))];
    }

    /**
     * Nella cronologia lo stato è salvato con la chiave: si mostra l'etichetta
     * attuale (rinominare uno stato aggiorna anche la cronologia).
     */
    public static function statusLabel(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        /** @var array<string, string> $labels */
        $labels = app(AccessCache::class)->remember('history.status_labels.'.app()->getLocale(), fn (): array => Status::query()->get()
            ->mapWithKeys(fn (Status $s): array => [$s->key => $s->label()])->all());

        return $labels[$value] ?? $value;
    }

    /**
     * «~12» → «0000012», «#5» → «0000005» (nel vecchio tracker la cronologia mostra i numeri così).
     */
    private static function formatRef(string $value): string
    {
        return (string) preg_replace_callback('/(?:^|(?<=\s))[~#](\d+)\b/', fn (array $m): string => Ticket::formatId((int) $m[1]), $value);
    }
}
