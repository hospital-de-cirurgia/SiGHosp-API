<?php

namespace Tests\Feature\Formularios;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class FormApiTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_admin_crud_forms(): void
    {
        $admin = $this->actingAsAdmin();
        Sanctum::actingAs($admin);

        $create = $this->postJson('/api/v1/formularios/forms', [
            'name' => 'Checklist NSP',
            'active' => true,
            'identification' => [
                'patient' => 'optional',
                'sector' => 'off',
                'attendance' => 'optional',
            ],
            'questions' => [
                [
                    'text' => 'Identificação correta?',
                    'group_name' => 'Meta 1',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
            ],
        ])->assertCreated();

        $formId = $create->json('data.id');
        $this->assertNotNull($formId);

        $this->getJson('/api/v1/formularios/forms')
            ->assertOk()
            ->assertJsonPath('data.0.id', $formId)
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/formularios/forms/summary')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.active', 1);

        $this->getJson("/api/v1/formularios/forms/{$formId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'CHECKLIST NSP')
            ->assertJsonCount(1, 'data.questions');

        $known = $create->json('data.updated_at');
        $this->getJson("/api/v1/formularios/forms/{$formId}?known=".urlencode((string) $known))
            ->assertOk()
            ->assertJsonPath('unchanged', true)
            ->assertJsonPath('data', null);

        $this->putJson("/api/v1/formularios/forms/{$formId}", [
            'name' => 'Checklist NSP atualizado',
            'active' => true,
            'questions' => [
                [
                    'text' => 'Identificação correta?',
                    'group_name' => 'Meta 1',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.name', 'CHECKLIST NSP ATUALIZADO');

        $this->deleteJson("/api/v1/formularios/forms/{$formId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/formularios/forms/summary')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_question_icon_url_is_saved_returned_and_preserved_when_omitted(): void
    {
        $admin = $this->actingAsAdmin();
        Sanctum::actingAs($admin);
        $iconUrl = 'https://cdn.example.org/icons/patient.svg';

        $created = $this->postJson('/api/v1/formularios/forms', [
            'name' => 'Formulário com ícone',
            'questions' => [[
                'text' => 'Identificação correta?',
                'icon_url' => $iconUrl,
                'input_type' => 'text',
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.questions.0.icon_url', $iconUrl);

        $formId = $created->json('data.id');
        $questionId = $created->json('data.questions.0.id');
        $this->assertDatabaseHas('questions', ['id' => $questionId, 'icon_url' => $iconUrl]);

        $this->putJson("/api/v1/formularios/forms/{$formId}", [
            'name' => 'Formulário com ícone atualizado',
            'questions' => [[
                'id' => $questionId,
                'text' => 'Identificação correta?',
                'input_type' => 'text',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.questions.0.icon_url', $iconUrl);
    }

    public function test_question_icon_url_rejects_non_http_schemes(): void
    {
        Sanctum::actingAs($this->actingAsAdmin());

        $this->postJson('/api/v1/formularios/forms', [
            'name' => 'Formulário com URL inválida',
            'questions' => [[
                'text' => 'Pergunta',
                'icon_url' => 'javascript:alert(1)',
                'input_type' => 'text',
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['questions.0.icon_url']);
    }

    public function test_forms_can_be_filtered_by_sector_and_sorted_before_pagination(): void
    {
        $admin = $this->actingAsAdmin();
        $sector = $this->makeSector('UTI');
        $otherSector = $this->makeSector('CENTRO CIRURGICO');
        $older = $this->makeForm($admin, ['name' => 'ALFA', 'sector_id' => $sector->id]);
        $newer = $this->makeForm($admin, ['name' => 'ZETA', 'sector_id' => $sector->id]);
        $this->makeForm($admin, ['name' => 'A OUTRO SETOR', 'sector_id' => $otherSector->id]);
        $older->forceFill(['updated_at' => now()->subDay()])->save();
        $newer->forceFill(['updated_at' => now()])->save();

        Sanctum::actingAs($admin);
        $url = "/api/v1/formularios/forms?sector_id={$sector->id}&active=1&per_page=1";

        $this->getJson($url.'&sort=name')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $older->id);

        $this->getJson($url.'&sort=name&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id);

        $this->getJson($url.'&sort=updated')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id);

        $this->getJson('/api/v1/formularios/forms?sector_id=0&sort=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sector_id', 'sort']);
    }

    public function test_operator_can_view_linked_form_but_not_manage(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);
        $form->users()->sync([$operator->id]);

        Sanctum::actingAs($operator);

        $this->getJson('/api/v1/formularios/forms')
            ->assertOk()
            ->assertJsonPath('data.0.id', $form->id);

        $this->postJson('/api/v1/formularios/forms', [
            'name' => 'Negado',
            'questions' => [
                ['text' => 'Q', 'input_type' => 'text', 'required' => false],
            ],
        ])->assertForbidden();
    }

    public function test_admin_syncs_form_users(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);

        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/formularios/forms/{$form->id}/users", [
            'user_ids' => [$operator->id],
        ])->assertOk()
            ->assertJsonPath('data.0.id', $operator->id);

        $this->getJson("/api/v1/formularios/forms/{$form->id}/users")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_explicit_indicator_reclassifies_historical_answers_without_changing_them(): void
    {
        $admin = $this->actingAsAdmin();
        $questionPayload = [
            'text' => 'Houve higienização?',
            'group_name' => 'Meta 5',
            'input_type' => 'radio',
            'options' => [['label' => 'HOUVE HIGIENIZAÇÃO'], ['label' => 'NÃO']],
        ];
        $form = $this->makeForm($admin, ['name' => 'Higiene das mãos', 'questions' => [$questionPayload]]);
        $dashboard = $this->makeDashboard($admin, $form);
        $question = $form->questions->first();
        Sanctum::actingAs($admin);

        foreach (['HOUVE HIGIENIZAÇÃO', 'NÃO'] as $value) {
            $evaluation = $this->postJson('/api/v1/formularios/evaluations', [
                'form_id' => $form->id,
                'status' => 'saved',
                'answers' => [['question_id' => $question->id, 'value' => $value]],
            ])->assertCreated();
            $this->postJson('/api/v1/formularios/evaluations/'.$evaluation->json('data.id').'/confirm')->assertOk();
        }

        $path = "/api/v1/dashboards/{$dashboard->id}/tabs/geral";
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.summary.yes', 0)
            ->assertJsonPath('data.summary.no', 1);

        $this->putJson("/api/v1/formularios/forms/{$form->id}", [
            'name' => $form->name,
            'questions' => [[
                ...$questionPayload,
                'id' => $question->id,
                'generates_indicator' => true,
                'options' => [
                    ['label' => 'HOUVE HIGIENIZAÇÃO', 'indicator_tone' => 'yes'],
                    ['label' => 'NÃO', 'indicator_tone' => 'na'],
                ],
            ]],
        ])->assertOk()
            ->assertJsonPath('data.questions.0.generates_indicator', true)
            ->assertJsonPath('data.questions.0.options.0.indicator_tone', 'yes')
            ->assertJsonPath('data.questions.0.options.0.id', $question->options->first()->id);

        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.summary.yes', 1)
            ->assertJsonPath('data.summary.no', 0)
            ->assertJsonPath('data.summary.na', 1)
            ->assertJsonPath('data.goals.0.name', 'Meta 5');
        $this->assertDatabaseHas('answers', [
            'question_id' => $question->id,
            'value' => 'HOUVE HIGIENIZAÇÃO',
            'tone' => null,
        ]);

        $this->putJson("/api/v1/formularios/forms/{$form->id}", [
            'name' => $form->name,
            'questions' => [[...$questionPayload, 'id' => $question->id, 'generates_indicator' => false]],
        ])->assertOk()->assertJsonPath('data.questions.0.generates_indicator', false);

        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.summary.yes', 0)
            ->assertJsonPath('data.summary.no', 0)
            ->assertJsonPath('data.summary.na', 0);
    }

    public function test_explicit_indicator_requires_classifying_each_option(): void
    {
        Sanctum::actingAs($this->actingAsAdmin());

        $this->postJson('/api/v1/formularios/forms', [
            'name' => 'Indicador incompleto',
            'questions' => [[
                'text' => 'Pergunta',
                'input_type' => 'radio',
                'generates_indicator' => true,
                'options' => [
                    ['label' => 'Opção 1', 'indicator_tone' => 'yes'],
                    ['label' => 'Opção 2'],
                ],
            ]],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('forms', ['name' => 'INDICADOR INCOMPLETO']);
    }

    public function test_deactivate_question_keeps_id_even_with_evaluations(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin, [
            'questions' => [
                [
                    'text' => 'Pergunta A',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
                [
                    'text' => 'Pergunta B',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
            ],
        ]);

        $questions = $form->questions()->orderBy('position')->get();
        $keepId = (int) $questions[0]->id;
        $dropId = (int) $questions[1]->id;

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/formularios/evaluations', [
            'form_id' => $form->id,
            'status' => 'saved',
            'answers' => [
                ['question_id' => $keepId, 'value' => 'SIM'],
                ['question_id' => $dropId, 'value' => 'NÃO'],
            ],
        ])->assertCreated();

        $this->putJson("/api/v1/formularios/forms/{$form->id}", [
            'name' => $form->name,
            'questions' => [
                [
                    'id' => $keepId,
                    'text' => 'Pergunta A',
                    'input_type' => 'radio',
                    'required' => true,
                    'active' => true,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
                [
                    'id' => $dropId,
                    'text' => 'Pergunta B',
                    'input_type' => 'radio',
                    'required' => true,
                    'active' => false,
                    'options' => [['label' => 'SIM'], ['label' => 'NÃO']],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.questions.0.id', $keepId)
            ->assertJsonPath('data.questions.0.active', true)
            ->assertJsonPath('data.questions.1.id', $dropId)
            ->assertJsonPath('data.questions.1.active', false);

        $this->assertSoftDeleted('questions', ['id' => $dropId]);
        $this->assertDatabaseHas('questions', ['id' => $keepId, 'deleted_at' => null]);
    }
}
