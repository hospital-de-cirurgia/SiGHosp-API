<?php

namespace Modules\Dashboards\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Formularios\Models\FormIdentificationField;

/**
 * Período das avaliações nos dashboards.
 *
 * Formulários com campo "data auditoria" (ex.: higiene form 18) usam essa data,
 * alinhado ao BI (`data_auditoria`). Os demais continuam em `created_at`.
 */
final class EvaluationPeriod
{
    private const LOCAL_TZ = 'America/Sao_Paulo';

    private const AUDIT_ALIASES = ['data auditoria', 'dt auditoria'];

    /**
     * @param  array<int, int>  $formIds
     * @return array<int, int> form_id => field_id
     */
    public static function auditFieldIds(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }

        $fields = FormIdentificationField::query()
            ->whereIn('form_id', $formIds)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'form_id', 'key', 'label']);

        $map = [];
        foreach ($fields as $field) {
            $formId = (int) $field->form_id;
            if (isset($map[$formId])) {
                continue;
            }
            $haystack = self::normalize($field->key.' '.$field->label);
            foreach (self::AUDIT_ALIASES as $alias) {
                if (str_contains($haystack, self::normalize($alias))) {
                    $map[$formId] = (int) $field->id;
                    break;
                }
            }
        }

        return $map;
    }

    /** Expressão SQL da data de referência (Y-m-d) de uma avaliação. */
    public static function dateSql(array $auditFieldIds, string $evaluationIdColumn = 'evaluations.id'): string
    {
        $created = "DATE(CONVERT_TZ(evaluations.created_at, '+00:00', '-03:00'))";
        if ($auditFieldIds === []) {
            return $created;
        }

        $ids = implode(',', array_map('intval', array_values($auditFieldIds)));
        $value = "(SELECT eiv.value FROM evaluation_identification_values eiv WHERE eiv.evaluation_id = {$evaluationIdColumn} AND eiv.field_id IN ({$ids}) ORDER BY eiv.id LIMIT 1)";

        return 'COALESCE('
            ."STR_TO_DATE({$value}, '%d/%m/%Y'), "
            ."STR_TO_DATE({$value}, '%Y-%m-%d'), "
            .$created
            .')';
    }

    /**
     * Restringe avaliações ao período: audit date quando o form tem o campo; senão created_at.
     *
     * @param  array<int, int>  $formIds
     */
    public static function constrain(QueryBuilder $query, array $formIds, CarbonInterface $from, CarbonInterface $to): QueryBuilder
    {
        $auditFields = self::auditFieldIds($formIds);
        $fromDate = CarbonImmutable::instance($from)->setTimezone(self::LOCAL_TZ)->toDateString();
        $toDate = CarbonImmutable::instance($to)->setTimezone(self::LOCAL_TZ)->toDateString();
        $dateSql = self::auditValueSql();

        if ($auditFields === []) {
            return $query->whereBetween('evaluations.created_at', [$from, $to]);
        }

        $withAudit = array_keys($auditFields);
        $withoutAudit = array_values(array_diff($formIds, $withAudit));

        return $query->where(function (QueryBuilder $outer) use ($withoutAudit, $withAudit, $auditFields, $from, $to, $fromDate, $toDate, $dateSql): void {
            if ($withoutAudit !== []) {
                $outer->orWhere(function (QueryBuilder $inner) use ($withoutAudit, $from, $to): void {
                    $inner->whereIn('evaluations.form_id', $withoutAudit)
                        ->whereBetween('evaluations.created_at', [$from, $to]);
                });
            }

            foreach ($withAudit as $formId) {
                $fieldId = $auditFields[$formId];
                $outer->orWhere(function (QueryBuilder $inner) use ($formId, $fieldId, $fromDate, $toDate, $dateSql): void {
                    $inner->where('evaluations.form_id', $formId)
                        ->whereExists(function ($sub) use ($fieldId, $fromDate, $toDate, $dateSql): void {
                            $sub->selectRaw('1')
                                ->from('evaluation_identification_values')
                                ->whereColumn('evaluation_identification_values.evaluation_id', 'evaluations.id')
                                ->where('evaluation_identification_values.field_id', $fieldId)
                                ->whereRaw("{$dateSql} >= ? AND {$dateSql} <= ?", [$fromDate, $toDate]);
                        });
                });
            }
        });
    }

    public static function auditValueSql(string $alias = 'evaluation_identification_values.value'): string
    {
        return "COALESCE(STR_TO_DATE({$alias}, '%d/%m/%Y'), STR_TO_DATE({$alias}, '%Y-%m-%d'))";
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return preg_replace('/[^a-z0-9]+/', ' ', $ascii === false || $ascii === '' ? $text : $ascii) ?? $text;
    }
}
