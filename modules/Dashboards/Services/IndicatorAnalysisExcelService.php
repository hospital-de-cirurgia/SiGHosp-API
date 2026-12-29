<?php

namespace Modules\Dashboards\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Support\SimpleXlsx;
use Modules\Dashboards\Tabs\IndicatorAnalysisTab;

/**
 * Gera planilha Excel (.xlsx) com o detalhamento completo da aba Análise de Indicadores:
 * Resumo, Por Pergunta, Por Setor e Série Mensal — respeitando os filtros de setor e meta.
 */
final class IndicatorAnalysisExcelService
{
    private const LOCAL_TZ = 'America/Sao_Paulo';

    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function download(Dashboard $dashboard, string $tabKey, Request $request): Response
    {
        $dashboards = app(DashboardService::class);
        $tab = $dashboards->resolveTab($dashboard, $tabKey);
        $from = CarbonImmutable::parse((string) $request->input('from'))->utc();
        $to = CarbonImmutable::parse((string) $request->input('to'))->utc();

        $goalFilter = collect($request->input('goals', []))
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->values()
            ->all();

        $data = app(IndicatorAnalysisTab::class)->build($dashboard, $tab, $from, $to, $request);

        $allGoals = $data['goals'];
        $goals = $goalFilter === []
            ? $allGoals
            : array_values(array_filter($allGoals, fn (array $g) => in_array($g['key'], $goalFilter, true)));

        $fromLocal = $from->setTimezone(self::LOCAL_TZ);
        $toLocal = $to->setTimezone(self::LOCAL_TZ);
        $periodLabel = $fromLocal->format('d/m/Y').' a '.$toLocal->format('d/m/Y');
        $generatedAt = now()->setTimezone(self::LOCAL_TZ)->format('d/m/Y H:i');

        $selectedSectorIds = $data['filters']['sector_ids'] ?? [];
        $sectorNames = collect($data['sectors'])
            ->filter(fn (array $s) => in_array($s['id'], $selectedSectorIds, true))
            ->pluck('name')
            ->all();
        $sectorScope = $sectorNames === [] ? 'Todos os setores' : implode(', ', $sectorNames);

        $goalScope = $goalFilter === []
            ? 'Todas as metas e riscos'
            : implode(', ', array_map(fn (array $g) => $g['short'], $goals));

        $xlsx = new SimpleXlsx;
        $this->buildResumoSheet($xlsx, $dashboard->name, $tab->name, $periodLabel, $sectorScope, $goalScope, $generatedAt, $data['summary'], $data['evaluations'], $goals, $goalFilter === []);
        $this->buildPerguntasSheet($xlsx, $goals);
        $this->buildSetoresSheet($xlsx, $data['by_sector'], $goals, $goalFilter === []);
        $this->buildMensalSheet($xlsx, $data['history'] ?? [], $goals, $goalFilter === []);

        $filename = Str::slug('analise-indicadores-'.$fromLocal->format('Y-m-d').'-'.$toLocal->format('Y-m-d')).'.xlsx';

        return response($xlsx->toBinary(), 200, [
            'Content-Type' => self::XLSX_MIME,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array{yes: int, no: int, na: int, rate: float|null}  $overallSummary
     * @param  array<int, array<string, mixed>>  $goals
     */
    private function buildResumoSheet(
        SimpleXlsx $xlsx,
        string $dashboardName,
        string $tabName,
        string $periodLabel,
        string $sectorScope,
        string $goalScope,
        string $generatedAt,
        array $overallSummary,
        int $evaluations,
        array $goals,
        bool $showOverall,
    ): void {
        $rows = [
            [['v' => $dashboardName.' — '.$tabName, 's' => SimpleXlsx::STYLE_TITLE]],
            [['v' => "Período: {$periodLabel} · Gerado em {$generatedAt}", 's' => SimpleXlsx::STYLE_SUBTITLE]],
            [['v' => "Setores: {$sectorScope}", 's' => SimpleXlsx::STYLE_SUBTITLE]],
            [['v' => "Escopo: {$goalScope}", 's' => SimpleXlsx::STYLE_SUBTITLE]],
            [],
            [
                ['v' => 'Indicador / Meta', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => 'Tipo', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => 'Conforme', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => 'Não conforme', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => 'Não se aplica', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => 'Total respostas', 's' => SimpleXlsx::STYLE_HEADER],
                ['v' => '% Conformidade', 's' => SimpleXlsx::STYLE_HEADER],
            ],
        ];

        foreach ($goals as $i => $goal) {
            $alt = $i % 2 === 1;
            $tS = $alt ? SimpleXlsx::STYLE_TEXT_ALT : SimpleXlsx::STYLE_TEXT;
            $iS = $alt ? SimpleXlsx::STYLE_INT_ALT : SimpleXlsx::STYLE_INT;
            $pS = $alt ? SimpleXlsx::STYLE_PCT_ALT : SimpleXlsx::STYLE_PCT;
            $yes = (int) $goal['yes'];
            $no = (int) $goal['no'];
            $na = (int) $goal['na'];
            $total = $yes + $no + $na;
            $pct = ($yes + $no) > 0 ? $yes / ($yes + $no) : null;
            $rows[] = [
                ['v' => $goal['name'], 's' => $tS],
                ['v' => ($goal['kind'] ?? 'goal') === 'risk' ? 'Risco' : 'Meta', 's' => $tS],
                ['v' => $yes, 't' => 'n', 's' => $iS],
                ['v' => $no, 't' => 'n', 's' => $iS],
                ['v' => $na, 't' => 'n', 's' => $iS],
                ['v' => $total, 't' => 'n', 's' => $iS],
                ['v' => $pct, 't' => 'p', 's' => $pS],
            ];
        }

        if ($showOverall) {
            $yes = (int) $overallSummary['yes'];
            $no = (int) $overallSummary['no'];
            $na = (int) $overallSummary['na'];
            $pct = ($yes + $no) > 0 ? $yes / ($yes + $no) : null;
            $rows[] = [
                ['v' => 'TOTAL GERAL (todas as respostas nativas)', 's' => SimpleXlsx::STYLE_TOTAL_TEXT],
                ['v' => 'Geral', 's' => SimpleXlsx::STYLE_TOTAL_TEXT],
                ['v' => $yes, 't' => 'n', 's' => SimpleXlsx::STYLE_TOTAL_INT],
                ['v' => $no, 't' => 'n', 's' => SimpleXlsx::STYLE_TOTAL_INT],
                ['v' => $na, 't' => 'n', 's' => SimpleXlsx::STYLE_TOTAL_INT],
                ['v' => $yes + $no + $na, 't' => 'n', 's' => SimpleXlsx::STYLE_TOTAL_INT],
                ['v' => $pct, 't' => 'p', 's' => SimpleXlsx::STYLE_TOTAL_PCT],
            ];
            $rows[] = [];
            $rows[] = [
                ['v' => 'Avaliações no período', 's' => SimpleXlsx::STYLE_LABEL],
                ['v' => $evaluations, 't' => 'n', 's' => SimpleXlsx::STYLE_INT],
            ];
        }

        $xlsx->addSheet('Resumo', $rows, [42, 12, 14, 16, 15, 16, 16], 6);
    }

    /** @param array<int, array<string, mixed>> $goals */
    private function buildPerguntasSheet(SimpleXlsx $xlsx, array $goals): void
    {
        $rows = [[
            ['v' => 'Indicador / Meta', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Tipo', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Pergunta', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não se aplica', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Total respostas', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => '% Conformidade', 's' => SimpleXlsx::STYLE_HEADER],
        ]];

        $idx = 0;
        foreach ($goals as $goal) {
            $kindLabel = ($goal['kind'] ?? 'goal') === 'risk' ? 'Risco' : 'Meta';
            foreach (($goal['question_details'] ?? []) as $q) {
                $alt = $idx % 2 === 1;
                $tS = $alt ? SimpleXlsx::STYLE_TEXT_ALT : SimpleXlsx::STYLE_TEXT;
                $iS = $alt ? SimpleXlsx::STYLE_INT_ALT : SimpleXlsx::STYLE_INT;
                $pS = $alt ? SimpleXlsx::STYLE_PCT_ALT : SimpleXlsx::STYLE_PCT;
                $yes = (int) $q['yes'];
                $no = (int) $q['no'];
                $na = (int) $q['na'];
                $pct = ($yes + $no) > 0 ? $yes / ($yes + $no) : null;
                $rows[] = [
                    ['v' => $goal['short'], 's' => $tS],
                    ['v' => $kindLabel, 's' => $tS],
                    ['v' => (string) $q['text'], 's' => $tS],
                    ['v' => $yes, 't' => 'n', 's' => $iS],
                    ['v' => $no, 't' => 'n', 's' => $iS],
                    ['v' => $na, 't' => 'n', 's' => $iS],
                    ['v' => $yes + $no + $na, 't' => 'n', 's' => $iS],
                    ['v' => $pct, 't' => 'p', 's' => $pS],
                ];
                $idx++;
            }
        }

        $xlsx->addSheet('Por Pergunta', $rows, [22, 10, 58, 12, 15, 14, 15, 15], 1);
    }

    /**
     * @param  array<int, array<string, mixed>>  $overallSectors
     * @param  array<int, array<string, mixed>>  $goals
     */
    private function buildSetoresSheet(SimpleXlsx $xlsx, array $overallSectors, array $goals, bool $showOverall): void
    {
        $rows = [[
            ['v' => 'Escopo / Meta', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Setor', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não se aplica', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Total respostas', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => '% Conformidade', 's' => SimpleXlsx::STYLE_HEADER],
        ]];

        $idx = 0;
        if ($showOverall) {
            foreach ($overallSectors as $sector) {
                $rows[] = $this->tallyRow('Geral', (string) $sector['name'], $sector, $idx++);
            }
        }
        foreach ($goals as $goal) {
            $sorted = $goal['sectors'] ?? [];
            usort($sorted, fn (array $a, array $b) => ($b['rate'] ?? -1) <=> ($a['rate'] ?? -1));
            foreach ($sorted as $sector) {
                $rows[] = $this->tallyRow((string) $goal['short'], (string) $sector['name'], $sector, $idx++);
            }
        }

        $xlsx->addSheet('Por Setor', $rows, [26, 36, 12, 15, 14, 15, 15], 1);
    }

    /**
     * @param  array<int, array<string, mixed>>  $overallHistory
     * @param  array<int, array<string, mixed>>  $goals
     */
    private function buildMensalSheet(SimpleXlsx $xlsx, array $overallHistory, array $goals, bool $showOverall): void
    {
        $rows = [[
            ['v' => 'Escopo / Meta', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Mês', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não conforme', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Não se aplica', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => 'Total respostas', 's' => SimpleXlsx::STYLE_HEADER],
            ['v' => '% Conformidade', 's' => SimpleXlsx::STYLE_HEADER],
        ]];

        $idx = 0;
        if ($showOverall) {
            foreach ($overallHistory as $entry) {
                $rows[] = $this->tallyRow('Geral', (string) $entry['month'], $entry, $idx++);
            }
        }
        foreach ($goals as $goal) {
            foreach (($goal['months'] ?? []) as $entry) {
                $rows[] = $this->tallyRow((string) $goal['short'], (string) $entry['month'], $entry, $idx++);
            }
        }

        $xlsx->addSheet('Série Mensal', $rows, [26, 12, 12, 15, 14, 15, 15], 1);
    }

    /** @param array<string, mixed> $entry */
    private function tallyRow(string $scope, string $label, array $entry, int $idx): array
    {
        $alt = $idx % 2 === 1;
        $tS = $alt ? SimpleXlsx::STYLE_TEXT_ALT : SimpleXlsx::STYLE_TEXT;
        $iS = $alt ? SimpleXlsx::STYLE_INT_ALT : SimpleXlsx::STYLE_INT;
        $pS = $alt ? SimpleXlsx::STYLE_PCT_ALT : SimpleXlsx::STYLE_PCT;
        $yes = (int) ($entry['yes'] ?? 0);
        $no = (int) ($entry['no'] ?? 0);
        $na = (int) ($entry['na'] ?? 0);
        $pct = ($yes + $no) > 0 ? $yes / ($yes + $no) : null;

        return [
            ['v' => $scope, 's' => $tS],
            ['v' => $label, 's' => $tS],
            ['v' => $yes, 't' => 'n', 's' => $iS],
            ['v' => $no, 't' => 'n', 's' => $iS],
            ['v' => $na, 't' => 'n', 's' => $iS],
            ['v' => $yes + $no + $na, 't' => 'n', 's' => $iS],
            ['v' => $pct, 't' => 'p', 's' => $pS],
        ];
    }
}
