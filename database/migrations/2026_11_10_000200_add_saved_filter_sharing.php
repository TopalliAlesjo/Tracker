<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Filtri salvati come in query_store_page.php del vecchio tracker: pubblici (visibili a
 * tutti) e legati a un progetto o validi in tutti i progetti (project_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_filters', function (Blueprint $table) {
            $table->boolean('is_public')->default(false)->after('criteria');
            $table->foreignId('project_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('saved_filters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('is_public');
        });
    }
};
