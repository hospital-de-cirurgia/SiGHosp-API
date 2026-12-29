<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class LogoutController extends Controller
{
    public function __invoke(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            DB::table('push_devices')->where('access_token_id', $token->getKey())->delete();
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Sessão encerrada.',
            'data' => null,
        ]);
    }
}
