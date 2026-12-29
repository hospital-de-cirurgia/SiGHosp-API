<?php

namespace App\Service\V1;

use App\Events\AppReleasePublished;
use App\Events\InboxChanged;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AppReleaseService
{
    public function decode(object $release): object
    {
        $release->release_notes = json_decode($release->release_notes, true, flags: JSON_THROW_ON_ERROR);

        return $release;
    }

    private function find(int $id): object
    {
        return $this->decode(DB::table('app_releases')->where('id', $id)->lockForUpdate()->firstOrFail());
    }

    public function draft(User $actor, array $data, ?int $id = null): object
    {
        return DB::transaction(function () use ($actor, $data, $id): object {
            $data['release_notes'] = json_encode($data['release_notes'], JSON_THROW_ON_ERROR);
            $data['updated_at'] = now();
            if ($id === null) {
                $id = DB::table('app_releases')->insertGetId($data + ['created_at' => now(), 'created_by' => $actor->id]);
            } else {
                abort_unless($this->find($id)->status === 'draft', 409, 'Apenas rascunhos podem ser editados.');
                DB::table('app_releases')->where('id', $id)->update($data + ['message' => null]);
            }

            return $this->find($id);
        });
    }

    public function publish(int $id, User $actor, bool $notify): object
    {
        return DB::transaction(function () use ($id, $actor, $notify): object {
            DB::table('event_types')->where('code', 'system.update_available')->lockForUpdate()->firstOrFail();
            $release = $this->find($id);
            $current = $this->current($release->platform);
            abort_unless($release->status === 'draft' && $release->version_code > $current['latest_version_code'],
                409, 'Publique um rascunho com código superior à versão vigente.');

            DB::table('app_releases')->where('id', $id)->update([
                'status' => 'published', 'published_at' => now(), 'published_by' => $actor->id, 'updated_at' => now(),
            ]);
            AppReleasePublished::dispatch($actor, $release->platform, $release->version, $release->version_code, $notify);

            return $this->find($id);
        });
    }

    public function withdraw(int $id, User $actor): object
    {
        return DB::transaction(function () use ($id, $actor): object {
            DB::table('event_types')->where('code', 'system.update_available')->lockForUpdate()->firstOrFail();
            $release = $this->find($id);
            abort_unless($release->status === 'published', 409, 'Somente versões publicadas podem ser retiradas.');
            DB::table('app_releases')->where('id', $id)->update([
                'status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by' => $actor->id, 'updated_at' => now(),
            ]);

            $key = 'system.update_available:'.$release->platform.':'.$release->version_code;
            $eventId = DB::table('hospital_events')->where('source_key', $key)->value('id');
            if ($eventId) {
                DB::table('hospital_events')->where('id', $eventId)->update(['status' => 'withdrawn', 'updated_at' => now()]);
                $recipients = DB::table('event_recipients')->where('event_id', $eventId);
                DB::table('notification_deliveries')->whereIn('recipient_id', (clone $recipients)->select('id'))
                    ->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
                $users = $recipients->pluck('user_id');
                DB::afterCommit(fn () => InboxChanged::notify($users));
            }

            return $this->find($id);
        });
    }

    public function current(string $platform): array
    {
        $android = $platform === 'android';
        $release = $android && Schema::hasTable('app_releases')
            ? DB::table('app_releases')->where('platform', $platform)->where('status', 'published')->orderByDesc('version_code')->first()
            : null;
        $fallback = $android ? config('app_release.android') : [];
        $min = max(0, (int) ($release->min_version_code ?? $fallback['min_version_code'] ?? 0));
        $latest = max($min, (int) ($release->version_code ?? $fallback['latest_version_code'] ?? 0));

        return [
            'platform' => $platform,
            'min_version_code' => $min,
            'latest_version_code' => $latest,
            'latest_version' => $release?->version,
            'url' => $release?->download_url ?? (($fallback['url'] ?? null) ?: null),
            'message' => $release ? $release->message : (($fallback['message'] ?? null) ?: null),
            'release_notes' => $release ? $this->decode($release)->release_notes : [],
            'published_at' => $release ? Carbon::parse($release->published_at, 'UTC')->toIso8601String() : null,
        ];
    }
}
