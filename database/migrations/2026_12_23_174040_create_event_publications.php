<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 90)->unique();
            $table->boolean('requires_month')->default(false);
        });
        DB::table('event_types')->insert([
            ['name' => 'Fechamento de indicadores', 'requires_month' => true],
            ['name' => 'Comunicado institucional', 'requires_month' => false],
        ]);
        Schema::create('hospital_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('archived_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 140);
            $table->text('body');
            $table->string('month', 7)->nullable();
            $table->string('audience', 20);
            $table->json('target_ids');
            $table->boolean('push')->default(false);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'scheduled_at']);
        });
        Schema::create('event_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('hospital_events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('read_at')->nullable();
            $table->unique(['event_id', 'user_id']);
            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_recipients');
        Schema::dropIfExists('hospital_events');
        Schema::dropIfExists('event_types');
    }
};
