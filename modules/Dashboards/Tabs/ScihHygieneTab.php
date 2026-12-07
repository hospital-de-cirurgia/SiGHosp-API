<?php

namespace Modules\Dashboards\Tabs;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Dashboards\Support\EvaluationPeriod;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\FormIdentificationField;
use Modules\Formularios\Models\Question;
use Modules\Formularios\Models\Sector;
use Throwable;

final class ScihHygieneTab implements TabType
{
    public const TYPE = 'scih_hygiene';

    private const FORM_GOAL = 'Meta 5 - Higiene das Mãos';

    private const SOURCES = [
        'audit_date' => ['data auditoria', 'dt auditoria'],
        'category' => ['categoria profissional', 'cat prof'],
        'action' => ['ação de higienização', 'acao de higienizacao'],
        'indication' => ['indicação', 'indicacao'],
        'shift' => ['turno'],
        'adherence' => ['adesão de higiene das mãos', 'higienização das mãos', 'higienizacao das maos'],
        'accessories' => ['utilização de adornos', 'utilizacao de adornos', 'adornos'],
        'technique' => ['executou a técnica correta', 'executou a tecnica correta', 'técnica correta', 'tecnica correta'],
        'observation' => ['profissional observador', 'observação profissional', 'observacao profissional'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array
    {
        $filters = $request->validate(['sector_id' => ['nullable', 'integer'], 'sector_ids' => ['nullable', 'array', 'max:50'], 'sector_ids.*' => ['integer']]);
        $sources = array_values(array_filter(
            $dashboard->sources(),
            fn (array $source): bool => $source['goal'] === self::FORM_GOAL,
        ));
        $formIds = array_column($sources, 'form_id');
        $questions = $formIds === [] ? collect() : Question::withTrashed()
            ->whereIn('form_id', $formIds)
            ->get(['id', 'form_id', 'text']);
        $fields = $formIds === [] ? collect() : FormIdentificationField::query()
            ->whereIn('form_id', $formIds)
            ->orderBy('position')
            ->get(['id', 'form_id', 'key', 'label', 'options']);
        $mapping = [];
        $usedSources = [];
        foreach (self::SOURCES as $key => $aliases) {
            $source = $this->resolveSource($fields, $questions, $aliases, $usedSources);
            $mapping[$key] = $source;
            if ($source !== null) {
                $usedSources[$source['type'].':'.$source['id']] = true;
            }
        }

        $questionIds = collect($mapping)->where('type', 'answer')->pluck('id')->unique()->values()->all();
        $fieldIds = collect($mapping)->where('type', 'field')->pluck('id')->unique()->values()->all();
        $availableSectors = $this->baseEvaluations($formIds, $from, $to, $mapping['audit_date'])
            ->whereNotNull('sector_id')
            ->distinct()
            ->pluck('sector_id')
            ->map(fn ($id): int => (int) $id);
        $sectors = $availableSectors->isEmpty()
            ? collect()
            : Sector::query()->whereIn('id', $availableSectors)->orderBy('name')->get(['id', 'name']);
        $sectorIds = collect($filters['sector_ids'] ?? (isset($filters['sector_id']) ? [$filters['sector_id']] : []))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $counts = [
            'evaluations' => 0,
            'adherence' => ['yes' => 0, 'no' => 0, 'na' => 0],
            'technique' => ['yes' => 0, 'no' => 0, 'na' => 0],
            'monthly' => [],
            'by_sector' => [],
            'categories' => [],
            'shifts' => [],
            'accessories' => [],
            'indications' => [],
            'actions' => [],
        ];

        $this->baseEvaluations($formIds, $from, $to, $mapping['audit_date'])
            ->when($sectorIds !== [], fn (Builder $builder) => $builder->whereIn('sector_id', $sectorIds))
            ->with([
                'sector:id,name',
                'answers' => fn ($builder) => $builder->whereIn('question_id', $questionIds),
                'identificationValues' => fn ($builder) => $builder->whereIn('field_id', $fieldIds)->with('field:id,key,label,options'),
            ])
            ->orderBy('id')
            ->chunkById(250, function ($evaluations) use (&$counts, $mapping): void {
                foreach ($evaluations as $evaluation) {
                    $counts['evaluations']++;
                    $date = $this->auditDate($evaluation, $mapping['audit_date']);
                    $month = $date->format('Y-m');
                    $counts['monthly'][$month] ??= [
                        'evaluations' => 0,
                        'adherence' => ['yes' => 0, 'no' => 0, 'na' => 0],
                    ];
                    $counts['monthly'][$month]['evaluations']++;
                    $sectorKey = (string) ($evaluation->sector_id ?? '');
                    $counts['by_sector'][$sectorKey] ??= ['yes' => 0, 'no' => 0, 'na' => 0, 'evaluations' => 0];
                    $counts['by_sector'][$sectorKey]['evaluations']++;

                    $actionValues = $this->valuesFor($evaluation, $mapping['action']);
                    $adherence = $mapping['adherence'] !== null
                        ? $this->classify($this->valuesFor($evaluation, $mapping['adherence']))
                        : $this->adherenceFromAction($actionValues);
                    if ($adherence !== null) {
                        $counts['adherence'][$adherence]++;
                        $counts['monthly'][$month]['adherence'][$adherence]++;
                        $counts['by_sector'][$sectorKey][$adherence]++;
                    }

                    $technique = $this->classify($this->valuesFor($evaluation, $mapping['technique']));
                    if ($technique !== null) {
                        $counts['technique'][$technique]++;
                    }

                    $categoryValues = $this->valuesFor($evaluation, $mapping['category']);
                    $indicationValues = $this->valuesFor($evaluation, $mapping['indication']);
                    $this->addCounts($counts['categories'], $categoryValues);
                    $this->addCounts($counts['shifts'], $this->valuesFor($evaluation, $mapping['shift']));
                    $this->addCounts($counts['accessories'], $this->valuesFor($evaluation, $mapping['accessories']));
                    $this->addCounts($counts['indications'], $indicationValues);
                    foreach ($actionValues as $action) {
                        $counts['actions'][$action] ??= ['count' => 0, 'indications' => []];
                        $counts['actions'][$action]['count']++;
                        $this->addCounts($counts['actions'][$action]['indications'], $indicationValues);
                    }
                }
            }, 'id');

        $records = $this->records($formIds, $from, $to, $sectorIds, $questionIds, $fieldIds, $mapping);

        $bySector = [];
        foreach ($counts['by_sector'] as $id => $tally) {
            $evaluations = (int) ($tally['evaluations'] ?? 0);
            unset($tally['evaluations']);
            $bySector[] = [
                'id' => $id !== '' ? (int) $id : null,
                'name' => $id !== '' ? (string) ($sectors->firstWhere('id', (int) $id)?->name ?? 'Ala sem cadastro') : 'Sem ala',
                ...$this->withRate($tally, $evaluations),
                'evaluations' => $evaluations,
            ];
        }
        usort($bySector, fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));

        return [
            'evaluations' => $counts['evaluations'],
            'filters' => ['sector_id' => count($sectorIds) === 1 ? $sectorIds[0] : null, 'sector_ids' => $sectorIds],
            'sectors' => $sectors->map(fn (Sector $sector): array => ['id' => (int) $sector->id, 'name' => $sector->name])->all(),
            'monthly' => collect($counts['monthly'])
                ->sortKeys()
                ->map(fn (array $bucket, string $month): array => [
                    'month' => $month,
                    'evaluations' => $bucket['evaluations'],
                    // BI: [hig] / [Avaliacoes Higiene Maos]
                    'adherence' => $this->withRate($bucket['adherence'], $bucket['evaluations']),
                ])
                ->values()
                ->all(),
            'adherence' => $this->withRate($counts['adherence'], $counts['evaluations']),
            'by_sector' => $bySector,
            'categories' => $this->distribution($counts['categories']),
            'shifts' => $this->distribution($counts['shifts']),
            'accessories' => $this->distribution($counts['accessories']),
            'technique' => $this->withRate($counts['technique']),
            'indications' => $this->distribution($counts['indications']),
            'actions' => $this->actionDistribution($counts['actions']),
            'records' => $records,
            'mapping' => collect($mapping)->map(fn (?array $source): ?string => $source['label'] ?? null)->all(),
        ];
    }

    private function baseEvaluations(array $formIds, CarbonInterface $from, CarbonInterface $to, ?array $auditDate = null): Builder
    {
        // BI conta Pendente (saved sem confirmed_at) nas avaliações de higiene.
        $query = Evaluation::query()
            ->whereIn('form_id', $formIds)
            ->where('status', 'saved');

        if (($auditDate['type'] ?? null) === 'field') {
            $fromDate = CarbonImmutable::instance($from)->setTimezone('America/Sao_Paulo')->toDateString();
            $toDate = CarbonImmutable::instance($to)->setTimezone('America/Sao_Paulo')->toDateString();
            $dateSql = EvaluationPeriod::auditValueSql();

            return $query->whereExists(fn ($subquery) => $subquery
                ->selectRaw('1')
                ->from('evaluation_identification_values')
                ->whereColumn('evaluation_identification_values.evaluation_id', 'evaluations.id')
                ->where('evaluation_identification_values.field_id', $auditDate['id'])
                ->whereRaw("{$dateSql} >= ? AND {$dateSql} <= ?", [$fromDate, $toDate]));
        }

        return $query->whereBetween('created_at', [$from, $to]);
    }

    private function resolveSource($fields, $questions, array $aliases, array $usedSources): ?array
    {
        $matches = fn (string $text): bool => collect($aliases)->contains(
            fn (string $alias): bool => str_contains($this->normalize($text), $this->normalize($alias)),
        );

        $field = $fields->first(fn (FormIdentificationField $item): bool => ! isset($usedSources['field:'.$item->id]) && $matches($item->key.' '.$item->label));
        if ($field) {
            return ['type' => 'field', 'id' => (int) $field->id, 'label' => $field->label, 'options' => $field->options ?? []];
        }

        $question = $questions->first(fn (Question $item): bool => ! isset($usedSources['answer:'.$item->id]) && $matches($item->text));
        if ($question) {
            return ['type' => 'answer', 'id' => (int) $question->id, 'label' => $question->text, 'options' => []];
        }

        return null;
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', Str::ascii(mb_strtolower($value))) ?? '');
    }

    private function valuesFor(Evaluation $evaluation, ?array $source): array
    {
        if ($source === null) {
            return [];
        }

        if ($source['type'] === 'answer') {
            $value = $evaluation->answers->firstWhere('question_id', $source['id'])?->value;
            $decoded = is_string($value) ? json_decode($value, true) : null;

            return $this->cleanValues(is_array($decoded) ? $decoded : [$value]);
        }

        $row = $evaluation->identificationValues->firstWhere('field_id', $source['id']);
        $value = $row?->value;
        foreach ($source['options'] as $option) {
            if (is_array($option) && (string) ($option['value'] ?? '') === (string) $value) {
                $value = $option['label'] ?? $value;
                break;
            }
        }

        return $this->cleanValues([$value]);
    }

    private function cleanValues(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (mixed $value): string => trim(is_scalar($value) ? (string) $value : ''),
            $values,
        ), fn (string $value): bool => $value !== '')));
    }

    private function classify(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        $value = $this->normalize(implode(' ', $values));
        if (preg_match('/^(?:n\/?a|na|não se aplica|nao se aplica|não aplicável|nao aplicavel)$/u', $value) === 1) {
            return 'na';
        }
        if (str_contains($value, 'não') || str_contains($value, 'nao') || preg_match('/^(?:no|incorreta|inadequada)$/u', $value) === 1) {
            return 'no';
        }
        if (str_contains($value, 'sim') || str_contains($value, 'yes') || str_contains($value, 'houve higienizacao') || str_contains($value, 'correta')) {
            return 'yes';
        }

        return null;
    }

    private function adherenceFromAction(array $values): ?string
    {
        return match ($this->normalize(implode(' ', $values))) {
            'alcool gel/espuma', 'agua e sabao' => 'yes',
            'nao higienizou', 'nao higienizou, mas estava com luvas' => 'no',
            default => null,
        };
    }

    private function addCounts(array &$counts, array $values): void
    {
        foreach ($values as $value) {
            $counts[$value] = ($counts[$value] ?? 0) + 1;
        }
    }

    /**
     * @param  array{yes: int, no: int, na: int}  $tally
     * @return array{yes: int, no: int, na: int, rate: float|null}
     */
    private function withRate(array $tally, ?int $evaluations = null): array
    {
        // Adesão (com $evaluations): yes / avaliações, como no BI.
        // Técnica e demais: yes / (yes+no).
        if ($evaluations !== null) {
            return [
                ...$tally,
                'rate' => $evaluations > 0 ? round($tally['yes'] * 100 / $evaluations, 1) : null,
            ];
        }

        $base = $tally['yes'] + $tally['no'];

        return [
            ...$tally,
            'rate' => $base > 0 ? round($tally['yes'] * 100 / $base, 1) : null,
        ];
    }

    private function distribution(array $counts): array
    {
        $rows = [];
        foreach ($counts as $label => $count) {
            $rows[] = ['label' => $label, 'count' => $count];
        }
        usort($rows, fn (array $left, array $right): int => $right['count'] <=> $left['count'] ?: strnatcasecmp($left['label'], $right['label']));

        return $rows;
    }

    private function actionDistribution(array $actions): array
    {
        $rows = [];
        foreach ($actions as $label => $action) {
            $rows[] = [
                'label' => $label,
                'count' => $action['count'],
                'indications' => $this->distribution($action['indications']),
            ];
        }
        usort($rows, fn (array $left, array $right): int => $right['count'] <=> $left['count'] ?: strnatcasecmp($left['label'], $right['label']));

        return $rows;
    }

    private function auditDate(Evaluation $evaluation, ?array $source): CarbonImmutable
    {
        $raw = $this->valuesFor($evaluation, $source)[0] ?? null;
        if ($raw !== null) {
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y-m-d H:i:s', 'd/m/Y H:i'] as $format) {
                try {
                    $date = CarbonImmutable::createFromFormat($format, $raw);
                    if ($date !== false) {
                        return $date;
                    }
                } catch (Throwable) {
                    // Try the next known date format.
                }
            }
        }

        return $evaluation->created_at ? CarbonImmutable::instance($evaluation->created_at) : CarbonImmutable::now();
    }

    private function records(array $formIds, CarbonInterface $from, CarbonInterface $to, array $sectorIds, array $questionIds, array $fieldIds, array $mapping): array
    {
        return $this->baseEvaluations($formIds, $from, $to, $mapping['audit_date'])
            ->when($sectorIds !== [], fn (Builder $builder) => $builder->whereIn('sector_id', $sectorIds))
            ->with([
                'sector:id,name',
                'author:id,name',
                'answers' => fn ($builder) => $builder->whereIn('question_id', $questionIds),
                'identificationValues' => fn ($builder) => $builder->whereIn('field_id', $fieldIds)->with('field:id,key,label,options'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(function (Evaluation $evaluation) use ($mapping): array {
                $date = $this->auditDate($evaluation, $mapping['audit_date']);

                return [
                    'id' => (int) $evaluation->id,
                    'date' => $date->toIso8601String(),
                    'sector' => (string) ($evaluation->sector?->name ?? ''),
                    'category' => implode(', ', $this->valuesFor($evaluation, $mapping['category'])),
                    'indication' => implode(', ', $this->valuesFor($evaluation, $mapping['indication'])),
                    'shift' => implode(', ', $this->valuesFor($evaluation, $mapping['shift'])),
                    'author' => (string) ($evaluation->author?->name ?? ''),
                    'action' => implode(', ', $this->valuesFor($evaluation, $mapping['action'])),
                    'observation' => implode(', ', $this->valuesFor($evaluation, $mapping['observation'])),
                ];
            })
            ->all();
    }
}
