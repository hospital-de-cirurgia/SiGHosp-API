<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Service\V1\Auth\ForgotPasswordService;

class ForgotPasswordController extends Controller
{
    public function __invoke(ForgotPasswordRequest $request, ForgotPasswordService $service)
    {
        $message = $service->handle($request->string('email')->toString());

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }
}
