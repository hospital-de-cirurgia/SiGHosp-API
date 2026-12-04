<?php

namespace Modules\Dashboards\Support;

/**
 * Classificação de respostas de conformidade. Espelha `optionTone` do app mobile
 * e inclui rótulos da auditoria de higiene das mãos (ação / adornos).
 */
final class AnswerTone
{
    public const YES = [
        'SIM',
        'CONFORME',
        'ADEQUADO',
        // Higiene das mãos — ação
        'ÁLCOOL GEL/ESPUMA',
        'ALCOOL GEL/ESPUMA',
        'ÁGUA E SABÃO',
        'AGUA E SABAO',
        // Higiene das mãos — adornos
        'SEM ADORNOS',
    ];

    public const NO = [
        'NÃO',
        'NAO',
        'NÃO CONFORME',
        'NAO CONFORME',
        'INADEQUADO',
        // Higiene das mãos — ação
        'NÃO HIGIENIZOU',
        'NAO HIGIENIZOU',
        'NÃO HIGIENIZOU, MAS ESTAVA COM LUVAS',
        'NAO HIGIENIZOU, MAS ESTAVA COM LUVAS',
        // Higiene das mãos — adornos
        'ADORNOS (ANÉIS)',
        'ADORNOS (ANEIS)',
        'UNHAS POSTIÇAS OU ALONGADAS',
        'UNHAS POSTICAS OU ALONGADAS',
    ];

    public const NA = ['NÃO SE APLICA', 'NAO SE APLICA', 'N/A', 'NA'];

    /**
     * Todos os rótulos conhecidos (para filtrar perguntas que não medem conformidade).
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        return [...self::YES, ...self::NO, ...self::NA];
    }

    /**
     * yes / no / na, ou null quando o texto não mede conformidade.
     */
    public static function classify(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $label = mb_strtoupper(trim($value));
        static $yes = null;
        static $no = null;
        static $na = null;
        $yes ??= array_fill_keys(self::YES, true);
        $no ??= array_fill_keys(self::NO, true);
        $na ??= array_fill_keys(self::NA, true);

        return match (true) {
            isset($yes[$label]) => 'yes',
            isset($no[$label]) => 'no',
            isset($na[$label]) => 'na',
            default => null,
        };
    }

    /**
     * Soma as respostas classificadas. O tom e a expressão SQL são fornecidos pelo código.
     */
    public static function countSql(string $tone, string $expression = 'answers.tone'): string
    {
        return "SUM(CASE WHEN ({$expression}) = '{$tone}' THEN 1 ELSE 0 END)";
    }

    /**
     * Conforme ÷ (Conforme + Não conforme), em pontos percentuais; null sem base.
     */
    public static function rate(int $yes, int $no): ?float
    {
        $base = $yes + $no;

        return $base > 0 ? round($yes * 100 / $base, 1) : null;
    }
}
