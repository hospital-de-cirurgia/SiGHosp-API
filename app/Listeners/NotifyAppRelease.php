<?php

namespace App\Listeners;

use App\Events\AppReleasePublished;
use App\Models\User;
use App\Service\V1\EventPublisher;
use Illuminate\Support\Facades\DB;

class NotifyAppRelease
{
    public function __construct(private readonly EventPublisher $publisher) {}

    public function handle(AppReleasePublished $event): void
    {
        if (! $event->notify) {
            return;
        }

        $this->publisher->automatic(
            code: 'system.update_available',
            source: $event->platform.':'.$event->versionCode,
            actor: $event->actor,
            userIds: User::query()->pluck('id'),
            variables: ['{versao}' => $event->version],
            action: ['screen' => 'app_update', 'platform' => $event->platform, 'version_code' => $event->versionCode],
            devices: DB::table('push_devices')->select('id')->where('platform', $event->platform)->where('version_code', '<', $event->versionCode),
        );
    }
}
