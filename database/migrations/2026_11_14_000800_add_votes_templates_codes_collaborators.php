<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voti «+1», testi predefiniti per le note, etichette per progetto, codice
 * leggibile del progetto (PRJ-120) e collaboratori oltre all'assegnatario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_votes', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('note_templates', function (Blueprint $table) {
            $table->id();
            // null = condiviso con tutti; altrimenti personale.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // null = tutti i progetti.
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('tags', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->unique();
        });

        Schema::create('ticket_collaborators', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['ticket_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_collaborators');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
        Schema::dropIfExists('note_templates');
        Schema::dropIfExists('ticket_votes');
    }
};
