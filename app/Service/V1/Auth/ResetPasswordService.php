<?php

namespace App\Service\V1\Auth;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetPasswordService
{
    /**
     * @param  array{email: string, password: string, password_confirmation: string, token: string}  $payload
     */
    public function handle(array $payload): string
    {
        $status = Password::reset(
            $payload,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            },
        );

        return match ($status) {
            Password::PASSWORD_RESET => 'Senha redefinida com sucesso.',
            Password::INVALID_TOKEN => throw new DomainException('Este link de redefinição é inválido ou expirou.', 422),
            Password::INVALID_USER => throw new DomainException('Este link de redefinição é inválido ou expirou.', 422),
            default => throw new DomainException('Não foi possível redefinir a senha.', 422),
        };
    }
}
