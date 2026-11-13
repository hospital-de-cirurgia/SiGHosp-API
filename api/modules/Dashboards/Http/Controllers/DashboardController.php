<?php

namespace Modules\Dashboards\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Dashboards\Http\Requests\DashboardTabRequest;
use Modules\Dashboards\Http\Requests\ExportAlaPdfRequest;
use Modules\Dashboards\Http\Resources\DashboardResource;
use Modules\Dashboards\Http\Resources\DashboardTabResource;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Services\AlaReportService;
use Modules\Dashboards\Services\DashboardService;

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
        AlaReportService $reports,
    ): Response {
        $this->authorize('export', $dashboard);

        return $reports->download($dashboard, $key, $request);
    }
}
