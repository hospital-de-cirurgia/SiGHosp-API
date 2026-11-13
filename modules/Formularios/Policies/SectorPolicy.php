<?php

namespace Modules\Formularios\Policies;

use App\Auth\Permissions;
use App\Models\User;
use Modules\Formularios\Models\Sector;

class SectorPolicy
{
    public function viewAny(User $user): bool
    {
        // Listar setores é necessário para avaliação/editor; qualquer um com acesso ao módulo de forms/evals.
        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_VIEW)
            || $user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE)
            || $user->hasPermission(Permissions::FORMULARIOS_EVALUATIONS_MANAGE)
            || $user->hasPermission(Permissions::FORMULARIOS_SECTORS_MANAGE);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_SECTORS_MANAGE);
    }

    public function update(User $user, Sector $sector): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_SECTORS_MANAGE);
    }
}
