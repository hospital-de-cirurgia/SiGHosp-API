<?php

namespace Modules\Dashboards\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\Conformity;
use Modules\Dashboards\Support\GoalDiamondPng;
use Modules\Dashboards\Support\TabScope;
use Modules\Dashboards\Tabs\SectorHistoryTab;
use Modules\Formularios\Models\Question;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Relatório PDF das abas `sector_history` (Alas, CCG/CC, Urgência…): monta os dados e devolve o PDF.
 */
class AlaReportService
{
    public function __construct(private readonly DashboardService $dashboards) {}

    private const LOCAL_TZ = 'America/Sao_Paulo';

    private const LOCAL_OFFSET = '-03:00';

    /** @var array<string, array{min: float, excellence?: float}> */
    private const GOAL_TARGETS = [
        '1' => ['min' => 95],
        '2' => ['min' => 90],
        '3' => ['min' => 95],
        '4' => ['min' => 85],
        '5' => ['min' => 70, 'excellence' => 95],
        '6.1' => ['min' => 95],
        '6.2' => ['min' => 90],
    ];

    /** @var array<string, array{bar: string, text: string, ink: string}> */
    private const GOAL_COLORS = [
        '1' => ['bar' => '#c62828', 'text' => '#ffffff', 'ink' => '#b71c1c'],
        '2' => ['bar' => '#f2c014', 'text' => '#141a2e', 'ink' => '#8a6a00'],
        '3' => ['bar' => '#2f4f8f', 'text' => '#ffffff', 'ink' => '#2f4f8f'],
        '4' => ['bar' => '#13204a', 'text' => '#ffffff', 'ink' => '#13204a'],
        '5' => ['bar' => '#1f8a5b', 'text' => '#ffffff', 'ink' => '#17704a'],
        '6.1' => ['bar' => '#f7b267', 'text' => '#141a2e', 'ink' => '#9a5300'],
        '6.2' => ['bar' => '#e8590c', 'text' => '#ffffff', 'ink' => '#c2410c'],
    ];

    private const FALLBACK_COLOR = ['bar' => '#25335d', 'text' => '#ffffff', 'ink' => '#25335d'];

    /** Mês atual e anteriores no histórico, iguais ao app (`navy` / `chartSoft`). */
    private const BAR_CURRENT = '#25335d';

    private const BAR_PAST = '#7795c9';

    /** Com uma meta filtrada, os meses anteriores usam a cor da meta a 45% (o app usa opacity). */
    private const PAST_ALPHA = 0.45;

    /** Mesmos rótulos curtos da aba Alas no app. */
    private const SHORT_MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    public function download(Dashboard $dashboard, string $key, Request $request): Response
    {
        $tab = $this->dashboards->resolveTab($dashboard, $key);
        if ($tab->type !== SectorHistoryTab::TYPE) {
            throw new NotFoundHttpException;
        }

        $dashboard->load(['forms.allowedSectors']);
        [, $to] = $this->dashboards->period($request);
        $sectorIds = collect($request->input('sector_ids', $request->filled('sector_id') ? [$request->integer('sector_id')] : []))->map(fn ($id) => (int) $id)->unique()->all();
        $goalKeys = collect($request->input('goals', []))->map(fn ($key) => (string) $key)->filter()->unique()->values()->all();
        $report = $this->build($dashboard, $tab, $to, $sectorIds, $goalKeys);

        $pdf = Pdf::loadView('dashboards::pdf.ala-report', $report)->setPaper('a4', 'landscape');

        if ($request->query('token')) {
            return $pdf->stream($report['filename']);
        }

        return $pdf->download($report['filename']);
    }

