<?php

namespace Tests\Feature;

use Modules\Dashboards\Services\AlaReportService;
use Modules\Dashboards\Services\DashboardService;
use Modules\Formularios\Services\EvaluationService;
use Modules\Formularios\Services\FormService;
use Modules\Formularios\Services\OverviewService;
use Modules\Formularios\Services\SectorService;
use Tests\TestCase;

class ModuleApiArchitectureTest extends TestCase
{
    public function test_protected_module_routes_require_authentication(): void
    {
        foreach ([
            '/api/v1/formularios/overview',
            '/api/v1/formularios/forms',
            '/api/v1/formularios/forms/summary',
            '/api/v1/formularios/evaluations',
            '/api/v1/formularios/evaluations/summary',
            '/api/v1/formularios/sectors',
            '/api/v1/dashboards',
            '/api/v1/dashboards/overview',
            '/api/v1/admin/users',
            '/api/v1/admin/meta',
        ] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
    }

    public function test_services_resolve_from_container(): void
    {
        $this->assertInstanceOf(FormService::class, $this->app->make(FormService::class));
        $this->assertInstanceOf(EvaluationService::class, $this->app->make(EvaluationService::class));
        $this->assertInstanceOf(SectorService::class, $this->app->make(SectorService::class));
        $this->assertInstanceOf(OverviewService::class, $this->app->make(OverviewService::class));
        $this->assertInstanceOf(DashboardService::class, $this->app->make(DashboardService::class));
        $this->assertInstanceOf(AlaReportService::class, $this->app->make(AlaReportService::class));
    }
}
