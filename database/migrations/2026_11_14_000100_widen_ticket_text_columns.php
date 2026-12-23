<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Passi per riprodurre» e «Informazioni aggiuntive» erano TEXT (65.535 byte),
 * ma la validazione accetta 65.535 caratteri: con lettere accentate o emoji il
 * testo superava la colonna e il salvataggio falliva con un errore del database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->longText('steps_to_reproduce')->nullable()->change();
            $table->longText('additional_info')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->text('steps_to_reproduce')->nullable()->change();
            $table->text('additional_info')->nullable()->change();
        });
    }
};
