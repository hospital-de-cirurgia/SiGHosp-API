<?php

namespace Modules\Formularios\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Formularios\Http\Resources\OverviewResource;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Services\OverviewService;

class OverviewController extends Controller
{
    public function __invoke(Request $request, OverviewService $overview)
    {
        $this->authorize('viewAny', Evaluation::class);

        return response()->json([
            'data' => new OverviewResource($overview->build($request->user())),
        ]);
    }
}
