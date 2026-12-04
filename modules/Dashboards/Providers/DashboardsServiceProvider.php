<?php

namespace Modules\Dashboards\Providers;

use App\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;
use Modules\Dashboards\Console\ConfigureScihHygieneDashboardCommand;
use Modules\Dashboards\Console\CreateDashboardCommand;
use Modules\Dashboards\Console\DashboardAccessCommand;
use Modules\Dashboards\Console\DashboardFormCommand;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Policies\DashboardPolicy;
use Modules\Dashboards\Tabs\TabRegistry;

class DashboardsServiceProvider extends ModuleServiceProvider
{
    protected string $module = 'dashboards';

    public function register(): void
    {
        parent::register();
        $this->app->singleton(TabRegistry::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Dashboard::class, DashboardPolicy::class);
        $this->loadViewsFrom($this->modulePath().'/resources/views', 'dashboards');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateDashboardCommand::class,
                ConfigureScihHygieneDashboardCommand::class,
                DashboardAccessCommand::class,
                DashboardFormCommand::class,
            ]);
        }
    }
}
