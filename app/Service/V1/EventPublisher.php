<?php

namespace App\Service\V1;

use App\Events\InboxChanged;
use App\Models\HospitalEvent;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EventPublisher
{
    /** Aparelho que não abre o app há mais que isso deixa de receber push. */
    public const DEVICE_DAYS = 30;

    public static function manualTypes(): Builder
    {
        return DB::table('event_types')->whereNull('code')->where('enabled', true);
    }

    public static function pushEnabled(): bool
    {
        return config('services.expo.enabled') && filled(config('services.expo.token'));
    }

    public static function activeDevicesSince(): Carbon
    {
        return now()->subDays(self::DEVICE_DAYS);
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
                if (! User::find($event->updated_by)?->canManageCommunications()) {
                    $this->reopen($event);

                    return;
                }
            } else {
                abort_unless($event->status === 'draft', 409, 'Este evento já foi processado.');
                $event->updated_by = $actor->id;
            }
            if (! self::manualTypes()->where('id', $event->event_type_id)->exists()) {
                if ($actor) {
                    throw ValidationException::withMessages(['event_type_id' => 'Selecione um tipo de comunicado ativo.']);
                }
                $this->reopen($event);

                return;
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
            $this->deliver($event, $people->pluck('id'));
        });
    }

    /**
     * Os módulos selecionam o público e disparam o evento na transação de origem.
     *
     * @param  Collection<int,int>  $userIds
     * @param  array<string,string>  $variables
     * @param  array<string,int|string>  $action
     */
    public function automatic(string $code, string $source, User $actor, Collection $userIds, array $variables, array $action, ?string $month = null, ?Builder $devices = null): void
    {
        $type = DB::table('event_types')->where('code', $code)->firstOrFail();
        $key = $code.':'.$source;
        if (! $type->enabled || $userIds->isEmpty() || HospitalEvent::where('source_key', $key)->exists()) {
            return;
        }

        $event = new HospitalEvent;
        $event->event_type_id = $type->id;
        $event->source_key = $key;
        $event->action = $action;
        $event->title = Str::limit(strtr($type->title_template, $variables), 140, '');
        $event->body = Str::limit(strtr($type->body_template, $variables), 3000, '');
        $event->created_by = $event->updated_by = $actor->id;
        $event->month = $month;
        $event->audience = 'automatic';
        $event->target_ids = [];
        $event->push = $type->push && self::pushEnabled();
        $this->deliver($event, $userIds->unique()->values(), $devices);
    }

    /** @param Collection<int,int> $userIds */
    private function deliver(HospitalEvent $event, Collection $userIds, ?Builder $devices = null): void
    {
        $event->published_at = now();
        $event->status = 'published';
        $event->save();

        foreach ($userIds->chunk(400) as $chunk) {
            DB::table('event_recipients')->insert($chunk->map(fn (int $id): array => ['user_id' => $id, 'event_id' => $event->id])->values()->all());
        }

        if ($event->push) {
            $now = now();
            $targets = DB::table('event_recipients as r')->join('push_devices as d', 'd.user_id', '=', 'r.user_id')
                ->where('r.event_id', $event->id)->where('d.last_seen_at', '>', self::activeDevicesSince())
                ->select(['r.id', 'd.id as device_id'])->orderBy('r.id')->orderBy('d.id');
            if ($devices) {
                $targets->whereIn('d.id', $devices);
            }
            $targets->chunk(100, function (Collection $rows) use ($now): void {
                DB::table('notification_deliveries')->insert($rows->map(fn (object $row): array => ['recipient_id' => $row->id, 'device_id' => $row->device_id, 'next_at' => $now, 'created_at' => $now, 'updated_at' => $now])->all());
            });
        }
        DB::afterCommit(fn () => InboxChanged::notify($userIds));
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
