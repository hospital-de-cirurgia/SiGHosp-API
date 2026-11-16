<?php

namespace Modules\Formularios\Policies;

use App\Auth\Permissions;
use App\Models\User;
use Modules\Formularios\Models\Form;

class FormPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_VIEW)
            || $user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE);
    }

    public function view(User $user, Form $form): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $form->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE);
    }

    public function update(User $user, Form $form): bool
    {
        if ($user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE)) {
            return true;
        }

        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_VIEW)
            && $form->isVisibleTo($user);
    }

    public function delete(User $user, Form $form): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE);
    }

    public function syncUsers(User $user, Form $form): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_FORMS_MANAGE);
    }
}
