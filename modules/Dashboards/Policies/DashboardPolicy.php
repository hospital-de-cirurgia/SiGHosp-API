<?php

namespace Modules\Dashboards\Policies;

use App\Models\User;
use Modules\Dashboards\Models\Dashboard;

class DashboardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->loadMissing('modules')->modules->contains('module', 'dashboards');
    }

    public function view(User $user, Dashboard $dashboard): bool
    {
        return $this->viewAny($user) && $dashboard->isVisibleTo($user);
    }

    public function publishIndicators(User $user, Dashboard $dashboard): bool
    {
        return $user->isAdmin() && $this->view($user, $dashboard);
    }

    public function export(User $user, Dashboard $dashboard): bool
    {
        return $this->view($user, $dashboard);
    }
}
