<?php

namespace Modules\Dashboards\Tabs;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\Conformity;
use Modules\Dashboards\Support\EvaluationPeriod;
use Modules\Formularios\Models\Question;
use Modules\Formularios\Models\Sector;

/**
 * Leitura cruzada do período: conformidade por meta, setor e evolução mensal.
 * O filtro de setor recorta tudo; o de meta recorta só a conformidade.
 * A série mensal cobre os `months` meses até `to` (padrão 10), mesmo com período curto no filtro.
 *
 * config: group_pattern (padrão metas), months.
 * O total (KPI, curva sem meta, barras por setor e linha Total) usa a mesma conta da Geral:
 * todas as respostas dos formulários nativos, taxa = conformes ÷ (conformes + não conformes).
 * Formulários satélite (Meta 5, Unidades) ficam só no card da própria meta.
 */
final class IndicatorAnalysisTab implements TabType
{
    public const TYPE = 'indicator_analysis';

    private const LOCAL_TZ = 'America/Sao_Paulo';

    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array
    {
        $filters = $request->validate([
            'sector_id' => ['nullable', 'integer'],
            'sector_ids' => ['nullable', 'array', 'max:50'],
            'sector_ids.*' => ['integer'],
        ]);

        $pattern = (string) $tab->option('group_pattern', '/^meta\b/i');
        $sources = $dashboard->sources();
        // Mesma base da aba Geral: forms nativos (vínculo sem goal). Satélite fica só no card da meta.
        $overallFormIds = Conformity::overallFormIds($sources);
        $formIds = array_column($sources, 'form_id');
        [$goals, $groupOf, $additionalRiskOf] = Conformity::goals($sources, $pattern, includeRisks: true);

        $knownSectors = $formIds === []
            ? collect()
            : Sector::query()
                ->whereIn('id', Conformity::evaluations($formIds, $from, $to)->whereNotNull('evaluations.sector_id')->distinct()->pluck('evaluations.sector_id'))
                ->orderBy('name')
                ->pluck('name', 'id');

        $sectorIds = collect($filters['sector_ids'] ?? (isset($filters['sector_id']) ? [$filters['sector_id']] : []))->map(fn ($id) => (int) $id)->filter(fn ($id) => $knownSectors->has($id))->unique()->all();
        // A meta é recortada no app. A resposta sempre traz meses e setores de cada meta.

        $sectorQueryIds = $sectorIds !== [] ? $sectorIds : null;
        $monthsBack = max(2, min(24, (int) $tab->option('months', 10)));
        $refMonth = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ)->startOfMonth();
        $historyStart = $refMonth->subMonths($monthsBack - 1);
        $historyEnd = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ);
        $utc = fn (CarbonImmutable $date) => $date->utc();

        $auditFields = EvaluationPeriod::auditFieldIds(array_values(array_unique([...$formIds, ...$overallFormIds])));
        $month = 'DATE_FORMAT('.EvaluationPeriod::dateSql($auditFields).", '%Y-%m')";

        $byMonth = $overallFormIds === [] ? collect() : Conformity::evaluations($overallFormIds, $from, $to)
            ->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
            ->groupByRaw($month)
            ->selectRaw("{$month} AS ym, COUNT(*) AS total")
            ->orderBy('ym')
            ->get();

        $overallByMonth = [];
        if ($overallFormIds !== []) {
            Conformity::answerRollup($overallFormIds, $utc($historyStart), $utc($historyEnd), ["{$month} AS ym"], $sectorQueryIds)
                ->groupByRaw($month)
                ->get()
                ->each(function ($row) use (&$overallByMonth) {
                    $overallByMonth[(string) $row->ym] = [
                        'yes' => (int) $row->yes,
                        'no' => (int) $row->no,
                        'na' => (int) $row->na,
                    ];
                });
        }

        $questionIds = array_keys($groupOf + $additionalRiskOf);

        $byGoal = [];
        $byQuestion = [];
        $questionsByIndicator = [];
        $byGoalMonth = [];
        $byGoalSector = [];
        if ($questionIds !== []) {
            Conformity::answers($formIds, $questionIds, $from, $to, ['answers.question_id'])
                ->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
                ->groupBy('answers.question_id')
                ->get()
                ->each(function ($row) use (&$byGoal, &$byQuestion, $groupOf, $additionalRiskOf) {
                    $questionId = (int) $row->question_id;
                    $byQuestion[$questionId] = Conformity::add(Conformity::EMPTY, $row);
                    foreach ($this->indicatorKeys($questionId, $groupOf, $additionalRiskOf) as $key) {
                        $byGoal[$key] = Conformity::add($byGoal[$key] ?? Conformity::EMPTY, $row);
                    }
                });

            $questions = Question::withTrashed()
                ->whereKey($questionIds)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'text']);

            foreach ($questions as $question) {
                $questionId = (int) $question->id;
                $detail = [
                    'id' => $questionId,
                    'text' => $question->text,
                    ...Conformity::withRate($byQuestion[$questionId] ?? Conformity::EMPTY),
                ];
                foreach ($this->indicatorKeys($questionId, $groupOf, $additionalRiskOf) as $key) {
                    $questionsByIndicator[$key][] = $detail;
                }
            }

            Conformity::answers($formIds, $questionIds, $utc($historyStart), $utc($historyEnd), ["{$month} AS ym", 'answers.question_id'])
                ->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
                ->groupByRaw($month)
                ->groupBy('answers.question_id')
                ->get()
                ->each(function ($row) use (&$byGoalMonth, $groupOf, $additionalRiskOf) {
                    $ym = (string) $row->ym;
                    foreach ($this->indicatorKeys((int) $row->question_id, $groupOf, $additionalRiskOf) as $key) {
                        $byGoalMonth[$key][$ym] = Conformity::add($byGoalMonth[$key][$ym] ?? Conformity::EMPTY, $row);
                    }
                });

            Conformity::answers($formIds, $questionIds, $from, $to, ['answers.question_id', 'evaluations.sector_id'])
                ->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
                ->groupBy('answers.question_id', 'evaluations.sector_id')
                ->get()
                ->each(function ($row) use (&$byGoalSector, $groupOf, $additionalRiskOf) {
                    $sector = (string) ($row->sector_id ?? '');
                    foreach ($this->indicatorKeys((int) $row->question_id, $groupOf, $additionalRiskOf) as $key) {
                        $byGoalSector[$key][$sector] = Conformity::add($byGoalSector[$key][$sector] ?? Conformity::EMPTY, $row);
                    }
                });
        }

        $months = collect();
        for ($cursor = $historyStart; $cursor <= $refMonth; $cursor = $cursor->addMonth()) {
            $months->push($cursor->format('Y-m'));
        }

        $goalPayload = [];
        foreach ($goals as $key => $goal) {
            $cell = $byGoal[$key] ?? Conformity::EMPTY;
            $history = [];
            foreach ($months as $ym) {
                $history[] = ['month' => $ym, ...Conformity::withRate($byGoalMonth[$key][$ym] ?? Conformity::EMPTY)];
            }
            $sectors = [];
            foreach ($byGoalSector[$key] ?? [] as $sector => $sectorCell) {
                $sector = (string) $sector;
                $sectors[] = [
                    'id' => $sector !== '' ? (int) $sector : null,
                    'name' => $sector !== '' ? (string) ($knownSectors[(int) $sector] ?? 'Sem setor') : 'Sem setor',
                    ...Conformity::withRate($sectorCell),
                ];
            }
            $goalPayload[] = [
                ...$goal,
                'kind' => Conformity::isRiskGroup($goal['short']) ? 'risk' : 'goal',
                ...Conformity::withRate($cell),
                'months' => $history,
                'sectors' => $sectors,
                'question_details' => $questionsByIndicator[$key] ?? [],
            ];
        }

        usort($goalPayload, fn (array $left, array $right): int => $left['kind'] <=> $right['kind']);

        $sectorTally = [];
        if ($overallFormIds !== []) {
            Conformity::answerRollup($overallFormIds, $from, $to, ['evaluations.sector_id'], $sectorQueryIds)
                ->groupBy('evaluations.sector_id')
                ->get()
                ->each(function ($row) use (&$sectorTally) {
                    $sector = (string) ($row->sector_id ?? '');
                    $sectorTally[$sector] = [
                        'yes' => (int) $row->yes,
                        'no' => (int) $row->no,
                        'na' => (int) $row->na,
                    ];
                });
        }
        $sectorRows = collect($sectorTally)
            ->map(function (array $cell, string $sector) use ($knownSectors) {
                return [
                    'id' => $sector !== '' ? (int) $sector : null,
                    'name' => $sector !== '' ? (string) ($knownSectors[(int) $sector] ?? 'Sem setor') : 'Sem setor',
                    ...Conformity::withRate($cell),
                ];
            })
            ->sortByDesc(fn (array $row) => $row['rate'] ?? -1)
            ->values()
            ->all();

        $history = [];
        foreach ($months as $ym) {
            $history[] = ['month' => $ym, ...Conformity::withRate($overallByMonth[$ym] ?? Conformity::EMPTY)];
        }

        return [
            'evaluations' => (int) $byMonth->sum('total'),
            'summary' => Conformity::totals($overallFormIds, $from, $to, $sectorQueryIds),
            'history' => $history,
            'filters' => ['sector_id' => count($sectorIds) === 1 ? $sectorIds[0] : null, 'sector_ids' => $sectorIds, 'goal' => null],
            'sectors' => $knownSectors->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values()->all(),
            'by_sector' => $sectorRows,
            'by_month' => $byMonth->map(fn ($row) => ['month' => (string) $row->ym, 'evaluations' => (int) $row->total])->values()->all(),
            'goal_options' => array_values(array_map(fn (array $goal) => [
                'key' => $goal['key'],
                'short' => $goal['short'],
                'name' => $goal['name'],
            ], $goalPayload)),
            'goals' => $goalPayload,
        ];
    }

    /** @return array<int, string> */
    private function indicatorKeys(int $questionId, array $groupOf, array $additionalRiskOf): array
    {
        return array_filter([$groupOf[$questionId] ?? null, $additionalRiskOf[$questionId] ?? null]);
    }
}
