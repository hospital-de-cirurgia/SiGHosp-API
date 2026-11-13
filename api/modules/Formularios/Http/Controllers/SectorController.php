<?php

namespace Modules\Formularios\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Formularios\Http\Requests\StoreSectorRequest;
use Modules\Formularios\Http\Resources\SectorResource;
use Modules\Formularios\Models\Sector;
use Modules\Formularios\Services\SectorService;

class SectorController extends Controller
{
    public function index(SectorService $sectors)
    {
        $this->authorize('viewAny', Sector::class);

        return response()->json([
            'data' => SectorResource::collection($sectors->listActive()),
        ]);
    }

    public function store(StoreSectorRequest $request, SectorService $sectors)
    {
        $this->authorize('create', Sector::class);

        $sector = $sectors->create([
            'name' => $request->string('name')->toString(),
            'active' => $request->boolean('active', true),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Setor cadastrado.',
            'data' => new SectorResource($sector),
        ], 201);
    }
}
