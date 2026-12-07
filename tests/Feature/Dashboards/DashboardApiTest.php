<?php

namespace Tests\Feature\Dashboards;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_user_lists_shows_and_loads_tabs(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $dashboard = $this->makeDashboard($admin, $form);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/dashboards')
            ->assertOk()
            ->assertJsonPath('data.0.id', $dashboard->id)
            ->assertJsonPath('data.0.tabs.0.key', 'geral');

        $this->getJson("/api/v1/dashboards/{$dashboard->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Painel NSP')
            ->assertJsonCount(2, 'data.tabs');

        $this->getJson("/api/v1/dashboards/{$dashboard->id}/tabs/geral")
            ->assertOk()
            ->assertJsonPath('data.tab.key', 'geral')
            ->assertJsonPath('data.tab.type', 'goals_by_sector')
            ->assertJsonStructure(['data' => ['period', 'summary', 'goals', 'evaluations']]);

        $this->getJson("/api/v1/dashboards/{$dashboard->id}/tabs/alas")
            ->assertOk()
            ->assertJsonPath('data.tab.key', 'alas')
            ->assertJsonPath('data.tab.type', 'sector_history')
            ->assertJsonStructure(['data' => ['month', 'months', 'history', 'by_goal', 'sectors']]);
    }

    public function test_alas_pdf_export_returns_pdf(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        // Sem setores ALA: gera PDF vazio sem queries MySQL (CONVERT_TZ) no SQLite de teste.
        $dashboard = $this->makeDashboard($admin, $form);

        Sanctum::actingAs($admin);

        $response = $this->get("/api/v1/dashboards/{$dashboard->id}/tabs/alas/pdf");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertGreaterThan(1000, strlen($response->getContent()));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_user_without_dashboard_access_is_forbidden(): void
    {
        $admin = $this->actingAsAdmin();
        $outsider = $this->actingAsOperator(modules: ['dashboards']);
        $form = $this->makeForm($admin);
        $dashboard = $this->makeDashboard($admin, $form);

        Sanctum::actingAs($outsider);

        $this->getJson("/api/v1/dashboards/{$dashboard->id}")
            ->assertForbidden();
    }

    public function test_geral_pdf_export_returns_pdf(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $dashboard = $this->makeDashboard($admin, $form);

        Sanctum::actingAs($admin);

        $response = $this->get("/api/v1/dashboards/{$dashboard->id}/tabs/geral/pdf");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertGreaterThan(1000, strlen($response->getContent()));
        $this->assertStringContainsString('geral-', (string) $response->headers->get('content-disposition'));
    }

    public function test_pdf_on_unknown_tab_returns_404(): void
    {
        $admin = $this->actingAsAdmin();
        $form = $this->makeForm($admin);
        $dashboard = $this->makeDashboard($admin, $form);

        Sanctum::actingAs($admin);

        $this->getJson("/api/v1/dashboards/{$dashboard->id}/tabs/inexistente/pdf")
            ->assertNotFound();
    }
}
