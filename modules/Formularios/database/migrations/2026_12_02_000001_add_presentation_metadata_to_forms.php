<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->string('presentation', 32)->default('standard')->after('name');
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->string('group_type', 24)->default('standard')->after('group_name_slim');
        });

        $now = now();
        DB::table('forms')->where('id', 1)->update([
            'presentation' => 'safety_checklist',
            'updated_at' => $now,
        ]);

        // One-time migration of the existing model; runtime classification uses these fields.
        DB::table('questions')
            ->where('form_id', 1)
            ->where('group_name', 'like', 'Gerenciamento de Risco%')
            ->update([
                'group_type' => 'risk',
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropColumn('group_type');
        });

        Schema::table('forms', function (Blueprint $table): void {
            $table->dropColumn('presentation');
        });
    }
};
