<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Modules\Dashboards\Services\GeralReportService;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Services\FormService;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_operator_cannot_update_linked_form(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);
        $form->users()->attach($operator);
        Sanctum::actingAs($operator);

        $this->putJson('/api/v1/formularios/forms/'.$form->id, ['name' => 'Changed', 'active' => false])->assertForbidden();
        $this->assertDatabaseHas('forms', ['id' => $form->id, 'name' => 'CHECKLIST TESTE', 'active' => true]);
    }

    public function test_unlinked_operator_cannot_access_other_resources(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator(['formularios', 'dashboards']);
        $form = $this->makeForm($admin);
        $evaluation = Evaluation::query()->create(['form_id' => $form->id, 'created_by' => $admin->id, 'status' => 'draft']);
        $dashboard = $this->makeDashboard($admin, $form);
        Sanctum::actingAs($operator);

        $this->getJson('/api/v1/formularios/forms/'.$form->id)->assertForbidden();
        $this->putJson('/api/v1/formularios/forms/'.$form->id, ['name' => 'Blocked'])->assertForbidden();
        $this->getJson('/api/v1/formularios/evaluations/'.$evaluation->id)->assertForbidden();
        $this->putJson('/api/v1/formularios/evaluations/'.$evaluation->id, ['patient_name' => 'Blocked'])->assertForbidden();
        $this->deleteJson('/api/v1/formularios/evaluations/'.$evaluation->id)->assertForbidden();
        $this->postJson('/api/v1/formularios/evaluations/'.$evaluation->id.'/confirm')->assertForbidden();
        $this->postJson('/api/v1/formularios/evaluations/'.$evaluation->id.'/star')->assertForbidden();
        $this->getJson('/api/v1/formularios/evaluations?status=draft')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/dashboards/'.$dashboard->id.'/tabs/geral')->assertForbidden();
        $this->getJson('/api/v1/dashboards/'.$dashboard->id.'/tabs/geral/pdf')->assertForbidden();
        $this->assertDatabaseHas('evaluations', ['id' => $evaluation->id, 'patient_name' => null, 'deleted_at' => null]);
    }

    public function test_revocation_immediately_removes_patient_data_and_cached_counts(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);
        $form->users()->attach($operator);
        Evaluation::query()->create(['form_id' => $form->id, 'created_by' => $admin->id, 'status' => 'draft', 'patient_name' => 'SYNTHETIC PATIENT']);
        Sanctum::actingAs($operator);
        $this->app->instance('env', 'audit');
        try {
            $this->getJson('/api/v1/formularios/evaluations?status=draft')->assertOk()->assertJsonPath('data.0.patient_name', 'SYNTHETIC PATIENT');
            $this->getJson('/api/v1/formularios/evaluations/summary')->assertOk()->assertJsonPath('data.drafts', 1);
            app(FormService::class)->syncUsers($form, []);

            $this->getJson('/api/v1/formularios/evaluations?status=draft')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson('/api/v1/formularios/evaluations/summary')->assertOk()->assertJsonPath('data.drafts', 0);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_linked_operator_can_still_delete_another_authors_evaluation(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin);
        $form->users()->attach($operator);
        $evaluation = Evaluation::query()->create(['form_id' => $form->id, 'created_by' => $admin->id, 'status' => 'draft']);
        Sanctum::actingAs($operator);

        $this->deleteJson('/api/v1/formularios/evaluations/'.$evaluation->id)->assertOk();
        $this->assertSoftDeleted('evaluations', ['id' => $evaluation->id]);
    }

    public function test_saving_evaluation_clears_previous_confirmation(): void
    {
        $admin = $this->actingAsAdmin();
        $operator = $this->actingAsOperator();
        $form = $this->makeForm($admin, ['questions' => [['text' => 'Optional', 'input_type' => 'text', 'required' => false]]]);
        $form->users()->attach($operator);
        $evaluation = Evaluation::query()->create(['form_id' => $form->id, 'created_by' => $admin->id, 'status' => 'saved', 'confirmed_at' => now(), 'confirmed_by' => $admin->id]);
        Sanctum::actingAs($operator);

        $this->putJson('/api/v1/formularios/evaluations/'.$evaluation->id, ['patient_name' => 'CHANGED'])->assertOk()->assertJsonPath('data.confirmed', false);
        $this->assertDatabaseHas('evaluations', ['id' => $evaluation->id, 'patient_name' => 'CHANGED', 'confirmed_at' => null, 'confirmed_by' => null]);
    }

    public function test_nested_sometimes_rule_rejects_missing_sentinel(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/formularios/forms/'.$form->id, [
            'name' => 'Invalid update',
            'questions' => [['text' => 'Invalid', 'input_type' => 'text', 'group_type' => '__missing__']],
        ])->assertUnprocessable()->assertJsonValidationErrors('questions.0.group_type');
        $this->assertDatabaseMissing('questions', ['form_id' => $form->id, 'group_type' => '__missing__']);
    }

    public function test_login_token_expires_after_configured_lifetime(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['username' => 'audit.user', 'password' => 'synthetic-audit-password']);
        $login = $this->postJson('/api/v1/auth/login', ['username' => 'audit.user', 'password' => 'synthetic-audit-password'])->assertOk();
        $this->assertNotNull($user->tokens()->first()->expires_at);
        $token = $login->json('data.token');
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertOk();
        $this->travel((int) config('sanctum.expiration') + 1)->minutes();
        $this->app->make('auth')->forgetGuards();

        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_legacy_token_without_expiry_also_expires(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $token = $user->createToken('web');
        $token->accessToken->forceFill(['created_at' => now()->subMinutes((int) config('sanctum.expiration') + 1)])->save();

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_pdf_rejects_token_in_query_string(): void
    {
        $admin = $this->actingAsAdmin();
        $dashboard = $this->makeDashboard($admin, $this->makeForm($admin));
        $token = $admin->createToken('web')->plainTextToken;

        $this->getJson('/api/v1/dashboards/'.$dashboard->id.'/tabs/geral/pdf?token='.urlencode($token))->assertUnauthorized();
    }

    public function test_pdf_accepts_bearer_and_limits_repeated_exports(): void
    {
        $admin = $this->actingAsAdmin();
        $dashboard = $this->makeDashboard($admin, $this->makeForm($admin));
        $this->mock(GeralReportService::class)->shouldReceive('download')->times(6)->andReturn(response('%PDF synthetic', 200, ['Content-Type' => 'application/pdf']));
        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('web')->plainTextToken);
        $url = '/api/v1/dashboards/'.$dashboard->id.'/tabs/geral/pdf';

        for ($i = 0; $i < 6; $i++) {
            $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->getJson($url)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_concurrent_pdf_export_is_rejected_before_rendering(): void
    {
        $admin = $this->actingAsAdmin();
        $dashboard = $this->makeDashboard($admin, $this->makeForm($admin));
        Sanctum::actingAs($admin);
        $this->mock(GeralReportService::class)->shouldNotReceive('download');
        $lock = Cache::lock('dashboard.pdf.user.'.$admin->id, 180);
        $this->assertTrue($lock->get());
        try {
            $this->getJson('/api/v1/dashboards/'.$dashboard->id.'/tabs/geral/pdf')->assertStatus(429);
        } finally {
            $lock->release();
        }
    }

    public function test_dashboard_rejects_unbounded_date_range(): void
    {
        $admin = $this->actingAsAdmin();
        $dashboard = $this->makeDashboard($admin, $this->makeForm($admin));
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/dashboards/'.$dashboard->id.'/tabs/geral?from=2000-01-01&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_password_recovery_rejects_oversized_email(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => str_repeat('a', 255).'@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_seeder_without_explicit_credentials_creates_no_admin(): void
    {
        config(['auth.bootstrap_admin' => []]);
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_seeder_does_not_overwrite_or_promote_existing_account(): void
    {
        $user = User::factory()->create(['username' => 'existing.admin', 'password' => 'existing-secret-password']);
        config(['auth.bootstrap_admin' => ['username' => $user->username, 'email' => $user->email, 'password' => 'replacement-password']]);

        $this->seed(DatabaseSeeder::class);
        $this->assertTrue(Hash::check('existing-secret-password', $user->fresh()->password));
        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_seeder_can_provision_admin_with_explicit_credentials(): void
    {
        config(['auth.bootstrap_admin' => ['username' => 'bootstrap.user', 'email' => 'bootstrap@example.com', 'password' => 'unique-bootstrap-password']]);
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'bootstrap.user')->firstOrFail();

        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->canAccessModule('formularios'));
        $this->assertTrue($user->canAccessModule('dashboards'));
        $this->assertTrue(Hash::check('unique-bootstrap-password', $user->password));
    }
}
