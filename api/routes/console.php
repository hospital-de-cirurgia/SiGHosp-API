<?php

use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Artisan;

Artisan::command('module:grant {email} {module}', function (ModuleRegistry $modules, string $email, string $module) {
    if ($modules->find($module) === null) {
        $this->error("Módulo [{$module}] não existe ou está desativado.");

        return 1;
    }

    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("Usuário [{$email}] não encontrado.");

        return 1;
    }

    $user->modules()->firstOrCreate(['module' => $module]);
    $this->info("Módulo [{$module}] liberado para {$user->name}.");

    return 0;
})->purpose('Libera um módulo do SIGHOSP para um usuário');

Artisan::command('module:revoke {email} {module}', function (string $email, string $module) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("Usuário [{$email}] não encontrado.");

        return 1;
    }

    $user->modules()->where('module', $module)->delete();
    $this->info("Módulo [{$module}] removido de {$user->name}.");

    return 0;
})->purpose('Remove o acesso de um usuário a um módulo do SIGHOSP');
