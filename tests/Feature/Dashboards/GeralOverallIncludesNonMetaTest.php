<?php

namespace Tests\Feature\Dashboards;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Support\AnswerTone;
use Modules\Dashboards\Tabs\GoalsBySectorTab;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class GeralOverallIncludesNonMetaTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_geral_summary_counts_risk_answers_not_only_meta(): void
    {
        $admin = $this->actingAsAdmin();
        $now = now();
        $at = '2026-10-15 12:00:00';

        $formId = DB::table('forms')->insertGetId([
            'name' => 'Checklist NSP',
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sectorId = DB::table('sectors')->insertGetId([
            'name' => 'ALA A',
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $metaId = DB::table('questions')->insertGetId([
            'form_id' => $formId,
            'text' => 'Paciente identificado?',
            'group_name' => 'Meta 1 - Identificação',
            'group_name_slim' => 'Meta 1',
            'input_type' => 'radio',
            'required' => true,
            'position' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $riskId = DB::table('questions')->insertGetId([
            'form_id' => $formId,
            'text' => '0.2 – Risco de flebite avaliado?',
            'group_name' => 'Gerenciamento de Risco – Flebite',
            'group_name_slim' => 'Risco Flebite',
            'input_type' => 'select',
            'required' => false,
            'position' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([$metaId => ['SIM', 'NÃO', 'N/A'], $riskId => ['CONFORME', 'NÃO CONFORME', 'NÃO SE APLICA']] as $questionId => $labels) {
            foreach ($labels as $i => $label) {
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

        $evaluationId = DB::table('evaluations')->insertGetId([
            'form_id' => $formId,
            'sector_id' => $sectorId,
            'created_by' => $admin->id,
            'status' => 'saved',
            'confirmed_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        DB::table('answers')->insert([
            ['evaluation_id' => $evaluationId, 'question_id' => $metaId, 'value' => 'SIM', 'tone' => AnswerTone::classify('SIM'), 'created_at' => $at, 'updated_at' => $at],
            ['evaluation_id' => $evaluationId, 'question_id' => $riskId, 'value' => 'CONFORME', 'tone' => AnswerTone::classify('CONFORME'), 'created_at' => $at, 'updated_at' => $at],
        ]);

        $dashboard = Dashboard::query()->create([
            'name' => 'Indicadores NSP',
            'description' => null,
            'active' => true,
        ]);
        $tab = $dashboard->tabs()->create([
            'key' => 'geral',
            'name' => 'Geral',
            'type' => GoalsBySectorTab::TYPE,
            'config' => ['group_pattern' => '/^meta\b/i'],
            'position' => 0,
        ]);
        $dashboard->forms()->attach($formId, ['position' => 1, 'goal' => null]);
        $dashboard->users()->attach($admin->id);

        $from = CarbonImmutable::parse('2026-10-01', 'America/Sao_Paulo')->startOfDay()->utc();
        $to = CarbonImmutable::parse('2026-10-31', 'America/Sao_Paulo')->endOfDay()->utc();
        $payload = (new GoalsBySectorTab)->build(
            $dashboard->fresh(['forms', 'tabs']),
            $tab,
            $from,
            $to,
            Request::create('/'),
        );

        $this->assertSame(2, $payload['summary']['yes']);
        $this->assertSame(1, collect($payload['goals'])->firstWhere('short', 'Meta 1')['yes'] ?? 0);
    }
}
