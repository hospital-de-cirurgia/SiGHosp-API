<?php

namespace Modules\Dashboards\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Dashboards\Models\Dashboard;

class OverviewController extends Controller
{
    public function __invoke()
    {
        $this->authorize('viewAny', Dashboard::class);

        return response()->json([
            'data' => [
                'summary' => [
                    'panels' => 0,
                    'widgets' => 0,
                ],
                'widgets' => [],
            ],
        ]);
    }
}
