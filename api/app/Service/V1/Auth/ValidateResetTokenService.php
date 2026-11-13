<?php

namespace App\Service\V1\Auth;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\Password;

class ValidateResetTokenService
{
    public function handle(string $email, string $token): void
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Password::broker()->getRepository()->exists($user, $token)) {
            throw new DomainException('Este link de redefinição é inválido ou expirou.', 422);
        }
    }
}
