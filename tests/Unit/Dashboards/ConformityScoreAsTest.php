<?php

namespace Tests\Unit\Dashboards;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Support\Conformity;
use Tests\TestCase;

class ConformityScoreAsTest extends TestCase
{
    use RefreshDatabase;

    public function test_drop_goals_removes_meta_4_and_keeps_the_other_metas(): void
    {
        $goals = [
            'meta 3' => ['key' => 'meta 3', 'short' => 'Meta 3', 'name' => 'Meta 3', 'questions' => 2, 'in_overall' => true],
            'meta 4' => ['key' => 'meta 4', 'short' => 'Meta 4', 'name' => 'Meta 4 - Cirurgia Segura', 'questions' => 12, 'in_overall' => true],
        ];
        $groupOf = [10 => 'meta 3', 11 => 'meta 3', 40 => 'meta 4', 41 => 'meta 4'];

        [$kept, $questions, $excluded] = Conformity::dropGoals($goals, $groupOf, '/^meta\s*4\b/iu');

        $this->assertArrayHasKey('meta 3', $kept);
        $this->assertArrayNotHasKey('meta 4', $kept);
        $this->assertSame(['meta 3', 'meta 3'], array_values($questions));
        $this->assertEqualsCanonicalizing([40, 41], $excluded);
    }

    public function test_allergy_items_in_risk_block_score_as_meta_3(): void
    {
        $now = now();
        $formId = DB::table('forms')->insertGetId([
            'name' => 'NSP',
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $meta3Id = DB::table('questions')->insertGetId([
            'form_id' => $formId,
            'text' => '3.1 — soluções identificadas',
            'group_name' => 'Meta 3 - Prescrição, Uso, Administração Segura',
            'group_name_slim' => 'Meta 3',
            'input_type' => 'select',
            'required' => true,
            'position' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([241 => '3.4 placa', 242 => '3.5 pulseira', 243 => '3.6 PEP', 244 => 'Risk assessment'] as $id => $text) {
            DB::table('questions')->insert([
                'id' => $id,
                'form_id' => $formId,
                'text' => $text,
                'group_name' => 'Gerenciamento de Risco – Alergia Medicamentosa',
                'group_name_slim' => 'Risco Alergia',
                'input_type' => 'select',
                'required' => false,
                'position' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([$meta3Id, 241, 242, 243, 244] as $questionId) {
            foreach (['SIM', 'NÃO', 'NÃO SE APLICA'] as $i => $label) {
                DB::table('question_options')->insert([
                    'question_id' => $questionId,
                    'label' => $label,
                    'position' => $i + 1,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        [$goals, $groupOf] = Conformity::goals(
            [['form_id' => $formId, 'goal' => null]],
            '/^meta\b/i',
        );

        $this->assertArrayHasKey('meta 3', $goals);
        $this->assertSame(4, $goals['meta 3']['questions']);
        $this->assertTrue($goals['meta 3']['in_overall']);
        $this->assertSame('meta 3', $groupOf[241]);
        $this->assertSame('meta 3', $groupOf[242]);
        $this->assertSame('meta 3', $groupOf[243]);
        $this->assertSame('meta 3', $groupOf[$meta3Id]);
        $this->assertStringContainsString('Meta 3', $goals['meta 3']['name']);
        $this->assertArrayNotHasKey('risco alergia', $goals);

        [$indicators, $indicatorGroups, $additionalRiskGroups] = Conformity::goals(
            [['form_id' => $formId, 'goal' => null]],
            '/^meta\b/i',
            includeRisks: true,
        );

        $this->assertSame(4, $indicators['meta 3']['questions']);
        $this->assertSame('meta 3', $indicatorGroups[241]);
        $this->assertSame(4, $indicators['risco alergia']['questions']);
        $this->assertSame('risco alergia', $additionalRiskGroups[241]);
        $this->assertSame('risco alergia', $indicatorGroups[244]);
    }
}
