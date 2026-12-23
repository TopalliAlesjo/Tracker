<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Testi salvati con gli a capo del browser («\r\n»): ora il Tracker li salva
 * sempre come «\n», quindi anche quelli già presenti vanno uniformati, altrimenti
 * il primo salvataggio del modulo risulterebbe una modifica del testo.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'tickets' => ['description', 'steps_to_reproduce', 'additional_info'],
        'ticket_notes' => ['body'],
        'custom_field_values' => ['value'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            DB::table($table)
                ->where(fn ($q) => array_map(fn (string $c) => $q->orWhere($c, 'like', "%\r%"), $columns))
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $columns): void {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $column) {
                            $value = $row->{$column};
                            if (is_string($value) && str_contains($value, "\r")) {
                                $changes[$column] = str_replace(["\r\n", "\r"], "\n", $value);
                            }
                        }
                        if ($changes !== []) {
                            DB::table($table)->where('id', $row->id)->update($changes);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // Nulla da ripristinare: «\n» è il formato corretto.
    }
};
