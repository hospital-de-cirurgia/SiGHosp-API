<?php

namespace Modules\Formularios\Providers;

use App\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;
use Modules\Formularios\Console\GrantRoleCommand;
use Modules\Formularios\Console\ImportLegacyCommand;
use Modules\Formularios\Console\LegacySnapshotCommand;
use Modules\Formularios\Console\LinkFormUsersCommand;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;
use Modules\Formularios\Policies\EvaluationPolicy;
use Modules\Formularios\Policies\FormPolicy;
use Modules\Formularios\Policies\SectorPolicy;

class FormulariosServiceProvider extends ModuleServiceProvider
{
    protected string $module = 'formularios';

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Form::class, FormPolicy::class);
        Gate::policy(Evaluation::class, EvaluationPolicy::class);
        Gate::policy(Sector::class, SectorPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                ImportLegacyCommand::class,
                LegacySnapshotCommand::class,
                GrantRoleCommand::class,
                LinkFormUsersCommand::class,
            ]);
        }
    }
}
