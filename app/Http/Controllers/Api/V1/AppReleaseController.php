<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Service\V1\AppReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppReleaseController extends Controller
{
    public function __invoke(Request $request, AppReleaseService $releases): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['sometimes', 'string', 'max:20'],
            'version_code' => ['sometimes', 'integer', 'between:0,2147483647'],
        ]);
        $release = $releases->current($data['platform'] ?? 'android');
        if (isset($data['version_code'])) {
            $code = (int) $data['version_code'];
            $release['current_version_code'] = $code;
            $release['update_available'] = $code < $release['latest_version_code'];
            $release['update_required'] = $code < $release['min_version_code'];
        }

        return response()->json(['data' => $release])->header('Cache-Control', 'no-store');
    }
}
