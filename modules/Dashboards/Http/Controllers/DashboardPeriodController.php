<?php

namespace Modules\Dashboards\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Services\DashboardPeriodService;

class DashboardPeriodController extends Controller
{
    public function __construct(private readonly DashboardPeriodService $periods) {}

    public function audience(Dashboard $dashboard): JsonResponse
    {
        $this->authorize('publishIndicators', $dashboard);

        return response()->json(['data' => [
            'user_ids' => $dashboard->notification_user_ids,
            'eligible_users' => $this->periods->eligibleUsers($dashboard)->orderBy('name')->get(['id', 'name', 'username']),
        ]]);
    }

    public function updateAudience(Request $request, Dashboard $dashboard): JsonResponse
    {
        $this->authorize('publishIndicators', $dashboard);
        $data = $request->validate([
            'user_ids' => ['present', 'nullable', 'array', 'list', 'min:1', 'max:500'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $ids = $data['user_ids'];
        if ($ids !== null && $this->periods->eligibleUsers($dashboard)->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['user_ids' => 'Selecione apenas usuários com acesso ao painel.']);
        }
        $dashboard->notification_user_ids = $ids;
        $dashboard->save();

        return response()->json(['data' => ['user_ids' => $ids]]);
    }

    public function show(Request $request, Dashboard $dashboard, string $month): JsonResponse
    {
        $this->authorize('publishIndicators', $dashboard);
        validator(compact('month'), ['month' => ['required', 'date_format:Y-m']])->validate();

        $period = $this->periods->period($dashboard, $month);
        if ($request->boolean('preview') && $period->status !== 'published') {
            $period->preview = $this->periods->preview($dashboard, $month, $period->revision);
        }

        return response()->json(['data' => $period])->header('Cache-Control', 'private, no-store');
    }

    public function transition(Request $request, Dashboard $dashboard, string $month, string $transition): JsonResponse
    {
        $this->authorize('publishIndicators', $dashboard);
        $data = validator(['month' => $month, 'revision' => $request->input('revision', 0), 'signature' => $request->input('signature')], [
            'month' => ['required', 'date_format:Y-m'],
            'revision' => ['required', 'integer', 'min:0'],
            'signature' => ['nullable', 'string', 'size:64'],
        ])->validate();

        return response()->json(['data' => $this->periods->transition(
            $request->user(), $dashboard, $month, $transition, (int) $data['revision'], $data['signature']
        )]);
    }
}
