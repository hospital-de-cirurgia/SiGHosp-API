<?php

namespace Modules\Formularios\Policies;

use App\Auth\Permissions;
use App\Models\User;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\Form;

class EvaluationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_EVALUATIONS_VIEW)
            || $user->hasPermission(Permissions::FORMULARIOS_EVALUATIONS_MANAGE);
    }

    public function view(User $user, Evaluation $evaluation): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->formVisible($user, $evaluation->form);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::FORMULARIOS_EVALUATIONS_MANAGE);
    }

    public function update(User $user, Evaluation $evaluation): bool
    {
        if (! $user->hasPermission(Permissions::FORMULARIOS_EVALUATIONS_MANAGE)) {
            return false;
        }

        return $this->formVisible($user, $evaluation->form);
    }

    public function delete(User $user, Evaluation $evaluation): bool
    {
        return $this->update($user, $evaluation);
    }

    private function formVisible(User $user, ?Form $form): bool
    {
        if (! $form) {
            return false;
        }

        return $form->isVisibleTo($user);
    }
}
