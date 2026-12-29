<?php

namespace Modules\Dashboards\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Dashboards\Events\IndicatorsPublished;
use Modules\Dashboards\Models\Dashboard;

class DashboardPeriodService
{
    /** @return Builder<User> */
    public function eligibleUsers(Dashboard $dashboard): Builder
    {
        return User::query()
            ->whereHas('modules', fn (Builder $modules) => $modules->where('module', 'dashboards'))
            ->where(function (Builder $users) use ($dashboard): void {
                $users->whereHas('roles', fn (Builder $roles) => $roles->where('slug', Role::ADMIN))
                    ->orWhereIn('users.id', DB::table('dashboard_user')->where('dashboard_id', $dashboard->id)->select('user_id'));
            });
    }

    public function period(Dashboard $dashboard, string $month): object
    {
        return DB::table('dashboard_periods')->where('dashboard_id', $dashboard->id)->where('month', $month)->first()
            ?? (object) ['dashboard_id' => $dashboard->id, 'month' => $month, 'status' => 'open', 'revision' => 0];
    }

    /** @return array{notifications_enabled: bool, recipients: list<array{id:int,name:string,username:string|null}>, signature:string} */
    public function preview(Dashboard $dashboard, string $month, int $revision): array
    {
        $code = IndicatorsPublished::codeFor($revision + 1);
        $enabled = (bool) DB::table('event_types')->where('code', $code)->value('enabled');
        $users = $this->eligibleUsers($dashboard);
        if ($dashboard->notification_user_ids !== null) {
            $users->whereKey($dashboard->notification_user_ids);
        }
        $people = $enabled ? $users->orderBy('name')->orderBy('id')->get(['id', 'name', 'username'])->toArray() : [];
        $snapshot = [$dashboard->id, $dashboard->name, $month, $revision, $enabled, array_column($people, 'id')];

        return [
            'notifications_enabled' => $enabled,
            'recipients' => $people,
            'signature' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        ];
    }

    public function transition(User $actor, Dashboard $dashboard, string $month, string $transition, int $revision, ?string $signature = null): object
    {
        return DB::transaction(function () use ($actor, $dashboard, $month, $transition, $revision, $signature): object {
            $dashboard = Dashboard::query()->lockForUpdate()->findOrFail($dashboard->id);
            Gate::forUser($actor)->authorize('publishIndicators', $dashboard);
            $period = $this->period($dashboard, $month);
            $allowed = match ($transition) {
                'review' => ['open', 'reopened'],
                'publish' => ['open', 'review', 'reopened'],
                'reopen' => ['published'],
            };
            abort_unless($revision === $period->revision && in_array($period->status, $allowed, true), 409, 'A competência mudou. Consulte novamente.');
            $fields = [
                'status' => match ($transition) {
                    'review' => 'review',
                    'publish' => 'published',
                    'reopen' => 'reopened',
                },
                'updated_at' => now(),
                'updated_by' => $actor->id,
            ];
            if ($transition === 'publish') {
                $preview = $this->preview($dashboard, $month, $revision);
                abort_if($signature !== null && $signature !== $preview['signature'], 409, 'Os destinatários mudaram. Confira a lista novamente.');
                $fields += ['revision' => $revision + 1, 'published_at' => now(), 'published_by' => $actor->id];
            }
            if (isset($period->id)) {
                DB::table('dashboard_periods')->where('id', $period->id)->update($fields);
            } else {
                DB::table('dashboard_periods')->insert($fields + [
                    'dashboard_id' => $dashboard->id, 'month' => $month, 'created_at' => now(),
                ]);
            }
            if ($transition === 'publish') {
                IndicatorsPublished::dispatch($dashboard, $actor, $month, $revision + 1, array_column($preview['recipients'], 'id'));
            }

            return $this->period($dashboard, $month);
        });
    }
}
