<?php

namespace Modules\Dashboards\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Support\GoalDiamondPng;
use Modules\Dashboards\Support\ReportStyle;
use Modules\Dashboards\Tabs\GoalsBySectorTab;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Relatório PDF da aba `goals_by_sector` (Geral): conformidade do período e um card por meta.
 */
class GeralReportService
{
    public function __construct(private readonly DashboardService $dashboards) {}

    private const LOCAL_TZ = 'America/Sao_Paulo';

    /** Largura útil do gráfico em retrato (px do Dompdf), descontado o eixo. */
    private const PLOT_WIDTH = 670;

    /** Até 24 setores numa linha só, para as metas caberem em uma página. */
    private const COLUMN_MIN = 24;

    private const COLUMN_MAX = 56;

    private const COLUMN_GAP = 4;

    /** Largura média de uma letra maiúscula do nome do setor (DejaVu 6px). */
    private const LETTER_WIDTH = 4.0;

    public function download(Dashboard $dashboard, string $key, Request $request): Response
    {
        $tab = $this->dashboards->resolveTab($dashboard, $key);
        if ($tab->type !== GoalsBySectorTab::TYPE) {
            throw new NotFoundHttpException;
        }

        $report = $this->build($dashboard, $this->dashboards->tab($dashboard, $key, $request));
        $pdf = Pdf::loadView('dashboards::pdf.geral-report', $report)->setPaper('a4', 'portrait');

        if ($request->query('token')) {
            return $pdf->stream($report['filename']);
        }

        return $pdf->download($report['filename']);
    }

    /**
     * @param  array<string, mixed>  $data  resposta da aba (`DashboardService::tab`)
     * @return array<string, mixed>
     */
    public function build(Dashboard $dashboard, array $data): array
    {
        $from = CarbonImmutable::parse($data['period']['from'])->setTimezone(self::LOCAL_TZ);
        $to = CarbonImmutable::parse($data['period']['to'])->setTimezone(self::LOCAL_TZ);
        $periodLabel = $from->isSameDay($to)
            ? $from->format('d/m/Y')
            : $from->format('d/m/Y').' a '.$to->format('d/m/Y');

        $summary = $data['summary'];
        $scored = $summary['yes'] + $summary['no'];
        $evaluations = (int) $data['evaluations'];

        $goals = [];
        foreach ($data['goals'] as $goal) {
            $sectors = array_values(array_filter($goal['sectors'], fn (array $sector) => $sector['rate'] !== null));
            if ($sectors === []) {
                continue;
            }
            usort($sectors, fn (array $a, array $b) => $b['rate'] <=> $a['rate'] ?: strnatcasecmp($a['name'], $b['name']));

            [$number, $target, $color] = ReportStyle::goalMeta($goal);
            $standing = ReportStyle::standing($goal['rate'], $target);
            $meta = $goal['short'].' · '.count($sectors).' '.(count($sectors) === 1 ? 'setor' : 'setores');
            if (($goal['in_overall'] ?? true) === false) {
                $meta .= ' · fora do total';
            }

            $goals[] = [
                'key' => $goal['key'],
                'title' => ReportStyle::goalTitle($goal['name']),
                'meta' => $meta,
                'diamond' => GoalDiamondPng::dataUri($color['bar'], $color['text'], $number ?? 'default'),
                'color' => $color,
                'rate_label' => ReportStyle::rate($goal['rate']),
                'standing' => $standing,
                'flag' => ReportStyle::flagLabel($standing, $target),
                'foot' => ReportStyle::count($goal['yes']).' conformes · '
                    .ReportStyle::count($goal['no']).' não conformes · '
                    .ReportStyle::count($goal['na']).' N/A',
                'rows' => $this->rows(array_map(fn (array $sector) => [
                    'name' => $sector['name'],
                    'rate' => $sector['rate'],
                    'rate_label' => ReportStyle::rate($sector['rate']),
                ], $sectors)),
            ];
        }

        $parts = [ReportStyle::slug($data['tab']['key'] ?: $data['tab']['name'], 'geral'), $from->format('Y-m-d')];
        if (! $from->isSameDay($to)) {
            $parts[] = $to->format('Y-m-d');
        }

        return [
            'dashboard' => $dashboard->name,
            'tab_name' => $data['tab']['name'],
            'period_label' => $periodLabel,
            'filename' => implode('-', $parts).'.pdf',
            'kpi' => [
                'rate_label' => ReportStyle::rate($summary['rate']),
                'yes' => ReportStyle::count($summary['yes']),
                'yes_share' => $this->share($summary['yes'], $scored),
                'no' => ReportStyle::count($summary['no']),
                'no_share' => $this->share($summary['no'], $scored),
                'evaluations' => ReportStyle::count($evaluations),
            ],
            'has_data' => $evaluations > 0 && $goals !== [],
            'goals' => $goals,
            ...ReportStyle::headerAssets(),
        ];
    }

    /**
     * Quebra os setores em linhas equilibradas, como o `ColumnChart` do app.
     *
     * @param  list<array{name: string, rate: float, rate_label: string}>  $sectors
     * @return list<array{width: int, columns: list<array{name: string, rate: float, rate_label: string}>}>
     */
    private function rows(array $sectors): array
    {
        $perRow = max(1, intdiv(self::PLOT_WIDTH + self::COLUMN_GAP, self::COLUMN_MIN + self::COLUMN_GAP));
        $balanced = (int) ceil(count($sectors) / max(1, (int) ceil(count($sectors) / $perRow)));

        return array_map(function (array $chunk) {
            $count = count($chunk);
            $width = (int) floor(min((self::PLOT_WIDTH - ($count - 1) * self::COLUMN_GAP) / $count, self::COLUMN_MAX));
            $letters = max(5, (int) floor(($width + self::COLUMN_GAP) / self::LETTER_WIDTH));

            return [
                'width' => $width,
                'columns' => array_map(fn (array $sector) => ['name' => $this->columnLabel($sector['name'], $letters)] + $sector, $chunk),
            ];
        }, array_chunk($sectors, max(1, $balanced)));
    }

    /** Coluna estreita: palavra maior que a coluna vira "ORTOPED." em vez de quebrar no meio. */
    private function columnLabel(string $name, int $letters): string
    {
        return preg_replace_callback(
            '/\p{L}{'.($letters + 1).',}/u',
            fn (array $match) => mb_substr($match[0], 0, $letters - 1, 'UTF-8').'.',
            str_replace('/', '/ ', $name),
        ) ?? $name;
    }

    private function share(int $part, int $total): string
    {
        return $total <= 0 ? 'sem base' : ReportStyle::rate($part * 100 / $total);
    }
}
