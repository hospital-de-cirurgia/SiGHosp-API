<?php

namespace Modules\Dashboards\Tabs;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\Conformity;
use Modules\Dashboards\Support\EvaluationPeriod;
use Modules\Dashboards\Support\TabScope;
use Modules\Formularios\Models\Question;

/**
 * Conformidade mensal de um conjunto de setores (ex.: alas, CCG/CC, urgência), com filtro
 * por setor e por meta. O mês de referência é o mês de `to`; o histórico cobre os `months`
 * meses até ele.
 *
 * config: group_pattern, sector_pattern opcional, form_id opcional, months.
 */
final class SectorHistoryTab implements TabType
{
    public const TYPE = 'sector_history';

    private const LOCAL_TZ = 'America/Sao_Paulo';

    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array
    {
        $filters = $request->validate([
            'sector_id' => ['nullable', 'integer'],
            'sector_ids' => ['nullable', 'array', 'max:50'],
            'sector_ids.*' => ['integer'],
        ]);

        $scope = TabScope::forms($dashboard, $tab);
        $sources = $scope['sources'];
        $formIds = $scope['formIds'];
        $overallFormIds = $scope['overallFormIds'];
        [$goals, $groupOf] = Conformity::goals($sources, (string) $tab->option('group_pattern', '/^meta\b/i'));
        [$goals, $groupOf, $excludedQuestions] = Conformity::dropGoals($goals, $groupOf, $tab->option('exclude_pattern'));
        $months = max(1, min(24, (int) $tab->option('months', 6)));
        $refStart = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ)->startOfMonth();
        $refEnd = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ);
        $historyStart = $refStart->subMonths($months - 1);
        $utc = fn (CarbonImmutable $date) => $date->utc();

        $sectors = TabScope::withEvaluations(TabScope::sectors($dashboard, $tab, $formIds), $formIds, $utc($historyStart), $utc($refEnd));

        $requestedIds = collect($filters['sector_ids'] ?? (isset($filters['sector_id']) ? [$filters['sector_id']] : []))->map(fn ($id) => (int) $id)->unique()->all();
        $scopeIds = $requestedIds === [] ? $sectors->keys()->all() : array_values(array_intersect($requestedIds, $sectors->keys()->map(fn ($id) => (int) $id)->all()));
        $sectorId = count($scopeIds) === 1 ? $scopeIds[0] : null;

        // "Todas as metas" soma todas as respostas dos forms do escopo (inclui risco).
        // Cada meta traz a própria série: o app troca de meta sem nova ida ao servidor.
        // Higiene (form com data auditoria) entra no mês da auditoria, como no BI.
        $byMonth = [];
        $byGoalMonth = [];
        $overallAuditFields = EvaluationPeriod::auditFieldIds($overallFormIds);
        $overallMonth = 'DATE_FORMAT('.EvaluationPeriod::dateSql($overallAuditFields).", '%Y-%m')";
        $auditFields = EvaluationPeriod::auditFieldIds($formIds);
        $month = 'DATE_FORMAT('.EvaluationPeriod::dateSql($auditFields).", '%Y-%m')";
        if ($scopeIds !== []) {
            if ($overallFormIds !== []) {
                $rollup = Conformity::answerRollup($overallFormIds, $utc($historyStart), $utc($refEnd), ["{$overallMonth} AS ym"], $scopeIds);
                if ($excludedQuestions !== []) {
                    $rollup->whereNotIn('answers.question_id', $excludedQuestions);
                }
                $rollup
                    ->groupByRaw($overallMonth)
                    ->get()
                    ->each(function ($row) use (&$byMonth) {
                        $byMonth[$row->ym] = Conformity::add(Conformity::EMPTY, $row);
                    });
            }

            if ($groupOf !== []) {
                $questionIds = array_keys($groupOf);
                $createdFormIds = array_values(array_diff($formIds, array_keys($auditFields)));
                $auditFormIds = array_values(array_intersect($formIds, array_keys($auditFields)));
                $accumulate = function ($row) use (&$byGoalMonth, $groupOf): void {
                    $key = $groupOf[(int) $row->question_id] ?? null;
                    if ($key === null) {
                        return;
                    }
                    $ym = (string) $row->ym;
                    $byGoalMonth[$key][$ym] = Conformity::add($byGoalMonth[$key][$ym] ?? Conformity::EMPTY, $row);
                };

                // Separar forms por tipo de data elimina o OR no WHERE e as subqueries correlacionadas em EIV.
                if ($createdFormIds !== []) {
                    $createdMonth = "DATE_FORMAT(DATE(CONVERT_TZ(evaluations.created_at, '+00:00', '-03:00')), '%Y-%m')";
                    Conformity::answers($createdFormIds, $questionIds, $utc($historyStart), $utc($refEnd), ["{$createdMonth} AS ym", 'answers.question_id'])
                        ->whereIn('evaluations.sector_id', $scopeIds)
                        ->groupBy('ym', 'answers.question_id')
                        ->get()
                        ->each($accumulate);
                }

                if ($auditFormIds !== []) {
                    Conformity::answers($auditFormIds, $questionIds, $utc($historyStart), $utc($refEnd), ["{$month} AS ym", 'answers.question_id'])
                        ->whereIn('evaluations.sector_id', $scopeIds)
                        ->groupBy('ym', 'answers.question_id')
                        ->get()
                        ->each($accumulate);
                }
            }
        }

        $refKey = $refStart->format('Y-m');
        $byGoal = [];
        foreach ($byGoalMonth as $key => $cells) {
            if (isset($cells[$refKey])) {
                $byGoal[$key] = $cells[$refKey];
            }
        }

        $evalsFor = $this->evaluationsByGoal($groupOf, $formIds, $scopeIds, $utc($refStart), $utc($refEnd));

        $history = [];
        for ($cursor = $historyStart; $cursor <= $refStart; $cursor = $cursor->addMonth()) {
            $key = $cursor->format('Y-m');
            $history[] = ['month' => $key, ...Conformity::withRate($byMonth[$key] ?? Conformity::EMPTY)];
        }

        $countFormIds = $overallFormIds !== [] ? $overallFormIds : $formIds;

        $evaluations = $scopeIds === [] || $countFormIds === [] ? 0 : Conformity::evaluations($countFormIds, $utc($refStart), $utc($refEnd))
            ->whereIn('evaluations.sector_id', $scopeIds)
            ->count();

        return [
            'month' => $refStart->format('Y-m'),
            'months' => $months,
            // ->all(): array puro. Collection dentro do Cache::remember vira
            // __PHP_Incomplete_Class no JSON e o app quebra em sectors.map.
            'sectors' => $sectors->map(fn ($name, $id) => ['id' => (int) $id, 'name' => (string) $name])->values()->all(),
            'goals' => array_values(array_map(fn (array $goal) => [
                'key' => $goal['key'],
                'short' => $goal['short'],
                'name' => $goal['name'],
                'in_overall' => $goal['in_overall'],
            ], $goals)),
            'filters' => ['sector_id' => $sectorId, 'sector_ids' => $scopeIds, 'goal' => null],
            'evaluations' => $evaluations,
            'current' => end($history) ?: ['month' => $refStart->format('Y-m'), ...Conformity::withRate(Conformity::EMPTY)],
            'history' => $history,
            'by_goal' => array_values(array_map(
                function (array $goal) use ($byGoal, $byGoalMonth, $historyStart, $refStart, $evalsFor) {
                    $series = [];
                    $useEvalDenom = Conformity::usesEvaluationDenominator($goal);
                    $refEvals = $evalsFor[$goal['key']] ?? 0;
                    for ($cursor = $historyStart; $cursor <= $refStart; $cursor = $cursor->addMonth()) {
                        $ym = $cursor->format('Y-m');
                        // Histórico Meta 5: só o mês de referência tem contagem de avaliações pronta.
                        $denom = $useEvalDenom && $ym === $refStart->format('Y-m') ? $refEvals : null;
                        $series[] = ['month' => $ym, ...Conformity::withRate($byGoalMonth[$goal['key']][$ym] ?? Conformity::EMPTY, $denom)];
                    }

                    return [
                        'key' => $goal['key'],
                        'short' => $goal['short'],
                        'name' => $goal['name'],
                        ...Conformity::withRate($byGoal[$goal['key']] ?? Conformity::EMPTY, $useEvalDenom ? $refEvals : null),
                        'history' => $series,
                        'evaluations' => $refEvals,
                    ];
                },
                $goals,
            )),
        ];
    }

    /**
     * Avaliações do mês de referência por meta: soma dos forms que têm as perguntas da meta.
     *
     * @param  array<int, string>  $groupOf
     * @param  array<int, int>  $formIds
     * @param  array<int, int>  $scopeIds
     * @return array<string, int>
     */
    private function evaluationsByGoal(array $groupOf, array $formIds, array $scopeIds, CarbonInterface $from, CarbonInterface $to): array
    {
        if ($groupOf === [] || $scopeIds === [] || $formIds === []) {
            return [];
        }

        $formOf = Question::withTrashed()->whereIn('id', array_keys($groupOf))->pluck('form_id', 'id');
        $formsOfGoal = [];
        foreach ($groupOf as $questionId => $key) {
            $formId = (int) ($formOf[$questionId] ?? 0);
            if ($formId > 0) {
                $formsOfGoal[$key][$formId] = true;
            }
        }

        $counts = Conformity::evaluations($formIds, $from, $to)
            ->whereIn('evaluations.sector_id', $scopeIds)
            ->selectRaw('evaluations.form_id, COUNT(*) AS total')
            ->groupBy('evaluations.form_id')
            ->pluck('total', 'form_id');

        $out = [];
        foreach ($formsOfGoal as $key => $forms) {
            $sum = 0;
            foreach (array_keys($forms) as $formId) {
                $sum += (int) ($counts[$formId] ?? 0);
            }
            $out[$key] = $sum;
        }

        return $out;
    }
}
