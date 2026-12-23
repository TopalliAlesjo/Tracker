<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Interni: vedono tutti i progetti. Clienti: solo quelli assegnati in project_user.
            $table->boolean('all_projects')->default(false)->after('role');
            $table->boolean('is_active')->default(true)->after('all_projects');
        });

        // Gli utenti esistenti prima dei progetti sono interni.
        DB::table('users')->update(['all_projects' => true]);

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 128)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('project_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->boolean('is_released')->default(false);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        Schema::create('project_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_view_private_notes')->default(false);
            $table->boolean('only_own_tickets')->default(false);
            // Se valorizzata l'utente vede solo i ticket di questa versione.
            $table->foreignId('version_id')->nullable()->constrained('project_versions')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_user');
        Schema::dropIfExists('project_versions');
        Schema::dropIfExists('projects');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['all_projects', 'is_active']);
        });
    }
};
