<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('access_token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('fingerprint', 64)->unique();
            $table->text('token');
            $table->timestamps();
        });
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('event_recipients')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('push_devices')->nullOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('ticket')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestampTz('next_at');
            $table->timestamps();
            $table->unique(['recipient_id', 'device_id']);
            $table->index(['status', 'next_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('push_devices');
    }
};
