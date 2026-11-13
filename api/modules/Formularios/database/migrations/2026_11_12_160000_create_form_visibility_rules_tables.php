<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lista legada do Centro Cirúrgico (antes hardcoded no app/API). */
    private const LEGACY_CC_QUESTION_IDS = [
        236, 1111187, 1111189, 1111190, 1111191, 1111213, 1111260, 1111305,
    ];

    private const LEGACY_CC_SECTOR_PATTERN = '/CENTRO\s*CIR[UÚ]RG/iu';

    public function up(): void
    {
        Schema::create('form_visibility_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->string('name');
            $table->string('match_type', 32);
            $table->json('match_value');
            $table->string('effect', 16);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['form_id', 'position']);
        });

        Schema::create('form_visibility_rule_question', function (Blueprint $table) {
            $table->foreignId('rule_id')->constrained('form_visibility_rules')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->primary(['rule_id', 'question_id']);
        });

        $this->seedLegacySurgicalCenterRules();
    }

    public function down(): void
    {
        Schema::dropIfExists('form_visibility_rule_question');
        Schema::dropIfExists('form_visibility_rules');
    }

    /** Converte a lista fixa do Centro Cirúrgico em regras configuráveis por formulário. */
    private function seedLegacySurgicalCenterRules(): void
    {
        if (! Schema::hasTable('questions')) {
            return;
        }

        $now = now();
        $byForm = DB::table('questions')
            ->whereIn('id', self::LEGACY_CC_QUESTION_IDS)
            ->whereNull('deleted_at')
            ->get(['id', 'form_id'])
            ->groupBy('form_id');

        foreach ($byForm as $formId => $rows) {
            $ruleId = DB::table('form_visibility_rules')->insertGetId([
                'form_id' => (int) $formId,
                'name' => 'Centro Cirúrgico — esconder perguntas de enfermaria/UTI',
                'match_type' => 'sector_pattern',
                'match_value' => json_encode(['pattern' => self::LEGACY_CC_SECTOR_PATTERN], JSON_UNESCAPED_UNICODE),
                'effect' => 'hide',
                'position' => 0,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($rows as $row) {
                DB::table('form_visibility_rule_question')->insert([
                    'rule_id' => $ruleId,
                    'question_id' => (int) $row->id,
                ]);
            }
        }
    }
};
