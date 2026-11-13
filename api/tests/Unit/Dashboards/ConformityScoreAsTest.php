<?php

namespace Tests\Unit\Dashboards;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Support\Conformity;
use Tests\TestCase;

class ConformityScoreAsTest extends TestCase
{
    use RefreshDatabase;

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

        foreach ([241 => '3.4 placa', 242 => '3.5 pulseira', 243 => '3.6 PEP'] as $id => $text) {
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

        foreach ([$meta3Id, 241, 242, 243] as $questionId) {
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
    }
}
