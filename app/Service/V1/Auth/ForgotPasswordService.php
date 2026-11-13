<?php

namespace App\Service\V1\Auth;

use App\Exceptions\DomainException;
use Illuminate\Support\Facades\Password;

class ForgotPasswordService
{
    public function handle(string $email): string
    {
        $status = Password::sendResetLink(['email' => $email]);

        if ($status === Password::RESET_THROTTLED) {
            throw new DomainException('Aguarde um momento antes de solicitar outro e-mail.', 429);
        }

        return 'Se o e-mail estiver cadastrado, enviaremos um link para redefinir a senha.';
    }
}
