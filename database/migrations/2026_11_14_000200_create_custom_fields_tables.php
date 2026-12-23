<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campi personalizzati come nel vecchio tracker (custom_field, custom_field_project,
 * custom_field_string). Le soglie di accesso sono ruoli del Tracker invece dei
 * livelli numerici.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('type', 16);
            $table->text('possible_values')->nullable();
            $table->string('default_value', 255)->nullable();
            $table->string('valid_regexp', 255)->nullable();
            $table->unsignedInteger('length_min')->default(0);
            $table->unsignedInteger('length_max')->default(0);
            $table->string('read_role', 32)->default('viewer');
            $table->string('write_role', 32)->default('reporter');
            $table->boolean('display_report')->default(true);
            $table->boolean('display_update')->default(true);
            $table->boolean('display_resolved')->default(false);
            $table->boolean('display_closed')->default(false);
            $table->boolean('require_report')->default(false);
            $table->boolean('require_update')->default(false);
            $table->boolean('require_resolved')->default(false);
            $table->boolean('require_closed')->default(false);
            $table->unsignedInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('custom_field_project', function (Blueprint $table) {
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->primary(['custom_field_id', 'project_id']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->text('value');
            $table->unique(['custom_field_id', 'ticket_id']);
            $table->index('ticket_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_project');
        Schema::dropIfExists('custom_fields');
    }
};
