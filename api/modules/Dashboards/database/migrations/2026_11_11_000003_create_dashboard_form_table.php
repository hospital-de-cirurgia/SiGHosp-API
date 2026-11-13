<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_form', function (Blueprint $table) {
            $table->foreignId('dashboard_id')->constrained('dashboards')->cascadeOnDelete();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('goal')->nullable()->comment('Quando preenchido, todas as perguntas de escolha do formulário contam como esta meta');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->primary(['dashboard_id', 'form_id']);
        });

        $now = now();
        DB::table('dashboards')->whereNotNull('form_id')->orderBy('id')->get(['id', 'form_id'])
            ->each(fn ($row) => DB::table('dashboard_form')->insert([
                'dashboard_id' => $row->id,
                'form_id' => $row->form_id,
                'position' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        Schema::table('dashboards', function (Blueprint $table) {
            $table->dropForeign(['form_id']);
            $table->dropUnique(['form_id']);
            $table->dropColumn('form_id');
        });
    }

    public function down(): void
    {
        Schema::table('dashboards', function (Blueprint $table) {
            $table->foreignId('form_id')->nullable()->after('id')->constrained('forms')->cascadeOnDelete();
        });

        DB::table('dashboard_form')->orderBy('position')->get()->groupBy('dashboard_id')
            ->each(fn ($rows, $dashboardId) => DB::table('dashboards')->where('id', $dashboardId)->update(['form_id' => $rows->first()->form_id]));

        Schema::dropIfExists('dashboard_form');
    }
};
