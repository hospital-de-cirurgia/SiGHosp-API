<?php

namespace Modules\Formularios\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\Form;

class OverviewService
{
    /**
     * @return array{recent: Collection, last_draft: Evaluation|null, summary: array<string, int>}
     */
    public function build(User $user): array
    {
        $now = Carbon::now();
        $startOfDay = $now->copy()->startOfDay();
        $weekAgo = $startOfDay->copy()->subDays(6);

        $with = [
            'form:id,name,identification,sector_id,active',
            'form.identificationFieldDefs',
            'identificationValues.field:id,key,label',
            'sector:id,name,active',
            'author:id,name,email',
        ];

        $recent = Evaluation::query()
            ->visibleTo($user)
            ->with($with)
            ->where('status', 'saved')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $lastDraft = Evaluation::query()
            ->visibleTo($user)
            ->with($with)
            ->where('status', 'draft')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return [
            'recent' => $recent,
            'last_draft' => $lastDraft,
            'summary' => $this->summary($user, $startOfDay, $weekAgo),
        ];
    }

    /**
     * @return array{today: int, week: int, drafts: int, saved: int, starred: int, forms_active: int}
     */
    private function summary(User $user, Carbon $startOfDay, Carbon $weekAgo): array
    {
        $make = function () use ($user, $startOfDay, $weekAgo) {
            $counts = Evaluation::query()
                ->visibleTo($user)
                ->selectRaw("sum(case when status = 'draft' then 1 else 0 end) as drafts")
                ->selectRaw("sum(case when status = 'saved' then 1 else 0 end) as saved")
                ->selectRaw('sum(case when starred_at is not null then 1 else 0 end) as starred')
                ->selectRaw('sum(case when status = ? and created_at >= ? then 1 else 0 end) as today', ['saved', $startOfDay])
                ->selectRaw('sum(case when status = ? and created_at >= ? then 1 else 0 end) as week', ['saved', $weekAgo])
                ->first();

            return [
                'today' => (int) ($counts->today ?? 0),
                'week' => (int) ($counts->week ?? 0),
                'drafts' => (int) ($counts->drafts ?? 0),
                'saved' => (int) ($counts->saved ?? 0),
                'starred' => (int) ($counts->starred ?? 0),
                'forms_active' => Form::query()->visibleTo($user)->where('active', true)->count(),
            ];
        };

        if (app()->runningUnitTests()) {
            return $make();
        }

        return Cache::remember('formularios.overview.counts.'.$user->id.'.'.hash('sha256', implode(',', Form::idsVisibleTo($user))), 20, $make);
    }
}
