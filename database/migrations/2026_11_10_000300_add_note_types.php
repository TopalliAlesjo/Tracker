<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo della nota come nel vecchio tracker (note_type): nota normale o promemoria
 * (bug_reminder.php), con i destinatari in note_attr («|1|2|»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_notes', function (Blueprint $table) {
            $table->string('note_type', 20)->default('note')->after('is_private');
            $table->text('note_attr')->nullable()->after('note_type');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_notes', fn (Blueprint $table) => $table->dropColumn(['note_type', 'note_attr']));
    }
};
