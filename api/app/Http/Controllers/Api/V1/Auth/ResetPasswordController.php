<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Service\V1\Auth\ResetPasswordService;

class ResetPasswordController extends Controller
{
    public function __invoke(ResetPasswordRequest $request, ResetPasswordService $service)
    {
        $message = $service->handle($request->safe()->only([
            'email',
            'password',
            'password_confirmation',
            'token',
        ]));

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }
}
