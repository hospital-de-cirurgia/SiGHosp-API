<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\ModuleRegistry;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function __invoke(Request $request, ModuleRegistry $modules)
    {
        $data = [];

        foreach ($modules->accessibleBy($request->user()) as $id => $module) {
            $data[] = [
                'id' => $id,
                'name' => $module['name'],
                'description' => $module['description'] ?? null,
                'icon' => $module['icon'] ?? null,
                'base_path' => '/api/v1/'.($module['prefix'] ?? $id),
            ];
        }

        return response()->json(['data' => $data]);
    }
}
