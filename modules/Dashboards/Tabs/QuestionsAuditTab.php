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
 * Conformidade por pergunta de um formulário de auditoria (ex.: Unidades Assistenciais),
 * com resumo geral e recorte por setor. config: form_id (obrigatório).
 */
final class QuestionsAuditTab implements TabType
{
    public const TYPE = 'questions_audit';

    private const CHOICE_TYPES = ['select', 'radio'];

    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array
    {
        $formId = (int) $tab->option('form_id');
        $sectorOptions = [];
        if ($formId < 1) {
            return [
                'form_id' => null,
                'evaluations' => 0,
                'summary' => Conformity::withRate(Conformity::EMPTY),
                'sectors' => [],
                'sector_options' => $sectorOptions,
                'questions' => [],
            ];
        }

        $sectorIds = collect($request->input('sector_ids', $request->filled('sector_id') ? [$request->integer('sector_id')] : []))->map(fn ($id) => (int) $id)->unique()->all();
        $formIds = [$formId];
        $questions = Question::withTrashed()
            ->where('form_id', $formId)
            ->whereIn('input_type', self::CHOICE_TYPES)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'text', 'position']);

        $questionIds = $questions->pluck('id')->map(fn ($id) => (int) $id)->all();

        $allSectorIds = Conformity::evaluations($formIds, $from, $to)
            ->whereNotNull('evaluations.sector_id')
            ->distinct()
            ->pluck('evaluations.sector_id');
        $sectorOptions = Sector::query()->whereIn('id', $allSectorIds)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Sector $sector) => ['id' => (int) $sector->id, 'name' => (string) $sector->name])->values()->all();

        $scoped = function ($query) use ($sectorIds) {
            if ($sectorIds !== []) {
                $query->whereIn('evaluations.sector_id', $sectorIds);
            }

            return $query;
        };

        $evaluations = $scoped(Conformity::evaluations($formIds, $from, $to))->count();

        if ($questionIds === []) {
            return [
                'form_id' => $formId,
                'evaluations' => $evaluations,
                'summary' => Conformity::withRate(Conformity::EMPTY),
                'sectors' => [],
                'sector_options' => $sectorOptions,
                'questions' => [],
            ];
        }

        $byQuestion = [];
        $scoped(Conformity::answers($formIds, $questionIds, $from, $to, ['answers.question_id']))
            ->groupBy('answers.question_id')
            ->get()
            ->each(function ($row) use (&$byQuestion) {
                $byQuestion[(int) $row->question_id] = Conformity::add(Conformity::EMPTY, $row);
            });

        $bySector = [];
        Conformity::answers($formIds, $questionIds, $from, $to, ['evaluations.sector_id'])->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
            ->groupBy('evaluations.sector_id')
            ->get()
            ->each(function ($row) use (&$bySector) {
                $bySector[(string) ($row->sector_id ?? '')] = Conformity::add(Conformity::EMPTY, $row);
            });

        $evalBySector = Conformity::evaluations($formIds, $from, $to)->when($sectorIds !== [], fn ($query) => $query->whereIn('evaluations.sector_id', $sectorIds))
            ->groupBy('evaluations.sector_id')
            ->selectRaw('evaluations.sector_id, COUNT(*) AS total')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) ($row->sector_id ?? '') => (int) $row->total]);

        $sectorNames = Sector::query()
            ->whereIn('id', collect($bySector)->keys()->filter()->map(fn ($id) => (int) $id))
            ->pluck('name', 'id');

        $summary = array_reduce($byQuestion, fn (array $carry, array $cell) => Conformity::add($carry, $cell), Conformity::EMPTY);

        $sectors = [];
        foreach ($bySector as $sectorKey => $cell) {
            if ($cell['yes'] + $cell['no'] + $cell['na'] === 0) {
                continue;
            }
            $sectors[] = [
                'id' => $sectorKey === '' ? null : (int) $sectorKey,
                'name' => $sectorKey === '' ? 'Sem setor' : (string) ($sectorNames[(int) $sectorKey] ?? "Setor {$sectorKey}"),
                ...Conformity::withRate($cell),
                'evaluations' => $evalBySector[$sectorKey] ?? 0,
            ];
        }
        usort($sectors, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        $payload = $questions->map(function (Question $question) use ($byQuestion) {
            $cell = $byQuestion[(int) $question->id] ?? Conformity::EMPTY;

            return [
                'id' => (int) $question->id,
                'text' => trim((string) $question->text),
                ...Conformity::withRate($cell),
            ];
        })->values()->all();

        return [
            'form_id' => $formId,
            'evaluations' => $evaluations,
            'summary' => Conformity::withRate($summary),
            'filters' => ['sector_id' => count($sectorIds) === 1 ? $sectorIds[0] : null, 'sector_ids' => $sectorIds],
            'sectors' => $sectors,
            'sector_options' => $sectorOptions,
            'questions' => $payload,
        ];
    }
}
