<?php

namespace App\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

abstract class ModuleServiceProvider extends ServiceProvider
{
    protected string $module;

    public function boot(): void
    {
        $path = $this->modulePath();
        $prefix = config("modules.{$this->module}.prefix", $this->module);

        if (is_dir($path.'/database/migrations')) {
            $this->loadMigrationsFrom($path.'/database/migrations');
        }

        if (is_file($path.'/routes/api.php') && ! $this->app->routesAreCached()) {
            Route::prefix("api/v1/{$prefix}")
                ->middleware(['api', 'auth:sanctum', "module:{$this->module}", 'throttle:module-api'])
                ->group($path.'/routes/api.php');
        }
    }

    protected function modulePath(): string
    {
        return dirname((string) (new ReflectionClass(static::class))->getFileName(), 2);
    }
}
