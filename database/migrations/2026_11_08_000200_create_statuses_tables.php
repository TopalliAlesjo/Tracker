<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statuses', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->json('labels');
            $table->char('color', 7);
            $table->string('type', 10);
            $table->unsignedSmallInteger('position');
            $table->boolean('is_initial')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('status_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_status_id')->constrained('statuses')->cascadeOnDelete();
            $table->foreignId('to_status_id')->constrained('statuses')->cascadeOnDelete();
            $table->unique(['from_status_id', 'to_status_id']);
        });

        Schema::create('status_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_id')->constrained('statuses')->cascadeOnDelete();
            $table->string('role', 50);
            $table->unique(['status_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_roles');
        Schema::dropIfExists('status_transitions');
        Schema::dropIfExists('statuses');
    }
};
