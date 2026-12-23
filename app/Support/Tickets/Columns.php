<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\User;
use App\Support\CustomFields\CustomFields;

/**
 * Colonne dell'elenco anomalie, dell'esportazione e della stampa
 * (core/columns_api.php). L'utente sceglie quali e in che ordine da
 * Account → Gestisci colonne.
 */
final class Columns
{
    /** Intestazione e chiave di ordinamento (null = colonna non ordinabile). */
    public const ALL = [
        'selection' => ['', null],
        'edit' => ['', null],
        'priority' => ['Priorità', 'priority'],
        'id' => ['ID', 'id'],
        'bugnotes_count' => ['Conteggio note problema', null],
        'attachment_count' => ['Numero allegati', null],
        'votes' => ['Voti', null],
        'project_id' => ['Progetto', 'project_id'],
        'reporter_id' => ['Segnalata da', 'reporter_id'],
        'handler_id' => ['Assegnata a', 'handler_id'],
        'category_id' => ['Categoria', 'category_id'],
        'severity' => ['Gravità', 'severity'],
        'reproducibility' => ['Riproducibilità', 'reproducibility'],
        'status' => ['Stato', 'status'],
        'resolution' => ['Motivazione', 'resolution'],
        'view_state' => ['Visibilità', 'view_state'],
        'version' => ['Versione del prodotto', null],
        'fixed_in_version' => ['Risolta nella versione', null],
        'target_version' => ['Assegnata alla versione', null],
        'date_submitted' => ['Inserita il', 'date_submitted'],
        'last_updated' => ['Ultima modifica', 'last_updated'],
        'due_date' => ['Data di scadenza', 'due_date'],
        'overdue' => ['In ritardo', 'due_date'],
        'tags' => ['Etichette', null],
        'summary' => ['Riassunto', 'summary'],
        'description' => ['Descrizione', null],
        'steps_to_reproduce' => ['Passaggi per riprodurre l\'anomalia', null],
        'additional_information' => ['Ulteriori informazioni', null],
    ];

    /** $g_view_issues_page_columns */
    public const VIEW_DEFAULT = ['selection', 'edit', 'priority', 'id', 'summary', 'status', 'handler_id', 'severity', 'category_id', 'bugnotes_count', 'attachment_count', 'last_updated'];

    /** $g_print_issues_page_columns */
    public const PRINT_DEFAULT = ['selection', 'priority', 'id', 'summary', 'status', 'handler_id', 'severity', 'category_id', 'bugnotes_count', 'attachment_count', 'last_updated'];

    /** $g_csv_columns / $g_excel_columns */
    public const EXPORT_DEFAULT = ['id', 'project_id', 'reporter_id', 'handler_id', 'priority', 'severity', 'reproducibility', 'version', 'category_id', 'date_submitted', 'view_state', 'last_updated', 'summary', 'status', 'resolution', 'fixed_in_version'];

    public const TARGETS = ['view' => self::VIEW_DEFAULT, 'print' => self::PRINT_DEFAULT, 'csv' => self::EXPORT_DEFAULT, 'excel' => self::EXPORT_DEFAULT];

    /**
     * Colonne fisse più una per campo personalizzato («custom_nome», come nel vecchio tracker).
     *
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function all(): array
    {
        $columns = array_map(static fn (array $column): array => [__($column[0]), $column[1]], self::ALL);
        foreach (CustomFields::all() as $field) {
            $columns[CustomFields::column($field)] = [$field->name, null];
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    public static function for(User $user, string $target): array
    {
        $saved = $user->preferences['columns'][$target] ?? null;
        $columns = is_array($saved) ? $saved : self::TARGETS[$target];

        $all = self::all();
        $columns = array_values(array_filter($columns, fn ($c) => is_string($c) && array_key_exists($c, $all)));

        // Esportazioni senza selezione né modifica.
        if (in_array($target, ['csv', 'excel'], true)) {
            $columns = array_values(array_diff($columns, ['selection', 'edit']));
        }

        // Le date di scadenza si vedono solo se la configurazione lo consente.
        return $columns;
    }

    /**
     * Testo «a, b, c» → lista di colonne valide.
     *
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        // I nomi dei campi personalizzati mantengono maiuscole e spazi.
        $all = self::all();
        $byLower = array_combine(array_map('mb_strtolower', array_keys($all)), array_keys($all));
        $names = array_map(fn (string $c): string => $byLower[mb_strtolower(trim($c))] ?? '', explode(',', $text));

        return array_values(array_unique(array_filter($names, fn (string $c): bool => $c !== '')));
    }
}
