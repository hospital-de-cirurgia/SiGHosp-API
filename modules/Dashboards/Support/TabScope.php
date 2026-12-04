<?php

namespace Modules\Dashboards\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;

/**
 * Recorte de formulários/setores de uma aba `sector_history`:
 * - `form_id` / `form_ids` opcional restringe aos formulários (ex. Urgência = 28 + higiene 18);
 * - `sector_pattern` opcional filtra setores (ex. Alas, CCG/CC, Urgência Ortopédica).
 */
final class TabScope
{
    /**
     * @return array{
     *   sources: array<int, array{form_id: int, goal: string|null}>,
     *   formIds: array<int, int>,
     *   overallFormIds: array<int, int>
     * }
     */
    public static function forms(Dashboard $dashboard, DashboardTab $tab): array
    {
        $sources = $dashboard->sources();
        $formIds = $dashboard->formIds();
        $overallFormIds = Conformity::overallFormIds($sources) ?: $formIds;

        $onlyIds = self::configuredFormIds($tab);
        if ($onlyIds === []) {
            return compact('sources', 'formIds', 'overallFormIds');
        }

        $byId = [];
        foreach ($sources as $source) {
            $byId[$source['form_id']] = $source;
        }
        foreach ($dashboard->forms as $form) {
            $byId[(int) $form->id] ??= [
                'form_id' => (int) $form->id,
                'goal' => $form->pivot->goal !== null && $form->pivot->goal !== '' ? (string) $form->pivot->goal : null,
            ];
        }

        $scoped = [];
        foreach ($onlyIds as $id) {
            $scoped[] = $byId[$id] ?? ['form_id' => $id, 'goal' => null];
        }

        $overall = Conformity::overallFormIds($scoped);

        return [
            'sources' => $scoped,
            'formIds' => $onlyIds,
            'overallFormIds' => $overall !== [] ? $overall : $onlyIds,
        ];
    }

    /**
     * @return array<int, int>
     */
    private static function configuredFormIds(DashboardTab $tab): array
    {
        $ids = $tab->option('form_ids');
        if (is_array($ids) && $ids !== []) {
            return array_values(array_unique(array_map('intval', $ids)));
        }

        $one = $tab->option('form_id');
        if ($one !== null && $one !== '') {
            return [(int) $one];
        }

        return [];
    }

    /**
     * @param  array<int, int>  $formIds
     * @return Collection<int, string>
     */
    public static function sectors(Dashboard $dashboard, DashboardTab $tab, array $formIds = []): Collection
    {
        $pattern = $tab->option('sector_pattern');
        $pattern = is_string($pattern) && trim($pattern) !== '' ? $pattern : null;

        // Com padrão (Alas, CCG/CC): casa pelo nome em toda a tabela — inclui setores
        // fora do form_sector (ex. SRPA-CCG). Duplicatas só de acentuação ficam 1.
        if ($pattern !== null) {
            $matched = Sector::query()
                ->get(['id', 'name'])
                ->filter(fn ($row) => @preg_match($pattern, (string) $row->name) === 1);

            $best = [];
            foreach ($matched as $row) {
                $key = self::normalizeName((string) $row->name);
                if (! isset($best[$key]) || (int) $row->id < (int) $best[$key]->id) {
                    $best[$key] = $row;
                }
            }

            return collect($best)
                ->mapWithKeys(fn ($row) => [(int) $row->id => (string) $row->name])
                ->sort(fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));
        }

        $forms = $formIds !== []
            ? $dashboard->forms->whereIn('id', $formIds)->values()
            : $dashboard->forms;
        if ($forms->isEmpty() && $formIds !== []) {
            $forms = Form::query()->whereIn('id', $formIds)->get();
        }

        $source = collect();
        foreach ($forms as $form) {
            $allowed = $form->allowedSectors()->pluck('sectors.name', 'sectors.id');
            if ($allowed->isEmpty()) {
                $source = Sector::query()->pluck('name', 'id');
                break;
            }
            $source = $source->union($allowed);
        }

        return $source->sort(fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));
    }

    /**
     * Setores do recorte com ao menos uma avaliação no período; os demais só gerariam páginas vazias.
     *
     * @param  Collection<int, string>  $sectors
     * @param  array<int, int>  $formIds
     * @return Collection<int, string>
     */
    public static function withEvaluations(Collection $sectors, array $formIds, CarbonInterface $from, CarbonInterface $to): Collection
    {
        if ($sectors->isEmpty() || $formIds === []) {
            return collect();
        }

        $active = Conformity::evaluations($formIds, $from, $to)
            ->whereIn('evaluations.sector_id', $sectors->keys()->all())
            ->distinct()
            ->pluck('evaluations.sector_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $sectors->only($active);
    }

    private static function normalizeName(string $name): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if ($ascii === false || $ascii === '') {
            $ascii = $name;
        }
        // Windows iconv vira Ú → 'U; remove diacríticos residuais sem abrir espaço no meio da palavra.
        $ascii = str_replace(["'", '`', '^', '"'], '', $ascii);
        $ascii = preg_replace('/[^A-Za-z0-9]+/', ' ', $ascii) ?? $ascii;

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $ascii) ?? $ascii));
    }
}
