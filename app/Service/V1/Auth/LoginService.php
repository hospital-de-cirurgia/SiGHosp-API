<?php

namespace App\Service\V1\Auth;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginService
{
    /**
     * @return array{token: string, user: User, installation: ?string}
     */
    public function handle(string $username, string $password, bool $android = false, ?string $installation = null): array
    {
        $username = Str::lower(trim($username));
        $user = User::query()->whereRaw('LOWER(username) = ?', [$username])->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new DomainException('Usuário ou senha incorretos.', 422);
        }

        $installation = $android ? ($installation ?? (string) Str::uuid()) : null;
        $name = $android ? 'android:'.hash('sha256', $installation) : 'web';
        $user->tokens()->where(function ($query) use ($name): void {
            $query->where('name', $name)->orWhere('expires_at', '<=', now());
        })->delete();

        return [
            'installation' => $installation,
            'token' => $user->createToken($name, ['*'], now()->addMinutes((int) config('sanctum.expiration')))->plainTextToken,
            'user' => $user,
        ];
    }
}
