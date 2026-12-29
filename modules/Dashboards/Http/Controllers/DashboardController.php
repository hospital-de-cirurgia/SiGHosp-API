<?php

namespace Modules\Dashboards\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Modules\Dashboards\Http\Requests\DashboardTabRequest;
use Modules\Dashboards\Http\Requests\ExportAlaPdfRequest;
use Modules\Dashboards\Http\Resources\DashboardResource;
use Modules\Dashboards\Http\Resources\DashboardTabResource;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Services\AlaReportService;
use Modules\Dashboards\Services\DashboardService;
use Modules\Dashboards\Services\GeralReportService;
use Modules\Dashboards\Services\IndicatorAnalysisExcelService;
use Modules\Dashboards\Tabs\GoalsBySectorTab;
use Modules\Dashboards\Tabs\IndicatorAnalysisTab;
use Modules\Dashboards\Tabs\SectorHistoryTab;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboards): JsonResponse
    {
        $this->authorize('viewAny', Dashboard::class);

        return response()->json([
            'data' => DashboardResource::collection($dashboards->listFor($request->user())),
        ]);
    }

    public function show(Dashboard $dashboard, DashboardService $dashboards): JsonResponse
    {
        $this->authorize('view', $dashboard);

        return response()->json([
            'data' => new DashboardResource($dashboards->loadSummary($dashboard)),
        ]);
    }

    public function tab(
        DashboardTabRequest $request,
        Dashboard $dashboard,
        string $key,
        DashboardService $dashboards,
    ): JsonResponse {
        $this->authorize('view', $dashboard);

        return response()->json([
            'data' => new DashboardTabResource($dashboards->tab($dashboard, $key, $request)),
        ]);
    }

    public function pdf(
        ExportAlaPdfRequest $request,
        Dashboard $dashboard,
        string $key,
        DashboardService $dashboards,
    ): Response {
        $this->authorize('export', $dashboard);

        $reports = match ($dashboards->resolveTab($dashboard, $key)->type) {
            SectorHistoryTab::TYPE => app(AlaReportService::class),
            GoalsBySectorTab::TYPE => app(GeralReportService::class),
            default => throw new NotFoundHttpException,
        };

        $lock = Cache::lock('dashboard.pdf.user.'.$request->user()->id, 180);
        abort_unless($lock->get(), 429, 'Já existe um relatório sendo gerado. Aguarde e tente novamente.');

        try {
            return $reports->download($dashboard, $key, $request)
                ->header('Cache-Control', 'private, no-store');
        } finally {
            $lock->release();
        }
    }

    public function excel(
        ExportAlaPdfRequest $request,
        Dashboard $dashboard,
        string $key,
        DashboardService $dashboards,
        IndicatorAnalysisExcelService $excel,
    ): Response {
        $this->authorize('export', $dashboard);

        if ($dashboards->resolveTab($dashboard, $key)->type !== IndicatorAnalysisTab::TYPE) {
            throw new NotFoundHttpException;
        }

        $lock = Cache::lock('dashboard.excel.user.'.$request->user()->id, 180);
        abort_unless($lock->get(), 429, 'Já existe uma planilha sendo gerada. Aguarde e tente novamente.');

        try {
            return $excel->download($dashboard, $key, $request)
                ->header('Cache-Control', 'private, no-store');
        } finally {
            $lock->release();
        }
    }
}
