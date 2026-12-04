<?php

namespace Modules\Dashboards\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\DashboardCache;
use Modules\Dashboards\Tabs\IndicatorAnalysisTab;
use Modules\Dashboards\Tabs\ScihHygieneTab;
use Modules\Dashboards\Tabs\TabRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DashboardService
{
    private const LOCAL_TZ = 'America/Sao_Paulo';

    /** Validade pelo DashboardCache::generation(); TTL só evita chave eterna no Redis. */
    private const TAB_TTL_SECONDS = 86400;

    public function __construct(private readonly TabRegistry $tabs) {}

    /**
     * @return Collection<int, Dashboard>
     */
    public function listFor(User $user): Collection
    {
        return Dashboard::query()
            ->visibleTo($user)
            ->with(['forms:id,name', 'tabs:id,dashboard_id,key,name,type,position'])
            ->orderBy('name')
            ->get();
    }

    public function loadSummary(Dashboard $dashboard): Dashboard
    {
        return $dashboard->load(['forms:id,name', 'tabs:id,dashboard_id,key,name,type,position']);
    }

    /**
     * @return array<string, mixed>
     */
    public function tab(Dashboard $dashboard, string $key, Request $request): array
    {
        $tab = $this->resolveTab($dashboard, $key);
        $type = $this->tabs->resolve($tab->type);
        if ($type === null) {
            throw new NotFoundHttpException;
        }

        [$from, $to] = $this->period($request);
        $build = fn () => [
            'tab' => ['key' => $tab->key, 'name' => $tab->name, 'type' => $tab->type],
            'period' => [
                'from' => $from->toIso8601ZuluString(),
                'to' => $to->toIso8601ZuluString(),
            ],
            ...$type->build($dashboard, $tab, $from, $to, $request),
        ];

        if (app()->runningUnitTests()) {
            return $build();
        }

        // O app envia sector_ids[]; sector_id singular ficou só por compatibilidade.
        // Sem os IDs na chave, Alas/Análise/Auditoria devolviam o cache "todos os setores".
        $sectorIds = array_values(array_unique(array_map('intval', (array) $request->query('sector_ids', []))));
        sort($sectorIds);
        $sector = $sectorIds === []
            ? (string) $request->query('sector_id', '')
            : implode(',', $sectorIds);

        $prefix = match ($tab->type) {
            IndicatorAnalysisTab::TYPE => 'dash.tab.indicators.v4',
            ScihHygieneTab::TYPE => 'dash.tab.scih.v4',
            default => 'dash.tab.v2',
        };

        $cacheKey = implode('.', [
            $prefix,
            DashboardCache::generation(),
            $dashboard->id,
            $tab->key,
            $from->getTimestamp(),
            $to->getTimestamp(),
            $sector,
        ]);

        // Ícone / pull-to-refresh: recalcula e regrava (não devolve o TTL velho).
        if ($request->boolean('fresh')) {
            Cache::forget($cacheKey);
            $payload = $build();
            Cache::put($cacheKey, $payload, self::TAB_TTL_SECONDS);

            return $payload;
        }

        return Cache::remember($cacheKey, self::TAB_TTL_SECONDS, $build);
    }

    public function resolveTab(Dashboard $dashboard, string $key): DashboardTab
    {
        /** @var DashboardTab|null $tab */
        $tab = $dashboard->tabs()->where('key', $key)->first();
        if ($tab === null) {
            throw new NotFoundHttpException;
        }

        return $tab;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(Request $request): array
    {
        $now = CarbonImmutable::now(self::LOCAL_TZ);
        $from = $request->filled('from')
            ? CarbonImmutable::parse((string) $request->input('from'))->utc()
            : $now->startOfMonth()->utc();
        $to = $request->filled('to')
            ? CarbonImmutable::parse((string) $request->input('to'))->utc()
            : $now->endOfDay()->utc();

        return [$from, $to];
    }
}
