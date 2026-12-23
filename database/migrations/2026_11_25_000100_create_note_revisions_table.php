<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versioni delle note (bug_revision_table del vecchio tracker, tipo «nota»): a ogni
 * modifica si conserva il testo, così si può rileggere qualsiasi versione.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('ticket_notes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('body');
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamp('created_at')->nullable();
            $table->index(['note_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_revisions');
    }
};
