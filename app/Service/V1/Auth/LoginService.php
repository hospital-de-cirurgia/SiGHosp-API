<?php

namespace App\Service\V1\Auth;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginService
{
    /**
     * @return array{token: string, user: User}
     */
    public function handle(string $username, string $password): array
    {
        $username = Str::lower(trim($username));
        $user = User::query()->whereRaw('LOWER(username) = ?', [$username])->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new DomainException('Usuário ou senha incorretos.', 422);
        }

        $user->tokens()->where('name', 'web')->delete();

        return [
            'token' => $user->createToken('web', ['*'], now()->addMinutes((int) config('sanctum.expiration')))->plainTextToken,
            'user' => $user,
        ];
    }
}
