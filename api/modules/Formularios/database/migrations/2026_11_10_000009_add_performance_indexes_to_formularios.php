<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->index(['status', 'created_at', 'id'], 'evaluations_status_created_idx');
            $table->index(['form_id', 'status'], 'evaluations_form_status_idx');
            $table->index(['sector_id', 'status'], 'evaluations_sector_status_idx');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->index(['active', 'id'], 'forms_active_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropIndex('evaluations_status_created_idx');
            $table->dropIndex('evaluations_form_status_idx');
            $table->dropIndex('evaluations_sector_status_idx');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropIndex('forms_active_id_idx');
        });
    }
};

