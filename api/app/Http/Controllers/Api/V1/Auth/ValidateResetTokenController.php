<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidateResetTokenRequest;
use App\Service\V1\Auth\ValidateResetTokenService;

class ValidateResetTokenController extends Controller
{
    public function __invoke(ValidateResetTokenRequest $request, ValidateResetTokenService $service)
    {
        $service->handle(
            $request->string('email')->toString(),
            $request->string('token')->toString(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Token válido.',
        ]);
    }
}
