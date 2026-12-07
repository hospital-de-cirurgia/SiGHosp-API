<?php

namespace Modules\Dashboards\Support;

/**
 * Regras visuais compartilhadas pelos relatórios PDF — mesmas cores, limites e rótulos do app.
 */
final class ReportStyle
{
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

    /**
     * @param  array{short: string, name: string}  $goal
     * @return array{0: ?string, 1: array{min: float, excellence?: float}|null, 2: array{bar: string, text: string, ink: string}}
     */
    public static function goalMeta(array $goal): array
    {
        $number = self::goalNumber($goal['short'], $goal['name']);
        $target = $number !== null ? (self::GOAL_TARGETS[$number] ?? null) : null;
        $color = $number !== null ? (self::GOAL_COLORS[$number] ?? self::FALLBACK_COLOR) : self::FALLBACK_COLOR;

        return [$number, $target, $color];
    }

    public static function goalNumber(string $short, string $name): ?string
    {
        foreach ([$short, $name] as $label) {
            if (preg_match('/meta\s*(\d+(?:\.\d+)?)/iu', $label, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /** "Meta 1 - Identificação do Paciente" → "Identificação do Paciente" */
    public static function goalTitle(string $name): string
    {
        $parts = preg_split('/\s+-\s+/u', $name, 2);

        return $parts !== false && count($parts) > 1 ? $parts[1] : $name;
    }

    /**
     * @param  array{min: float, excellence?: float}|null  $target
     */
    public static function standing(?float $rate, ?array $target): ?string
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

    public static function standingLabel(?string $standing): ?string
    {
        return match ($standing) {
            'excellence' => 'Excelência',
            'minimum' => 'Mínima',
            'met' => 'Na meta',
            'below' => 'Abaixo',
            default => null,
        };
    }

    /** Status + limite relevante, como `goalFlagLabel` no app ("Na meta · ≥ 95%"). */
    public static function flagLabel(?string $standing, ?array $target): ?string
    {
        if ($standing === null || $target === null) {
            return null;
        }
        $line = $standing === 'excellence' && isset($target['excellence']) ? $target['excellence'] : $target['min'];

        return self::standingLabel($standing).' · ≥ '.$line.'%';
    }

    /**
     * @param  array{min: float, excellence?: float}|null  $target
     */
    public static function targetLabel(?array $target): ?string
    {
        if ($target === null) {
            return null;
        }
        if (isset($target['excellence'])) {
            return 'mín. '.$target['min'].'% · excel. '.$target['excellence'].'%';
        }

        return '≥ '.$target['min'].'%';
    }

    public static function rate(?float $rate): string
    {
        if ($rate === null) {
            return '—';
        }

        return number_format($rate, 1, ',', '.').'%';
    }

    public static function count(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    /** Mistura a cor com branco: Dompdf não aplica `opacity` de forma confiável. */
    public static function tint(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, '#');
        $out = '#';
        foreach ([0, 2, 4] as $offset) {
            $channel = hexdec(substr($hex, $offset, 2));
            $out .= sprintf('%02x', (int) round($channel * $alpha + 255 * (1 - $alpha)));
        }

        return $out;
    }

    public static function slug(string $name, string $fallback = 'relatorio'): string
    {
        $slug = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $fallback;
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : $fallback;
    }

    /** Logo e fundo do header compartilhado (`partials.report-header`). */
    public static function headerAssets(): array
    {
        return [
            'logo' => self::pngDataUri('logo-cirurgia-branco.png'),
            'header_bg' => self::pngDataUri('header-bg.png'),
        ];
    }

    private static function pngDataUri(string $file): ?string
    {
        $png = @file_get_contents(dirname(__DIR__).'/resources/pdf/'.$file);

        return $png === false ? null : 'data:image/png;base64,'.base64_encode($png);
    }
}
