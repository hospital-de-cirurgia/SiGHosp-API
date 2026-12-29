<?php

namespace Modules\Dashboards\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\Question;
use Modules\Formularios\Models\QuestionOption;

/**
 * Consultas de conformidade compartilhadas pelas abas: metas (grupos de perguntas)
 * e contagens Conforme / Não conforme / N/A.
 *
 * O total geral (KPI da aba Geral) soma **todas** as respostas dos formulários nativos
 * (vínculo sem `goal`), inclusive risco e itens fora de Meta — alinhado ao BI NSP.
 * O padrão `/^meta\b/i` vale só para o desdobramento por meta.
 */
final class Conformity
{
    public static function isRiskGroup(string $short): bool
    {
        return preg_match('/^(?:risco|gerenciamento\s+de\s+riscos?)\b/iu', $short) === 1;
    }

    private const CHOICE_TYPES = ['select', 'radio'];

    /**
     * Perguntas que no formulário ficam em outro bloco (ex.: portão de risco), mas no BI
     * institucional entram na meta indicada. Espelha o legado (grupo Meta 3 = 3.1–3.8).
     *
     * @var array<int, string>
     */
    private const SCORE_AS = [
        241 => 'Meta 3', // 3.4 alergia — placa
        242 => 'Meta 3', // 3.5 alergia — pulseira
        243 => 'Meta 3', // 3.6 alergia — PEP
    ];