    /**
     * @return array{
     *   dashboard: string,
     *   month: string,
     *   months: int,
     *   filename: string,
     *   pages: list<array<string, mixed>>
     * }
     */
    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $to, ?array $sectorIds = null, array $goalKeys = []): array
    {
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
        $monthKey = $refStart->format('Y-m');

        $sectors = TabScope::withEvaluations(TabScope::sectors($dashboard, $tab, $formIds), $formIds, $utc($historyStart), $utc($refEnd));

        // Mesmo recorte do filtro de meta da aba: a série passa a ser a soma das metas escolhidas.
        $selectedGoals = array_values(array_filter($goals, fn (array $goal) => in_array($goal['key'], $goalKeys, true)));
        $selectedKeys = array_column($selectedGoals, 'key');
        $singleGoal = count($selectedGoals) === 1 ? $selectedGoals[0] : null;

        if ($sectorIds !== null && $sectorIds !== []) {
            $allowedIds = array_values(array_intersect($sectorIds, $sectors->keys()->map(fn ($id) => (int) $id)->all()));
            $sectors = $sectors->only($allowedIds);
        }

        $scopeIds = $sectors->keys()->all();

        $byMonth = [];
        $byGoalMonth = [];
        $evaluationsBySector = [];
        $monthExpr = "DATE_FORMAT(CONVERT_TZ(evaluations.created_at, '+00:00', '".self::LOCAL_OFFSET."'), '%Y-%m')";

        // Histórico do PDF = todas as respostas dos forms nativos (mesmo critério do KPI Geral).
        if ($scopeIds !== [] && $overallFormIds !== []) {
            $rollup = Conformity::answerRollup($overallFormIds, $utc($historyStart), $utc($refEnd), [
                'evaluations.sector_id',
                "{$monthExpr} AS ym",
            ], $scopeIds);
            if ($excludedQuestions !== []) {
                $rollup->whereNotIn('answers.question_id', $excludedQuestions);
            }
            $rollup
                ->groupByRaw('evaluations.sector_id, '.$monthExpr)
                ->get()
                ->each(function ($row) use (&$byMonth) {
                    $sid = (int) $row->sector_id;
                    $byMonth[$sid][$row->ym] = Conformity::add(Conformity::EMPTY, $row);
                });
        }

        if ($scopeIds !== [] && $groupOf !== []) {
            Conformity::answers($formIds, array_keys($groupOf), $utc($historyStart), $utc($refEnd), [
                'evaluations.sector_id',
                'answers.question_id',
                "{$monthExpr} AS ym",
            ])
                ->whereIn('evaluations.sector_id', $scopeIds)
                ->groupBy('evaluations.sector_id', 'answers.question_id')
                ->groupByRaw($monthExpr)
                ->get()
                ->each(function ($row) use (&$byGoalMonth, $groupOf) {
                    $key = $groupOf[(int) $row->question_id] ?? null;
                    if ($key === null) {
                        return;
                    }
                    $sid = (int) $row->sector_id;
                    $ym = (string) $row->ym;
                    $byGoalMonth[$sid][$key][$ym] = Conformity::add($byGoalMonth[$sid][$key][$ym] ?? Conformity::EMPTY, $row);
                });
        }

        $goalEvaluations = $singleGoal === null
            ? []
            : $this->evaluationsForGoal($singleGoal['key'], $groupOf, $formIds, $scopeIds, $utc($refStart), $utc($refEnd));

        $scopeLabel = match (count($selectedGoals)) {
            0 => 'Todas as metas',
            1 => $singleGoal['short'],
            default => count($selectedGoals).' metas',
        };
        [, $singleTarget, $singleColor] = $singleGoal === null ? [null, null, null] : $this->goalMeta($singleGoal);
        $barCurrent = $singleColor['bar'] ?? self::BAR_CURRENT;
        $barPast = $singleColor === null ? self::BAR_PAST : $this->tint($singleColor['bar'], self::PAST_ALPHA);

        if ($scopeIds !== [] && $overallFormIds !== []) {
            Conformity::evaluations($overallFormIds, $utc($refStart), $utc($refEnd))
                ->whereIn('evaluations.sector_id', $scopeIds)
                ->selectRaw('evaluations.sector_id, COUNT(*) AS total')
                ->groupBy('evaluations.sector_id')
                ->get()
                ->each(function ($row) use (&$evaluationsBySector) {
                    $evaluationsBySector[(int) $row->sector_id] = (int) $row->total;
                });
        }

        $pages = [];
        foreach ($sectors as $id => $name) {
            $sid = (int) $id;
            $history = [];
            for ($cursor = $historyStart; $cursor <= $refStart; $cursor = $cursor->addMonth()) {
                $ym = $cursor->format('Y-m');
                $cell = $byMonth[$sid][$ym] ?? Conformity::EMPTY;
                if ($selectedKeys !== []) {
                    $cell = Conformity::EMPTY;
                    foreach ($selectedKeys as $key) {
                        $cell = Conformity::add($cell, $byGoalMonth[$sid][$key][$ym] ?? Conformity::EMPTY);
                    }
                }
                $point = Conformity::withRate($cell);
                $history[] = [
                    'month' => $ym,
                    'label' => $this->shortMonth($ym),
                    ...$point,
                    'rate_label' => $this->formatRate($point['rate']),
                ];
            }

            $current = end($history) ?: ['month' => $monthKey, 'label' => $this->shortMonth($monthKey), ...Conformity::withRate(Conformity::EMPTY)];
            $scopeStanding = $this->standing($current['rate'] ?? null, $singleTarget);
            $evaluations = $singleGoal === null ? ($evaluationsBySector[$sid] ?? 0) : ($goalEvaluations[$sid] ?? 0);
            $goalsOnPage = [];
            foreach ($goals as $goal) {
                $cell = Conformity::withRate($byGoalMonth[$sid][$goal['key']][$monthKey] ?? Conformity::EMPTY);
                if ($cell['rate'] === null) {
                    continue;
                }
                [$number, $target, $color] = $this->goalMeta($goal);
                $standing = $this->standing($cell['rate'], $target);
                $icon = $number ?? 'default';
                $goalsOnPage[] = [
                    'key' => $goal['key'],
                    'short' => $goal['short'],
                    'short_upper' => mb_strtoupper($goal['short'], 'UTF-8'),
                    'name' => $goal['name'],
                    'title' => $this->goalTitle($goal['name']),
                    'icon' => $icon,
                    'diamond' => GoalDiamondPng::dataUri($color['bar'], $color['text'], $icon),
                    'yes' => $cell['yes'],
                    'no' => $cell['no'],
                    'na' => $cell['na'],
                    'rate' => $cell['rate'],
                    'rate_label' => $this->formatRate($cell['rate']),
                    'color' => $color,
                    'target' => $target,
                    'target_label' => $this->targetLabel($target),
                    'standing' => $standing,
                    'standing_label' => $this->standingLabel($standing),
                    'selected' => in_array($goal['key'], $selectedKeys, true),
                ];
            }

            $pages[] = [
                'sector_id' => $sid,
                'sector_name' => (string) $name,
                'month' => $monthKey,
                'month_label' => $this->numericMonth($monthKey),
                'months' => $months,
                'evaluations' => $evaluations,
                'evaluations_label' => number_format($evaluations, 0, ',', '.'),
                'current' => [
                    ...$current,
                    'rate_label' => $this->formatRate($current['rate'] ?? null),
                ],
                'history' => $history,
                'goals' => $goalsOnPage,
                'scope_label' => $scopeLabel,
                'scope_standing' => $scopeStanding,
                'scope_flag' => $this->flagLabel($scopeStanding, $singleTarget),
                'bar_current' => $barCurrent,
                'bar_past' => $barPast,
            ];
        }

        $tabSlug = $this->slug($tab->key !== '' ? $tab->key : $tab->name);
        $parts = [$tabSlug];
        if (count($sectorIds ?? []) === 1 && $pages !== []) {
            $parts[] = $this->slug($pages[0]['sector_name']);
        }
        if ($singleGoal !== null) {
            $parts[] = $this->slug($singleGoal['short']);
        }
        $parts[] = $monthKey;

        return [
            'dashboard' => $dashboard->name,
            'month' => $monthKey,
            'month_label' => $refStart->format('m/Y'),
            'months' => $months,
            'filename' => implode('-', $parts).'.pdf',
            'pages' => $pages,
            'logo' => $this->pngDataUri('logo-cirurgia-branco.png'),
            'header_bg' => $this->pngDataUri('header-bg.png'),
        ];
    }

    private function pngDataUri(string $file): ?string
    {
        $png = @file_get_contents(dirname(__DIR__).'/resources/pdf/'.$file);

        return $png === false ? null : 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * @param  array{short: string, name: string}  $goal
     * @return array{0: ?string, 1: array{min: float, excellence?: float}|null, 2: array{bar: string, text: string, ink: string}}
     */
    private function goalMeta(array $goal): array
    {
        $number = $this->goalNumber($goal['short'], $goal['name']);
        $target = $number !== null ? (self::GOAL_TARGETS[$number] ?? null) : null;
        $color = $number !== null ? (self::GOAL_COLORS[$number] ?? self::FALLBACK_COLOR) : self::FALLBACK_COLOR;

        return [$number, $target, $color];
    }

    /**
     * Avaliações do mês por setor nos forms que têm perguntas da meta (mesma conta da aba).
     *
     * @param  array<int, string>  $groupOf
     * @param  array<int, int>  $formIds
     * @param  array<int, int>  $scopeIds
     * @return array<int, int>
     */
    private function evaluationsForGoal(string $key, array $groupOf, array $formIds, array $scopeIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $questionIds = array_keys(array_filter($groupOf, fn ($goal) => (string) $goal === $key));
        if ($questionIds === [] || $scopeIds === [] || $formIds === []) {
            return [];
        }

        $goalFormIds = Question::withTrashed()->whereIn('id', $questionIds)->pluck('form_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => in_array($id, array_map('intval', $formIds), true))
            ->unique()->values()->all();
        if ($goalFormIds === []) {
            return [];
        }

        return Conformity::evaluations($goalFormIds, $from, $to)
            ->whereIn('evaluations.sector_id', $scopeIds)
            ->selectRaw('evaluations.sector_id, COUNT(*) AS total')
            ->groupBy('evaluations.sector_id')
            ->pluck('total', 'sector_id')
            ->mapWithKeys(fn ($total, $sid) => [(int) $sid => (int) $total])
            ->all();
    }

    /** Status + limite relevante, como `goalFlagLabel` no app ("Na meta · ≥ 95%"). */
    private function flagLabel(?string $standing, ?array $target): ?string
    {
        if ($standing === null || $target === null) {
            return null;
        }
        $line = $standing === 'excellence' && isset($target['excellence']) ? $target['excellence'] : $target['min'];

        return $this->standingLabel($standing).' · ≥ '.$line.'%';
    }

    /** Mistura a cor com branco: Dompdf não aplica `opacity` de forma confiável. */
    private function tint(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, '#');
        $out = '#';
        foreach ([0, 2, 4] as $offset) {
            $channel = hexdec(substr($hex, $offset, 2));
            $out .= sprintf('%02x', (int) round($channel * $alpha + 255 * (1 - $alpha)));
        }

        return $out;
    }

    private function goalNumber(string $short, string $name): ?string
    {
        foreach ([$short, $name] as $label) {
            if (preg_match('/meta\s*(\d+(?:\.\d+)?)/iu', $label, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    private function goalTitle(string $name): string
    {
        $parts = preg_split('/\s+-\s+/u', $name, 2);

        return $parts !== false && count($parts) > 1 ? $parts[1] : $name;
    }

    /** "2026-07" → "jul/26" — igual ao app. */
    private function shortMonth(string $month): string
    {
        [$year, $value] = array_pad(explode('-', $month, 2), 2, '');
        $index = ((int) $value) - 1;

        return (self::SHORT_MONTHS[$index] ?? $value).'/'.substr($year, -2);
    }

    /** "2026-07" → "07/2026" — igual ao app. */
    private function numericMonth(string $month): string
    {
        [$year, $value] = array_pad(explode('-', $month, 2), 2, '');

        return $value.'/'.$year;
    }

    private function formatRate(?float $rate): string
    {
        if ($rate === null) {
            return '—';
        }

        return number_format($rate, 1, ',', '.').'%';
    }

    /**
     * @param  array{min: float, excellence?: float}|null  $target
     */
    private function targetLabel(?array $target): ?string
    {
        if ($target === null) {
            return null;
        }
        if (isset($target['excellence'])) {
            return 'mín. '.$target['min'].'% · excel. '.$target['excellence'].'%';
        }

        return '≥ '.$target['min'].'%';
    }

    /**
     * @param  array{min: float, excellence?: float}|null  $target
     */
    private function standing(?float $rate, ?array $target): ?string
    {
        if ($rate === null || $target === null) {
            return null;
        }
        if (isset($target['excellence']) && $rate >= $target['excellence']) {
            return 'excellence';
        }
        if ($rate >= $target['min']) {
            return isset($target['excellence']) ? 'minimum' : 'met';
        }

        return 'below';
    }

    private function standingLabel(?string $standing): ?string
    {
        return match ($standing) {
            'excellence' => 'Excelência',
            'minimum' => 'Mínima',
            'met' => 'Na meta',
            'below' => 'Abaixo',
            default => null,
        };
    }

    private function slug(string $name): string
    {
        $slug = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'ala';
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : 'ala';
    }
}
