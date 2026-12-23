<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tempo impiegato per nota in minuti (bugnote.time_tracking del vecchio tracker). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_notes', function (Blueprint $table) {
            $table->unsignedInteger('time_minutes')->default(0)->after('note_attr');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_notes', fn (Blueprint $table) => $table->dropColumn('time_minutes'));
    }
};
