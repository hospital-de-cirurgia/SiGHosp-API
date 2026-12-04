<?php

namespace Tests\Feature\Formularios;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class EvaluationApiTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_saved_summary_uses_indicator_options_and_excludes_disabled_questions(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin, ['questions' => [
            ['text' => 'Legacy', 'input_type' => 'radio', 'required' => true, 'options' => [['label' => 'SIM']]],
            ['text' => 'Configured', 'input_type' => 'radio', 'required' => true, 'generates_indicator' => true,
                'options' => [['label' => 'Falhou', 'indicator_tone' => 'no']]],
            ['text' => 'Not applicable', 'input_type' => 'radio', 'required' => true, 'generates_indicator' => true,
                'options' => [['label' => 'Fora do escopo', 'indicator_tone' => 'na'], ['label' => 'Adequado', 'indicator_tone' => 'yes']]],
            ['text' => 'Disabled', 'input_type' => 'radio', 'required' => true, 'generates_indicator' => false,
                'options' => [['label' => 'SIM']]],
        ]]);
        $questions = $form->questions()->orderBy('id')->pluck('id');
        $values = ['SIM', 'Falhou', 'Fora do escopo', 'SIM'];
        Sanctum::actingAs($admin);
        $response = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id, 'status' => 'saved',
            'answers' => $questions->map(fn ($id, $index) => ['question_id' => $id, 'value' => $values[$index]])->all(),
        ])->assertCreated()->assertJsonPath('data.confirmed', false)
            ->assertJsonPath('meta.conformity', ['yes' => 1, 'no' => 1, 'na' => 1, 'rate' => 50]);

        $id = $response->json('data.id');
        $this->assertDatabaseHas('answers', ['evaluation_id' => $id, 'question_id' => $questions[1], 'value' => 'Falhou']);
        $this->postJson("/api/v1/formularios/evaluations/{$id}/confirm")->assertOk()
            ->assertJsonPath('meta.conformity.rate', 50);
    }

    public function test_summary_has_no_percentage_when_only_not_applicable_and_is_null_without_indicators(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $question = $form->questions()->firstOrFail();
        Sanctum::actingAs($admin);
        $response = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id, 'status' => 'saved',
            'answers' => [['question_id' => $question->id, 'value' => 'N/A']],
        ])->assertCreated()->assertJsonPath('meta.conformity', ['yes' => 0, 'no' => 0, 'na' => 1, 'rate' => null]);

        $id = $response->json('data.id');
        $this->putJson("/api/v1/formularios/evaluations/{$id}", [
            'answers' => [['question_id' => $question->id, 'value' => 'SIM']],
        ])->assertOk()->assertJsonPath('meta.conformity.rate', 100);

        $question->update(['generates_indicator' => false]);
        $this->putJson("/api/v1/formularios/evaluations/{$id}", [
            'answers' => [['question_id' => $question->id, 'value' => 'SIM']],
        ])->assertOk()->assertJsonPath('meta.conformity', null);
    }

    public function test_operator_creates_lists_updates_stars_confirms_and_deletes_evaluation(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);
        $form->users()->syncWithoutDetaching([$operator->id]);
        $questionId = $form->questions()->firstOrFail()->id;

        Sanctum::actingAs($operator);

        $create = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'patient_name' => 'Paciente Teste',
            'attendance_number' => 'A-1',
            'status' => 'saved',
            'answers' => [
                ['question_id' => $questionId, 'value' => 'SIM'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.patient_name', 'Paciente Teste')
            ->assertJsonPath('data.status', 'saved');

        $evaluationId = $create->json('data.id');

        $this->getJson('/api/v1/formularios/evaluations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $evaluationId)
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/formularios/evaluations/summary')
            ->assertOk()
            ->assertJsonPath('data.saved', 1)
            ->assertJsonPath('data.drafts', 0);

        $this->getJson("/api/v1/formularios/evaluations/{$evaluationId}")
            ->assertOk()
            ->assertJsonPath('data.id', $evaluationId);

        $this->putJson("/api/v1/formularios/evaluations/{$evaluationId}", [
            'patient_name' => 'Paciente Atualizado',
            'status' => 'saved',
            'answers' => [
                ['question_id' => $questionId, 'value' => 'NÃO'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.patient_name', 'Paciente Atualizado');

        $this->postJson("/api/v1/formularios/evaluations/{$evaluationId}/star")
            ->assertOk()
            ->assertJsonPath('data.starred', true);

        $this->postJson("/api/v1/formularios/evaluations/{$evaluationId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.confirmed', true);

        $this->postJson("/api/v1/formularios/evaluations/{$evaluationId}/confirm")
            ->assertOk()
            ->assertJsonPath('data.confirmed', false);

        $this->deleteJson("/api/v1/formularios/evaluations/{$evaluationId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/formularios/evaluations/summary')
            ->assertOk()
            ->assertJsonPath('data.saved', 0);
    }

    public function test_custom_identification_fields_are_stored_and_returned(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $form->identificationFieldDefs()->create([
            'key' => 'leito_paciente',
            'label' => 'Leito',
            'input_type' => 'text',
            'required' => false,
            'position' => 3,
        ]);
        $form->identificationFieldDefs()->create([
            'key' => 'auditor_responsavel',
            'label' => 'Avaliador',
            'input_type' => 'text',
            'required' => false,
            'position' => 4,
        ]);
        $questionId = $form->questions()->firstOrFail()->id;

        Sanctum::actingAs($admin);

        $evaluationId = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'status' => 'saved',
            'identification' => [
                'leito_paciente' => '12A',
                'auditor_responsavel' => 'Cecilia Castro',
            ],
            'answers' => [
                ['question_id' => $questionId, 'value' => 'SIM'],
            ],
        ])->assertCreated()->json('data.id');

        $values = collect($this->getJson("/api/v1/formularios/evaluations/{$evaluationId}")->assertOk()->json('data.identification_values'));

        $this->assertSame('12A', $values->firstWhere('key', 'leito_paciente')['value'] ?? null);
        $this->assertSame('Cecilia Castro', $values->firstWhere('key', 'auditor_responsavel')['value'] ?? null);
    }

    public function test_draft_keeps_bed_and_auditor_when_the_form_is_saved(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $bed = $form->identificationFieldDefs()->create([
            'key' => 'leito_paciente',
            'label' => 'Leito',
            'input_type' => 'text',
            'required' => false,
            'position' => 3,
        ]);
        $form->identificationFieldDefs()->create([
            'key' => 'auditor_responsavel',
            'label' => 'Avaliador',
            'input_type' => 'text',
            'required' => false,
            'position' => 4,
        ]);
        $questionId = $form->questions()->firstOrFail()->id;

        Sanctum::actingAs($admin);

        $evaluationId = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'status' => 'draft',
            'attendance_number' => '523787',
            'identification' => [
                'leito_paciente' => 'G04',
                'auditor_responsavel' => 'Thauan',
            ],
            'answers' => [
                ['question_id' => $questionId, 'value' => 'SIM'],
            ],
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/formularios/forms/{$form->id}", [
            'name' => $form->name,
            'active' => true,
            'identification_fields' => [
                ['key' => 'leito_paciente', 'label' => 'Leito do paciente', 'input_type' => 'text', 'required' => false],
                ['key' => 'auditor_responsavel', 'label' => 'Avaliador', 'input_type' => 'text', 'required' => false],
            ],
        ])->assertOk();

        $values = collect($this->getJson("/api/v1/formularios/evaluations/{$evaluationId}")->assertOk()->json('data.identification_values'));

        $this->assertSame($bed->id, $values->firstWhere('key', 'leito_paciente')['field_id'] ?? null);
        $this->assertSame('G04', $values->firstWhere('key', 'leito_paciente')['value'] ?? null);
        $this->assertSame('Thauan', $values->firstWhere('key', 'auditor_responsavel')['value'] ?? null);
    }

    public function test_draft_cannot_be_confirmed(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin, [
            'questions' => [
                [
                    'text' => 'Observação',
                    'input_type' => 'text',
                    'required' => false,
                ],
            ],
        ]);
        $form->users()->syncWithoutDetaching([$operator->id]);

        Sanctum::actingAs($operator);

        $evaluationId = $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'status' => 'draft',
            'answers' => [],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/formularios/evaluations/{$evaluationId}/confirm")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_visibility_rule_hides_required_questions_for_matched_sector(): void
    {
        $admin = $this->actingAsAdmin();
        $sector = $this->makeSector('CENTRO CIRURGICO GERAL');
        $form = $this->makeForm($admin, [
            'identification' => [
                'patient' => 'optional',
                'sector' => 'required',
                'attendance' => 'optional',
            ],
            'sector_ids' => [$sector->id],
            'questions' => [
                [
                    'text' => 'Paciente identificado?',
                    'group_name' => 'Meta 1 - Identificação',
                    'group_name_slim' => 'Meta 1',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [
                        ['label' => 'SIM'],
                        ['label' => 'NÃO'],
                    ],
                ],
                [
                    'text' => 'Round multiprofissional está registrado na UTI?',
                    'group_name' => 'Meta 2 - Comunicação Efetiva',
                    'group_name_slim' => 'Meta 2',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [
                        ['label' => 'CONFORME'],
                        ['label' => 'NÃO CONFORME'],
                        ['label' => 'NÃO SE APLICA'],
                    ],
                ],
            ],
        ]);

        $questions = $form->questions()->orderBy('position')->get();
        $mainId = (int) $questions[0]->id;
        $hiddenId = (int) $questions[1]->id;

        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/formularios/forms/{$form->id}", [
            'name' => $form->name,
            'sector_ids' => [$sector->id],
            'visibility_rules' => [
                [
                    'name' => 'Centro Cirúrgico — esconder UTI',
                    'match_type' => 'sector_pattern',
                    'match_value' => ['pattern' => '/CENTRO\s*CIR[UÚ]RG/iu'],
                    'effect' => 'hide',
                    'question_ids' => [$hiddenId],
                ],
            ],
        ])->assertOk();

        $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'sector_id' => $sector->id,
            'status' => 'saved',
            'answers' => [
                ['question_id' => $mainId, 'value' => 'SIM'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'saved');

        $ward = $this->makeSector('ALA A');
        $form->allowedSectors()->syncWithoutDetaching([$ward->id]);

        $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'sector_id' => $ward->id,
            'status' => 'saved',
            'answers' => [
                ['question_id' => $mainId, 'value' => 'SIM'],
            ],
        ])->assertStatus(422);
    }

    public function test_overview_returns_summary_and_recent(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $questionId = $form->questions()->firstOrFail()->id;

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'patient_name' => 'Recente',
            'status' => 'saved',
            'answers' => [
                ['question_id' => $questionId, 'value' => 'SIM'],
            ],
        ])->assertCreated();

        $this->getJson('/api/v1/formularios/overview')
            ->assertOk()
            ->assertJsonPath('data.summary.saved', 1)
            ->assertJsonPath('data.summary.forms_active', 1)
            ->assertJsonPath('data.recent.0.patient_name', 'Recente');
    }
}
