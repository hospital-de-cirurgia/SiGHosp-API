<?php

namespace App\Service\V1;

use App\Models\HospitalEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventPublisher
{
    public static function pushEnabled(): bool
    {
        return config('services.expo.enabled') && filled(config('services.expo.token'));
    }

    /** @return Collection<int,User> */
    public function recipients(HospitalEvent $event): Collection
    {
        $query = User::query()->select(['id', 'name', 'username'])->orderBy('name')->orderBy('id');
        $ids = $event->target_ids;
        match ($event->audience) {
            'users' => $query->whereIn('id', $ids),
            'managers' => $query->whereHas('managedSectors', fn ($q) => $q->where('active', true)->whereIn('sectors.id', $ids)),
            'staff' => $query->whereHas('sector', fn ($q) => $q->where('active', true)->whereIn('sectors.id', $ids)),
            'all' => null,
        };

        return $query->get();
    }

    public function signature(HospitalEvent $event, Collection $users): string
    {
        return hash('sha256', json_encode([$event->id, $event->version, $users->pluck('id')->sort()->values()], JSON_THROW_ON_ERROR));
    }

    public function draft(User $actor, array $data, ?int $id = null): HospitalEvent
    {
        return DB::transaction(function () use ($actor, $data, $id): HospitalEvent {
            $event = $id === null ? new HospitalEvent : HospitalEvent::query()->lockForUpdate()->findOrFail($id);
            if ($event->exists) {
                abort_unless($event->status === 'draft' && $event->version === (int) $data['version'], 409, 'O evento mudou. Atualize a lista antes de editar.');
                $event->version++;
            } else {
                $event->created_by = $actor->id;
                $event->status = 'draft';
                $event->version = 1;
            }
            $event->updated_by = $actor->id;
            unset($data['version']);
            $event->fill($data);
            $event->save();

            return $event;
        });
    }

    /** A publicação e a caixa de entrada são gravadas na mesma transação. */
    public function publish(int $id, ?User $actor = null, ?string $signature = null, ?Carbon $when = null): void
    {
        DB::transaction(function () use ($id, $actor, $signature, $when): void {
            $event = HospitalEvent::query()->lockForUpdate()->findOrFail($id);
            if ($actor === null) {
                if ($event->status !== 'scheduled' || ! $event->scheduled_at?->isPast()) {
                    return;
                }
                if (! User::find($event->updated_by)?->isAdmin() || ! config('modules.admin.enabled')) {
                    $this->reopen($event);

                    return;
                }
            } else {
                abort_unless($event->status === 'draft', 409, 'Este evento já foi processado.');
                $event->updated_by = $actor->id;
            }
            $people = $this->recipients($event);
            if ($actor && $signature !== $this->signature($event, $people)) {
                abort(409, 'Os destinatários ou o evento mudaram. Revise novamente.');
            }
            if ($people->isEmpty() || ($event->push && ! self::pushEnabled())) {
                if (! $actor) {
                    $this->reopen($event);

                    return;
                }
                throw ValidationException::withMessages(['audience' => $people->isEmpty() ? 'Nenhum destinatário encontrado.' : 'Push indisponível. Revise o canal de envio.']);
            }
            $event->version++;
            if ($when) {
                $event->status = 'scheduled';
                $event->scheduled_at = $when;
                $event->save();

                return;
            }
            $event->published_at = now();
            $event->status = 'published';
            $event->save();
            foreach ($people->chunk(400) as $chunk) {
                DB::table('event_recipients')->insert($chunk->map(fn (User $user) => ['user_id' => $user->id, 'event_id' => $id])->values()->all());
            }
            if ($event->push) {
                $now = now();
                $targets = DB::table('event_recipients as r')->join('push_devices as d', 'd.user_id', '=', 'r.user_id')
                    ->where('r.event_id', $id)->select(['r.id', 'd.id as device_id'])->orderBy('r.id')->orderBy('d.id');
                $targets->chunk(100, function ($rows) use ($now): void {
                    DB::table('notification_deliveries')->insert($rows->map(fn ($row) => ['recipient_id' => $row->id, 'device_id' => $row->device_id, 'next_at' => $now, 'created_at' => $now, 'updated_at' => $now])->all());
                });
            }
        });
    }

    public function cancel(int $id, User $actor, int $version): void
    {
        DB::transaction(function () use ($id, $actor, $version): void {
            $event = HospitalEvent::query()->lockForUpdate()->findOrFail($id);
            abort_unless($event->status === 'scheduled' && $event->version === $version, 409, 'Agendamento alterado. Atualize a lista.');
            $event->updated_by = $actor->id;
            $this->reopen($event);
        });
    }

    private function reopen(HospitalEvent $event): void
    {
        $event->status = 'draft';
        $event->scheduled_at = null;
        $event->version++;
        $event->save();
    }
}
