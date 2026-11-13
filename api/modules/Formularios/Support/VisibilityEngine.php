<?php

namespace Modules\Formularios\Support;

use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\FormVisibilityRule;

/**
 * Decide quais perguntas do formulário ficam visíveis no contexto da avaliação.
 * Mesma regra no app e na API: pergunta oculta não é exigida.
 */
final class VisibilityEngine
{
    /**
     * @param  array{sector_id?: int|null, sector_name?: string|null}  $context
     * @return list<int>
     */
    public static function visibleQuestionIds(Form $form, array $context): array
    {
        $all = $form->relationLoaded('questions')
            ? $form->questions->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $form->questions()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($all === []) {
            return [];
        }

        $rules = $form->relationLoaded('visibilityRules')
            ? $form->visibilityRules
            : $form->visibilityRules()->with('questions:id')->get();

        $matching = $rules
            ->filter(fn (FormVisibilityRule $rule) => $rule->active && self::matches($rule, $context))
            ->sortBy('position')
            ->values();

        if ($matching->isEmpty()) {
            return array_values($all);
        }

        $visible = array_fill_keys($all, true);

        $showOnly = $matching->first(fn (FormVisibilityRule $rule) => $rule->effect === 'show_only');
        if ($showOnly) {
            $keep = array_fill_keys($showOnly->questionIds(), true);
            foreach (array_keys($visible) as $id) {
                if (! isset($keep[$id])) {
                    unset($visible[$id]);
                }
            }
        }

        foreach ($matching as $rule) {
            if ($rule->effect !== 'hide') {
                continue;
            }
            foreach ($rule->questionIds() as $id) {
                unset($visible[$id]);
            }
        }

        return array_map('intval', array_keys($visible));
    }

    /**
     * @param  array{sector_id?: int|null, sector_name?: string|null}  $context
     */
    public static function matches(FormVisibilityRule $rule, array $context): bool
    {
        $value = is_array($rule->match_value) ? $rule->match_value : [];

        return match ($rule->match_type) {
            'sector_in' => self::matchesSectorIn($value, $context['sector_id'] ?? null),
            'sector_pattern' => self::matchesSectorPattern($value, $context['sector_name'] ?? null),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function matchesSectorIn(array $value, mixed $sectorId): bool
    {
        if ($sectorId === null || $sectorId === '') {
            return false;
        }

        $ids = array_values(array_filter(array_map('intval', (array) ($value['sector_ids'] ?? [])), fn ($id) => $id > 0));

        return $ids !== [] && in_array((int) $sectorId, $ids, true);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function matchesSectorPattern(array $value, mixed $sectorName): bool
    {
        $pattern = trim((string) ($value['pattern'] ?? ''));
        $name = trim((string) $sectorName);

        return $pattern !== '' && $name !== '' && @preg_match($pattern, $name) === 1;
    }
}
