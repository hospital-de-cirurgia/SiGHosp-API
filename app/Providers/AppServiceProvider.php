<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn ($app) => new ModuleRegistry($app['config']->get('modules', [])));

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $module) {
            $this->app->register($module['provider']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function (User $user, string $ability) {
            return $ability !== 'publishIndicators' && $user->isAdmin() ? true : null;
        });

        $this->configureRateLimiting();

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $base = rtrim((string) config('app.mobile_reset_url'), '/');

            return $base.'?'.http_build_query([
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('module-api', fn (Request $request) => Limit::perMinute(180)->by('module|'.$request->user()->id));
        // Separado dos módulos: o uso intenso de um módulo não pode bloquear a caixa de entrada.
        RateLimiter::for('inbox', fn (Request $request) => Limit::perMinute(60)->by('inbox|'.$request->user()->id));
        RateLimiter::for('dashboard-pdf', fn (Request $request) => Limit::perMinute(6)->by('pdf|'.$request->user()->id));
        RateLimiter::for('dashboard-tabs', function (Request $request) {
            $limits = [Limit::perMinute(60)->by('tabs|'.$request->user()->id)];
            if ($request->boolean('fresh')) {
                $limits[] = Limit::perMinute(6)->by('refresh|'.$request->user()->id);
            }

            return $limits;
        });

        // Login: 5/min por usuário+IP e 20/min por IP (mitiga spray e força bruta).
        RateLimiter::for('login', function (Request $request) {
            $username = Str::lower(Str::transliterate((string) $request->input('username', '')));

            return [
                Limit::perMinute(5)->by($username.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });
    }
}
