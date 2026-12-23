<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Password scelta o generata dall'amministratore: va cambiata al primo accesso.
            $table->boolean('must_change_password')->default(false)->after('password');
            // Hash MD5 importato dal vecchio tracker: al primo accesso riuscito diventa bcrypt.
            $table->string('legacy_password', 64)->nullable()->after('must_change_password');
            $table->json('notification_settings')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->unsignedInteger('legacy_id')->nullable()->unique();
        });

        Schema::table('project_user', function (Blueprint $table) {
            // Ruolo in questo progetto; null = ruolo dell'utente.
            $table->string('role', 50)->nullable()->after('user_id');
        });

        Schema::create('password_invite_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            // null = categoria comune a tutti i progetti.
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 128);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            // Gli id importati dal vecchio tracker restano uguali: #123 continua a puntare allo stesso ticket.
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('status_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('priority');
            $table->unsignedTinyInteger('severity');
            $table->string('summary');
            $table->longText('description');
            $table->text('steps_to_reproduce')->nullable();
            $table->text('additional_info')->nullable();
            $table->foreignId('version_id')->nullable()->constrained('project_versions')->nullOnDelete();
            $table->foreignId('target_version_id')->nullable()->constrained('project_versions')->nullOnDelete();
            $table->foreignId('fixed_in_version_id')->nullable()->constrained('project_versions')->nullOnDelete();
            $table->dateTime('due_date')->nullable();
            $table->boolean('is_private')->default(false);
            $table->dateTime('status_changed_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status_id']);
            $table->index('handler_id');
            $table->index('reporter_id');
            $table->index('updated_at');
        });

        Schema::create('ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->longText('body');
            $table->boolean('is_private')->default(false);
            $table->timestamps();
        });

        Schema::create('ticket_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('field', 64);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['ticket_id', 'field']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            // null finché il ticket non viene creato (immagine incollata nel modulo).
            $table->foreignId('ticket_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('note_id')->nullable()->constrained('ticket_notes')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->string('mime', 128)->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('tickets')->cascadeOnDelete();
            $table->string('type', 20);
            $table->unique(['source_id', 'target_id']);
        });

        Schema::create('ticket_watchers', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('criteria');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('notification_digest_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('event', 32);
            $table->string('summary');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('subject_type', 32)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('tickets', fn (Blueprint $table) => $table->fullText(['summary', 'description']));
            Schema::table('ticket_notes', fn (Blueprint $table) => $table->fullText('body'));
        }
    }

    public function down(): void
    {
        foreach (['audit_log', 'notification_digest_items', 'saved_filters', 'ticket_watchers', 'ticket_relations', 'attachments', 'ticket_history', 'ticket_notes', 'tickets', 'categories', 'password_invite_tokens'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('project_user', fn (Blueprint $table) => $table->dropColumn('role'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['must_change_password', 'legacy_password', 'notification_settings', 'last_login_at', 'legacy_id']));
    }
};