    /**
     * Metas dos formulários do dashboard, unidas pela chave ("meta 1") e em ordem natural.
     * Um vínculo com `goal` faz as perguntas de conformidade daquele formulário contarem
     * como essa meta (ex.: "Meta 5 - Higiene das Mãos" vindo da auditoria do SCIH).
     * Só entram perguntas que tenham ao menos uma opção classificada (SIM/NÃO/N/A ou
     * rótulos equivalentes da higiene) — categoria profissional e indicação ficam de fora.
     * Metas satélite (`in_overall=false`) aparecem na listagem mas não somam no total geral.
     *
     * @param  array<int, array{form_id: int, goal: string|null}>  $sources
     * @return array{0: array<string, array{key: string, short: string, name: string, questions: int, in_overall: bool}>, 1: array<int, string>, 2: array<int, string>}
     */
    public static function goals(array $sources, string $pattern, bool $includeRisks = false): array
    {
        $mapped = [];
        foreach ($sources as $source) {
            if ($source['goal']) {
                $mapped[$source['form_id']] = $source['goal'];
            }
        }

        $questions = Question::withTrashed()
            ->whereIn('form_id', array_column($sources, 'form_id'))
            ->whereIn('input_type', self::CHOICE_TYPES)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'form_id', 'group_name', 'group_name_slim', 'generates_indicator']);

        $legacyScorable = self::scorableQuestionIds($questions->whereNull('generates_indicator')->pluck('id')->all());

        $goals = [];
        $groupOf = [];
        $additionalRiskOf = [];
        foreach ($questions as $question) {
            $scorable = $question->generates_indicator ?? isset($legacyScorable[(int) $question->id]);
            if (! $scorable) {
                continue;
            }
            $label = $mapped[(int) $question->form_id] ?? null;
            $scoreAs = self::SCORE_AS[(int) $question->id] ?? null;
            if ($scoreAs !== null) {
                if ($includeRisks && $label === null) {
                    $riskShort = self::tidy((string) ($question->group_name_slim ?: $question->group_name));
                    if (self::isRiskGroup($riskShort)) {
                        $riskKey = mb_strtolower($riskShort);
                        $riskName = self::tidy((string) ($question->group_name ?: $riskShort));
                        $additionalRiskOf[$question->id] = $riskKey;
                        $goals[$riskKey] ??= ['key' => $riskKey, 'short' => $riskShort, 'name' => $riskName, 'questions' => 0, 'in_overall' => true];
                        $goals[$riskKey]['questions']++;
                    }
                }
                // Mantém o bloco de risco no formulário; no painel conta como a meta do BI.
                $short = self::tidy($scoreAs);
                $name = $short;
                $label = null;
            } else {
                $name = self::tidy((string) ($label ?? ($question->group_name ?: $question->group_name_slim)));
                $short = self::tidy((string) ($label ? preg_split('/\s+-\s+/u', $label)[0] : ($question->group_name_slim ?: $question->group_name)));
            }
            if ($short === '' || (@preg_match($pattern, $short) !== 1 && ! ($includeRisks && self::isRiskGroup($short)))) {
                continue;
            }
            $key = mb_strtolower($short);
            $groupOf[$question->id] = $key;
            $goals[$key] ??= ['key' => $key, 'short' => $short, 'name' => $name, 'questions' => 0, 'in_overall' => false];
            // Se a meta nasceu só pelo SCORE_AS, troca o nome curto pelo título completo da pergunta nativa.
            if ($scoreAs === null && $goals[$key]['name'] === $short && $name !== $short) {
                $goals[$key]['name'] = $name;
            }
            $goals[$key]['questions']++;
            // Basta uma pergunta "nativa" (formulário sem goal no vínculo) para a meta entrar no total.
            if ($label === null) {
                $goals[$key]['in_overall'] = true;
            }
        }

        uksort($goals, 'strnatcasecmp');

        return [$goals, $groupOf, $additionalRiskOf];
    }

    /**
     * Tira metas que batem com o padrão (ex.: Meta 4 na aba Alas) e devolve as perguntas excluídas.
     *
     * @param  array<string, array{key: string, short: string, name: string, questions: int, in_overall: bool}>  $goals
     * @param  array<int, string>  $groupOf
     * @return array{0: array<string, array{key: string, short: string, name: string, questions: int, in_overall: bool}>, 1: array<int, string>, 2: array<int, int>}
     */
    public static function dropGoals(array $goals, array $groupOf, mixed $pattern): array
    {
        $pattern = is_string($pattern) ? trim($pattern) : '';
        if ($pattern === '') {
            return [$goals, $groupOf, []];
        }

        $excluded = [];
        foreach ($groupOf as $questionId => $key) {
            $short = (string) ($goals[$key]['short'] ?? $key);
            if (@preg_match($pattern, $short) === 1 || @preg_match($pattern, (string) $key) === 1) {
                $excluded[] = (int) $questionId;
                unset($groupOf[$questionId]);
            }
        }

        foreach (array_keys($goals) as $key) {
            $short = (string) ($goals[$key]['short'] ?? $key);
            if (@preg_match($pattern, $short) === 1 || @preg_match($pattern, (string) $key) === 1) {
                unset($goals[$key]);
            }
        }

        return [$goals, $groupOf, $excluded];
    }

    /**
     * Perguntas que têm pelo menos uma opção com rótulo de conformidade conhecido.
     *
     * @param  array<int, int>  $questionIds
     * @return array<int, true>
     */
    private static function scorableQuestionIds(array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }

        $tones = array_fill_keys(array_map(fn (string $label) => mb_strtoupper(trim($label)), AnswerTone::all()), true);
        $scorable = [];
        QuestionOption::query()
            ->whereIn('question_id', $questionIds)
            ->get(['question_id', 'label'])
            ->each(function ($option) use (&$scorable, $tones) {
                $label = mb_strtoupper(trim((string) $option->label));
                if ($label !== '' && isset($tones[$label])) {
                    $scorable[(int) $option->question_id] = true;
                }
            });

        return $scorable;
    }

    /**
     * IDs dos formulários cujas metas entram no total geral (vínculo sem `goal` explícito).
     *
     * @param  array<int, array{form_id: int, goal: string|null}>  $sources
     * @return array<int, int>
     */
    public static function overallFormIds(array $sources): array
    {
        return array_values(array_map(
            fn (array $source) => $source['form_id'],
            array_filter($sources, fn (array $source) => $source['goal'] === null),
        ));
    }

    /**
     * @param  array<int, int>  $formIds
     */
    public static function evaluations(array $formIds, CarbonInterface $from, CarbonInterface $to): Builder
    {
        // Higiene (form 18 / data auditoria): só lançadas (saved), sem exigir confirmed_at.
        // Demais checklists do painel continuam exigindo confirmação.
        $launchedOnlyFormIds = array_values(array_unique(array_merge(
            [18],
            array_map('intval', array_keys(EvaluationPeriod::auditFieldIds($formIds))),
        )));
        $launchedOnlyFormIds = array_values(array_intersect(
            array_map('intval', $formIds),
            $launchedOnlyFormIds,
        ));
        $confirmedFormIds = array_values(array_diff(array_map('intval', $formIds), $launchedOnlyFormIds));

        $query = DB::table('evaluations')
            ->whereIn('evaluations.form_id', $formIds)
            ->where('evaluations.status', 'saved')
            ->whereNull('evaluations.deleted_at')
            ->where(function ($builder) use ($launchedOnlyFormIds, $confirmedFormIds): void {
                if ($confirmedFormIds !== []) {
                    $builder->where(function ($confirmed) use ($confirmedFormIds): void {
                        $confirmed->whereIn('evaluations.form_id', $confirmedFormIds)
                            ->whereNotNull('evaluations.confirmed_at');
                    });
                }
                if ($launchedOnlyFormIds !== []) {
                    $method = $confirmedFormIds !== [] ? 'orWhereIn' : 'whereIn';
                    $builder->{$method}('evaluations.form_id', $launchedOnlyFormIds);
                }
            });

        return EvaluationPeriod::constrain($query, $formIds, $from, $to);
    }

    /**
     * Respostas das perguntas informadas já com `yes`, `no` e `na` somados; o chamador agrupa.
     *
     * @param  array<int, int>  $formIds
     * @param  array<int, int>  $questionIds
     * @param  array<int, string>  $columns  colunas extras (devem estar no groupBy)
     */
    public static function answers(array $formIds, array $questionIds, CarbonInterface $from, CarbonInterface $to, array $columns): Builder
    {
        return self::answerRollup($formIds, $from, $to, $columns)
            ->whereIn('answers.question_id', $questionIds);
    }

    /**
     * Todas as respostas dos formulários (sem filtro de pergunta), com `yes`/`no`/`na`.
     * Usado no total geral do BI (forms nativos 1+28, inclusive risco e fora de Meta).
     *
     * @param  array<int, int>  $formIds
     * @param  array<int, string>  $columns  colunas extras (devem estar no groupBy)
     * @param  array<int, int>|null  $sectorIds  null = todos os setores
     */
    public static function answerRollup(array $formIds, CarbonInterface $from, CarbonInterface $to, array $columns = [], ?array $sectorIds = null): Builder
    {
        $query = self::classifiedAnswers(self::evaluations($formIds, $from, $to), $columns, $formIds);

        if ($sectorIds !== null) {
            $query->whereIn('evaluations.sector_id', $sectorIds);
        }

        return $query;
    }

    /**
     * Summary of the saved record, including records not yet confirmed for dashboards.
     *
     * @return array{yes: int, no: int, na: int, rate: float|null}|null
     */
    public static function forEvaluation(Evaluation $evaluation): ?array
    {
        if ($evaluation->status !== 'saved') {
            return null;
        }

        $questions = Question::query()->where('form_id', $evaluation->form_id)
            ->get(['id', 'generates_indicator']);
        $legacy = self::scorableQuestionIds($questions->whereNull('generates_indicator')->pluck('id')->all());
        if (! $questions->contains(fn (Question $question): bool => $question->generates_indicator === true) && $legacy === []) {
            return null;
        }

        $row = self::classifiedAnswers(
            DB::table('evaluations')->where('evaluations.id', $evaluation->id)->whereNull('evaluations.deleted_at'),
            [],
            [(int) $evaluation->form_id],
        )->first();

        return self::withRate([
            'yes' => (int) ($row->yes ?? 0),
            'no' => (int) ($row->no ?? 0),
            'na' => (int) ($row->na ?? 0),
        ]);
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, int>  $formIds
     */
    private static function classifiedAnswers(Builder $evaluations, array $columns = [], array $formIds = []): Builder
    {
        $tone = self::indicatorToneCaseSql($formIds);
        $yes = AnswerTone::countSql('yes', $tone);
        $no = AnswerTone::countSql('no', $tone);
        $na = AnswerTone::countSql('na', $tone);

        $select = $columns === []
            ? "{$yes} AS yes, {$no} AS no, {$na} AS na"
            : implode(', ', $columns).", {$yes} AS yes, {$no} AS no, {$na} AS na";

        return $evaluations
            ->join('answers', 'answers.evaluation_id', '=', 'evaluations.id')
            ->selectRaw($select);
    }

    /**
     * Resolve o tom apenas pelas colunas de `answers` (mantendo o índice de cobertura
     * `answers_eval_question_tone` quando nenhum formulário do escopo tem `generates_indicator = TRUE`).
     *
     * @param  array<int, int>  $formIds
     */
    private static function indicatorToneCaseSql(array $formIds): string
    {
        $disabledQuery = DB::table('questions')->where('generates_indicator', false);
        $optionsQuery = DB::table('question_options as qo')
            ->join('questions as q', 'q.id', '=', 'qo.question_id')
            ->where('q.generates_indicator', true)
            ->whereNotNull('qo.indicator_tone')
            ->orderBy('qo.id');

        if ($formIds !== []) {
            $disabledQuery->whereIn('form_id', $formIds);
            $optionsQuery->whereIn('q.form_id', $formIds);
        }

        $disabledIds = $disabledQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
        $enabledIdsQuery = DB::table('questions')->where('generates_indicator', true);
        if ($formIds !== []) {
            $enabledIdsQuery->whereIn('form_id', $formIds);
        }
        $enabledIds = $enabledIdsQuery->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($disabledIds === [] && $enabledIds === []) {
            return 'answers.tone';
        }

        $whens = [];
        $pdo = DB::connection()->getPdo();
        if ($enabledIds !== []) {
            $options = $optionsQuery->get(['qo.question_id', 'qo.label', 'qo.indicator_tone']);
            $seen = [];
            foreach ($options as $option) {
                $label = trim((string) $option->label);
                $dedupeKey = $option->question_id."\0".$label;
                if (isset($seen[$dedupeKey])) {
                    continue;
                }
                $seen[$dedupeKey] = true;
                $qid = (int) $option->question_id;
                $whens[] = 'WHEN answers.question_id = '.$qid
                    .' AND TRIM(answers.value) = '.$pdo->quote($label)
                    .' THEN '.$pdo->quote((string) $option->indicator_tone);
            }
            $excluded = array_merge($disabledIds, $enabledIds);
        } else {
            $excluded = $disabledIds;
        }

        $parts = ['CASE'];
        if ($whens !== []) {
            $parts[] = implode(' ', $whens);
        }
        if ($excluded !== []) {
            $parts[] = 'WHEN answers.question_id IN ('.implode(',', array_unique($excluded)).') THEN NULL';
        }
        $parts[] = 'ELSE answers.tone END';

        return implode(' ', $parts);
    }

    /**
     * Totais de conformidade no período (todas as respostas dos formulários).
     *
     * @param  array<int, int>  $formIds
     * @param  array<int, int>|null  $sectorIds
     * @return array{yes: int, no: int, na: int, rate: float|null}
     */
    public static function totals(array $formIds, CarbonInterface $from, CarbonInterface $to, ?array $sectorIds = null): array
    {
        if ($formIds === [] || ($sectorIds !== null && $sectorIds === [])) {
            return self::withRate(self::EMPTY);
        }

        $row = self::answerRollup($formIds, $from, $to, [], $sectorIds)->first();

        return self::withRate([
            'yes' => (int) ($row->yes ?? 0),
            'no' => (int) ($row->no ?? 0),
            'na' => (int) ($row->na ?? 0),
        ]);
    }

    /**
     * Taxa padrão: conforme ÷ (conforme + não conforme).
     * Com `$evaluations`, usa o critério do BI de adesão à higiene: conforme ÷ avaliações
     * (`[hig] / [Avaliacoes Higiene Maos]`), incluindo fichas sem resposta classificada.
     *
     * @param  array{yes: int, no: int, na: int}  $cell
     * @return array{yes: int, no: int, na: int, rate: float|null}
     */
    public static function withRate(array $cell, ?int $evaluations = null): array
    {
        $rate = $evaluations !== null
            ? ($evaluations > 0 ? round($cell['yes'] * 100 / $evaluations, 1) : null)
            : AnswerTone::rate($cell['yes'], $cell['no']);

        return [...$cell, 'rate' => $rate];
    }

    /** Meta 5 / higiene: denominador = nº de avaliações (DAX do BI), não yes+no. */
    public static function usesEvaluationDenominator(array $goal): bool
    {
        $label = trim(($goal['short'] ?? '').' '.($goal['name'] ?? ''));

        return preg_match('/^meta\s*5\b/iu', $label) === 1
            || preg_match('/higiene\s+das\s+m[aã]os/iu', $label) === 1;
    }

    /**
     * @return array{yes: int, no: int, na: int}
     */
    public static function add(array $carry, object|array $row): array
    {
        $row = (array) $row;

        return [
            'yes' => $carry['yes'] + (int) $row['yes'],
            'no' => $carry['no'] + (int) $row['no'],
            'na' => $carry['na'] + (int) $row['na'],
        ];
    }

    public const EMPTY = ['yes' => 0, 'no' => 0, 'na' => 0];

    private static function tidy(string $label): string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $label));

        return (string) preg_replace('/^META\b/u', 'Meta', $label);
    }
}
