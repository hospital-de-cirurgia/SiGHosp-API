<?php

use App\Jobs\DeliverEventPush;
use App\Models\HospitalEvent;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Service\V1\EventPublisher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    $publisher = app(EventPublisher::class);
    foreach (HospitalEvent::where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(100)->pluck('id') as $id) {
        $publisher->publish($id);
    }
})->name('events:publish')->everyMinute()->withoutOverlapping(5);

Schedule::call(function (): void {
    if (! EventPublisher::pushEnabled()) {
        return;
    }
    $due = DB::table('notification_deliveries')->whereIn('status', ['pending', 'receipt'])->where('next_at', '<=', now())
        ->orderBy('next_at')->limit(300)->pluck('id');
    foreach ($due as $id) {
        DeliverEventPush::dispatch($id);
    }
})->name('events:push')->everyMinute()->withoutOverlapping(5);

Schedule::call(function (): void {
    DB::table('push_devices')->where('last_seen_at', '<=', EventPublisher::activeDevicesSince())->delete();
})->name('events:push-devices')->daily();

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
