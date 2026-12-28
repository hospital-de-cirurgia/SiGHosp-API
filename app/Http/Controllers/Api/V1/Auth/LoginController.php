<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Service\V1\Auth\LoginService;

class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, LoginService $login)
    {
        $result = $login->handle($request->string('username')->toString(), $request->string('password')->toString(), $request->input('client') === 'android', $request->input('installation'));

        return response()->json([
            'success' => true,
            'message' => 'Login realizado.',
            'data' => [
                'token' => $result['token'],
                'installation' => $result['installation'],
                // resolve() evita envelope `{ data: ... }` aninhado dentro de data.user
                'user' => (new UserResource($result['user']))->resolve(),
            ],
        ]);
    }
}
