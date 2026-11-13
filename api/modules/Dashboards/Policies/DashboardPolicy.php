<?php

namespace Modules\Dashboards\Policies;

use App\Models\User;
use Modules\Dashboards\Models\Dashboard;

class DashboardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessModule('dashboards');
    }

    public function view(User $user, Dashboard $dashboard): bool
    {
        return $this->viewAny($user) && $dashboard->isVisibleTo($user);
    }

    public function export(User $user, Dashboard $dashboard): bool
    {
        return $this->view($user, $dashboard);
    }
}
