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
        '5' => ['bar' => '#1f8a5b', 'text' => '#ffffff', 'ink' => '#1f8a5b'],
        '6.1' => ['bar' => '#f7b267', 'text' => '#141a2e', 'ink' => '#9a5300'],
        '6.2' => ['bar' => '#e8590c', 'text' => '#ffffff', 'ink' => '#c2410c'],
    ];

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
        $sectorId = $request->filled('sector_id') ? (int) $request->input('sector_id') : null;
        $report = $this->build($dashboard, $tab, $to, $sectorId);

        $pdf = Pdf::loadView('dashboards::pdf.ala-report', $report)->setPaper('a4', 'portrait');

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
    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $to, ?int $sectorId = null): array
    {
        $scope = TabScope::forms($dashboard, $tab);
        $sources = $scope['sources'];
        $formIds = $scope['formIds'];
        $overallFormIds = $scope['overallFormIds'];
        [$goals, $groupOf] = Conformity::goals($sources, (string) $tab->option('group_pattern', '/^meta\b/i'));
        [$goals, $groupOf, $excludedQuestions] = Conformity::dropGoals($goals, $groupOf, $tab->option('exclude_pattern'));
        $sectors = TabScope::sectors($dashboard, $tab, $formIds);

        if ($sectorId !== null && $sectors->has($sectorId)) {
            $sectors = $sectors->only([$sectorId]);
        }

        $months = max(1, min(24, (int) $tab->option('months', 6)));
        $refStart = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ)->startOfMonth();
        $refEnd = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ);
        $historyStart = $refStart->subMonths($months - 1);
        $utc = fn (CarbonImmutable $date) => $date->utc();
        $monthKey = $refStart->format('Y-m');

        $scopeIds = $sectors->keys()->all();

        $byMonth = [];
        $byGoal = [];
        $evaluationsBySector = [];

        // Histórico do PDF = todas as respostas dos forms nativos (mesmo critério do KPI Geral).
        if ($scopeIds !== [] && $overallFormIds !== []) {
            $monthExpr = "DATE_FORMAT(CONVERT_TZ(evaluations.created_at, '+00:00', '".self::LOCAL_OFFSET."'), '%Y-%m')";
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
            Conformity::answers($formIds, array_keys($groupOf), $utc($refStart), $utc($refEnd), [
                'evaluations.sector_id',
                'answers.question_id',
            ])
                ->whereIn('evaluations.sector_id', $scopeIds)
                ->groupBy('evaluations.sector_id', 'answers.question_id')
                ->get()
                ->each(function ($row) use (&$byGoal, $groupOf) {
                    $key = $groupOf[(int) $row->question_id] ?? null;
                    if ($key === null) {
                        return;
                    }
                    $sid = (int) $row->sector_id;
                    $byGoal[$sid][$key] = Conformity::add($byGoal[$sid][$key] ?? Conformity::EMPTY, $row);
                });
        }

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
                $history[] = [
                    'month' => $ym,
                    'label' => $this->shortMonth($ym),
                    ...Conformity::withRate($byMonth[$sid][$ym] ?? Conformity::EMPTY),
                ];
            }

            $current = end($history) ?: ['month' => $monthKey, 'label' => $this->shortMonth($monthKey), ...Conformity::withRate(Conformity::EMPTY)];
            $goalsOnPage = [];
            foreach ($goals as $goal) {
                $cell = Conformity::withRate($byGoal[$sid][$goal['key']] ?? Conformity::EMPTY);
                if ($cell['rate'] === null) {
                    continue;
                }
                $number = $this->goalNumber($goal['short'], $goal['name']);
                $target = $number && isset(self::GOAL_TARGETS[$number]) ? self::GOAL_TARGETS[$number] : null;
                $color = $number && isset(self::GOAL_COLORS[$number])
                    ? self::GOAL_COLORS[$number]
                    : ['bar' => '#25335d', 'text' => '#ffffff', 'ink' => '#25335d'];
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
                ];
            }

            $pages[] = [
                'sector_id' => $sid,
                'sector_name' => (string) $name,
                'month' => $monthKey,
                'month_label' => $this->numericMonth($monthKey),
                'months' => $months,
                'evaluations' => $evaluationsBySector[$sid] ?? 0,
                'evaluations_label' => number_format($evaluationsBySector[$sid] ?? 0, 0, ',', '.'),
                'current' => [
                    ...$current,
                    'rate_label' => $this->formatRate($current['rate'] ?? null),
                ],
                'history' => $history,
                'goals' => $goalsOnPage,
            ];
        }

        $tabSlug = $this->slug($tab->key !== '' ? $tab->key : $tab->name);
        $slug = $sectorId !== null && $pages !== []
            ? $this->slug($pages[0]['sector_name'])
            : null;

        return [
            'dashboard' => $dashboard->name,
            'month' => $monthKey,
            'month_label' => $refStart->format('m/Y'),
            'months' => $months,
            'filename' => $slug
                ? "{$tabSlug}-{$slug}-{$monthKey}.pdf"
                : "{$tabSlug}-{$monthKey}.pdf",
            'pages' => $pages,
        ];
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
