<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La cronologia dei cambi di stato salvava l'etichetta («Risolta»): rinominando
 * uno stato le righe vecchie non si riconoscevano più. Ora si salva la chiave
 * («resolved») e l'etichetta si legge al momento.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('statuses')->get(['key', 'labels']) as $status) {
            $labels = array_values(array_filter((array) json_decode((string) $status->labels, true), 'is_string'));
            if ($labels === []) {
                continue;
            }
            foreach (['old_value', 'new_value'] as $column) {
                DB::table('ticket_history')->where('field', 'status')->whereIn($column, $labels)->update([$column => $status->key]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('statuses')->get(['key', 'labels']) as $status) {
            $labels = (array) json_decode((string) $status->labels, true);
            $label = (string) (reset($labels) ?: $status->key);
            foreach (['old_value', 'new_value'] as $column) {
                DB::table('ticket_history')->where('field', 'status')->where($column, $status->key)->update([$column => $label]);
            }
        }
    }
};
