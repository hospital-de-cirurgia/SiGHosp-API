<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->string('status', 20);
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['dashboard_id', 'month']);
        });
        Schema::table('dashboards', function (Blueprint $table): void {
            $table->json('notification_user_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dashboards', function (Blueprint $table): void {
            $table->dropColumn('notification_user_ids');
        });
        Schema::dropIfExists('dashboard_periods');
    }
};
