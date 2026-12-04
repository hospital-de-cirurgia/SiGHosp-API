<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->string('icon_url', 2048)->nullable();
        });

        $formId = DB::table('forms')
            ->where('name', 'like', 'AUDITORIA - HIGIENE%')
            ->value('id');

        if ($formId === null) {
            return;
        }

        $iconsByQuestionText = [
            'CATEGORIA PROFISSIONAL' => 'briefcase-medical',
            'QUAL A INDICA%' => 'list-checks',
            'A%O DE HIGIENIZA%' => 'soap-dispenser-droplet',
            'EXECUTOU A T%CNICA CORRETA' => 'badge-check',
            'PROFISSIONAL OBSERVADO ESTAVA EM USO DE' => 'hand',
            'REALIZOU ORIENTA%O SOBRE A NECESSIDADE DE HIGIENIZAR AS M%OS' => 'message-circle-check',
        ];
        $updatedQuestions = 0;

        foreach ($iconsByQuestionText as $textPattern => $iconName) {
            $updatedQuestions += DB::table('questions')
                ->where('form_id', $formId)
                ->where('text', 'like', $textPattern)
                ->whereNull('icon_url')
                ->update([
                    'icon_url' => "https://api.iconify.design/lucide/{$iconName}.svg?color=%2325335D",
                    'updated_at' => now(),
                ]);
        }

        if ($updatedQuestions > 0) {
            DB::table('forms')->where('id', $formId)->update(['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropColumn('icon_url');
        });
    }
};
