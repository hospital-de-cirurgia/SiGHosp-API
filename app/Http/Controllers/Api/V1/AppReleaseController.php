<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AppReleaseController extends Controller
{
    public function __invoke(Request $request)
    {
        $platform = (string) $request->query('platform', 'android');

        if ($platform !== 'android') {
            return response()->json([
                'data' => [
                    'platform' => $platform,
                    'min_version_code' => 0,
                    'latest_version_code' => 0,
                    'url' => null,
                    'message' => null,
                ],
            ]);
        }

        $min = max(0, (int) config('app_release.android.min_version_code'));
        $latest = max($min, (int) config('app_release.android.latest_version_code'));
        $url = config('app_release.android.url');
        $message = config('app_release.android.message');

        return response()->json([
            'data' => [
                'platform' => 'android',
                'min_version_code' => $min,
                'latest_version_code' => $latest,
                'url' => is_string($url) && $url !== '' ? $url : null,
                'message' => is_string($message) && $message !== '' ? $message : null,
            ],
        ]);
    }
}
