<?php

namespace Modules\Dashboards\Tabs;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\Conformity;
use Modules\Formularios\Models\Question;
use Modules\Formularios\Models\Sector;

/**
 * Conformidade por grupo de perguntas (metas), dimensionada pelo setor da avaliação.
 *
 * config: group_pattern (regex sobre o nome curto do grupo),
 *         sector_pattern opcional (regex sobre o nome do setor; ex. `/^ALA\b/i` no BI NSP).
 */
final class GoalsBySectorTab implements TabType
{
    public const TYPE = 'goals_by_sector';

    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array
    {
        $sources = $dashboard->sources();
        $formIds = $dashboard->formIds();
        $overallFormIds = Conformity::overallFormIds($sources) ?: $formIds;
        [$goals, $groupOf] = Conformity::goals($sources, (string) $tab->option('group_pattern', '/^meta\b/i'));
        $scopeIds = $this->sectorScopeIds($dashboard, $tab->option('sector_pattern'));

        // Contagem do cartão "Avaliações" / total geral: só formulários nativos (sem goal no vínculo).
        $evaluationsQuery = Conformity::evaluations($overallFormIds, $from, $to);
        if ($scopeIds !== null) {
            $evaluationsQuery->whereIn('evaluations.sector_id', $scopeIds);
        }
        $evaluations = $evaluationsQuery
            ->groupBy('evaluations.sector_id')
            ->selectRaw('evaluations.sector_id, COUNT(*) AS total')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) ($row->sector_id ?? '') => (int) $row->total]);

        // Avaliações por formulário × setor — cada meta usa só os formulários das suas perguntas
        // (Meta 5 / higiene não herda a contagem do checklist).
        $questionForms = $groupOf === []
            ? collect()
            : Question::withTrashed()->whereIn('id', array_keys($groupOf))->pluck('form_id', 'id');
        $formsByGoal = [];
        foreach ($groupOf as $questionId => $goalKey) {
            $formsByGoal[$goalKey][(int) $questionForms[$questionId]] = true;
        }
        $goalFormIds = array_values(array_unique(array_merge(...array_map('array_keys', array_values($formsByGoal) ?: [[]]))));
        $evalsByFormSector = [];
        if ($goalFormIds !== []) {
            $evalsQuery = Conformity::evaluations($goalFormIds, $from, $to);
            if ($scopeIds !== null) {
                $evalsQuery->whereIn('evaluations.sector_id', $scopeIds);
            }
            $evalsQuery
                ->groupBy('evaluations.form_id', 'evaluations.sector_id')
                ->selectRaw('evaluations.form_id, evaluations.sector_id, COUNT(*) AS total')
                ->get()
                ->each(function ($row) use (&$evalsByFormSector) {
                    $evalsByFormSector[(int) $row->form_id][(string) ($row->sector_id ?? '')] = (int) $row->total;
                });
        }

        $rows = collect();
        if ($groupOf !== [] && ($scopeIds === null || $scopeIds !== [])) {
            $answersQuery = Conformity::answers($formIds, array_keys($groupOf), $from, $to, ['answers.question_id', 'evaluations.sector_id']);
            if ($scopeIds !== null) {
                $answersQuery->whereIn('evaluations.sector_id', $scopeIds);
            }
            $rows = $answersQuery
                ->groupBy('answers.question_id', 'evaluations.sector_id')
                ->get();
        }

        $sectorNames = Sector::query()->whereIn('id', $rows->pluck('sector_id')->filter()->unique())->pluck('name', 'id');

        $tally = [];
        foreach ($rows as $row) {
            $goal = $groupOf[(int) $row->question_id] ?? null;
            if ($goal !== null) {
                $sector = (string) ($row->sector_id ?? '');
                $tally[$goal][$sector] = Conformity::add($tally[$goal][$sector] ?? Conformity::EMPTY, $row);
            }
        }

        $payload = [];
        foreach ($goals as $key => $goal) {
            $sectors = [];
            $sum = Conformity::EMPTY;
            $goalForms = array_keys($formsByGoal[$key] ?? []);
            $goalEvals = 0;
            foreach ($goalForms as $formId) {
                foreach ($evalsByFormSector[$formId] ?? [] as $count) {
                    $goalEvals += $count;
                }
            }
            $useEvalDenom = Conformity::usesEvaluationDenominator($goal);
            foreach ($tally[$key] ?? [] as $sector => $cell) {
                $sector = (string) $sector;
                $sum = Conformity::add($sum, $cell);
                if ($cell['yes'] + $cell['no'] === 0) {
                    continue;
                }
                $sectorEvals = 0;
                foreach ($goalForms as $formId) {
                    $sectorEvals += $evalsByFormSector[$formId][$sector] ?? 0;
                }
                $sectors[] = [
                    'id' => $sector === '' ? null : (int) $sector,
                    'name' => $sector === '' ? 'Sem setor' : (string) ($sectorNames[(int) $sector] ?? "Setor {$sector}"),
                    ...Conformity::withRate($cell, $useEvalDenom ? $sectorEvals : null),
                    'evaluations' => $sectorEvals,
                ];
            }
            usort($sectors, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

            $payload[] = [
                ...$goal,
                ...Conformity::withRate($sum, $useEvalDenom ? $goalEvals : null),
                'sectors' => $sectors,
            ];
        }

        // KPI geral = todas as respostas dos forms nativos (BI: 1+28), não só grupos Meta*.
        $summary = ($scopeIds !== null && $scopeIds === [])
            ? Conformity::withRate(Conformity::EMPTY)
            : Conformity::totals($overallFormIds, $from, $to, $scopeIds);

        return [
            'evaluations' => $evaluations->sum(),
            'summary' => $summary,
            'goals' => $payload,
        ];
    }

    /**
     * null = todos os setores; lista = só os que casam com o padrão.
     *
     * @return array<int, int>|null
     */
    private function sectorScopeIds(Dashboard $dashboard, mixed $pattern): ?array
    {
        if (! is_string($pattern) || trim($pattern) === '') {
            return null;
        }

        $source = collect();
        foreach ($dashboard->forms as $form) {
            $allowed = $form->allowedSectors()->pluck('sectors.name', 'sectors.id');
            if ($allowed->isEmpty()) {
                $source = Sector::query()->pluck('name', 'id');
                break;
            }
            $source = $source->union($allowed);
        }

        return $source
            ->filter(fn ($name) => @preg_match($pattern, (string) $name) === 1)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
