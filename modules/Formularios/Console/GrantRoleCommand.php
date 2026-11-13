<?php

namespace Modules\Formularios\Console;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;

class GrantRoleCommand extends Command
{
    protected $signature = 'role:grant {user} {role=administrador : Slug do perfil (administrador|operador)}';

    protected $description = 'Atribui um perfil (role) a um usuário pelo username ou e-mail';

    public function handle(): int
    {
        $login = (string) $this->argument('user');
        $slug = (string) $this->argument('role');

        $user = User::query()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();
        if (! $user) {
            $this->error("Usuário {$login} não encontrado.");

            return self::FAILURE;
        }

        $role = Role::query()->where('slug', $slug)->first();
        if (! $role) {
            $this->error("Perfil {$slug} não encontrado.");

            return self::FAILURE;
        }

        $user->assignRole($slug);
        $this->info("Perfil {$slug} atribuído a {$user->username}.");

        return self::SUCCESS;
    }
}
