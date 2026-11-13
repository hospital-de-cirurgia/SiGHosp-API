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
