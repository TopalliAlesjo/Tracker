<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campi del vecchio tracker che mancavano per replicarne pagine e logiche:
 * progetto corrente e preferenze dell'utente, sottoprogetti e visibilità dei
 * progetti, date delle versioni, riproducibilità/risoluzione/sticky dei
 * ticket, etichette.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('projects')->nullOnDelete();
            // view_state del vecchio tracker: i progetti privati li vede solo chi vi è iscritto.
            $table->boolean('is_private')->default(false)->after('is_active');
            // 10 sviluppo, 30 rilascio, 50 stabile, 70 obsoleto.
            $table->unsignedTinyInteger('status')->default(10)->after('is_private');
            $table->boolean('inherit_global_categories')->default(true)->after('status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_project_id')->nullable()->constrained('projects')->nullOnDelete();
            // Preferenze dell'account (account_prefs_page.php) e colonne scelte.
            $table->json('preferences')->nullable();
        });

        Schema::table('project_versions', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->date('released_at')->nullable()->after('is_released');
            $table->boolean('is_obsolete')->default(false)->after('released_at');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedTinyInteger('reproducibility')->default(70)->after('severity');
            $table->unsignedTinyInteger('resolution')->default(10)->after('reproducibility');
            $table->unsignedTinyInteger('projection')->default(10)->after('resolution');
            $table->unsignedTinyInteger('eta')->default(10)->after('projection');
            $table->boolean('is_sticky')->default(false)->after('is_private');
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_tag', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['ticket_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_tag');
        Schema::dropIfExists('tags');
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn(['reproducibility', 'resolution', 'projection', 'eta', 'is_sticky']));
        Schema::table('project_versions', fn (Blueprint $table) => $table->dropColumn(['description', 'released_at', 'is_obsolete']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_project_id');
            $table->dropColumn('preferences');
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['is_private', 'status', 'inherit_global_categories']);
        });
    }
};
