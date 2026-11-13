<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Formularios\Models\Question;

/**
 * Reordena `questions.position` por grupo: Meta 1 → Meta 2 → … → demais.
 * Dentro do grupo mantém a ordem relativa; observações ficam no fim do bloco.
 */
return new class extends Migration
{
    public function up(): void
    {
        $formIds = DB::table('questions')
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('form_id');

        foreach ($formIds as $formId) {
            $this->reorderForm((int) $formId);
        }
    }

    public function down(): void
    {
        // Irreversível: a ordem anterior estava inconsistente.
    }

    private function reorderForm(int $formId): void
    {
        $questions = DB::table('questions')
            ->where('form_id', $formId)
            ->whereNull('deleted_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'text', 'group_name', 'group_name_slim', 'input_type', 'position']);

        if ($questions->isEmpty()) {
            return;
        }

        $groups = [];
        foreach ($questions as $question) {
            $label = $this->groupLabel($question->group_name_slim, $question->group_name);
            $groups[$label][] = $question;
        }

        uksort($groups, fn (string $a, string $b) => $this->compareLabels($a, $b));

        $position = 0;
        foreach ($groups as $items) {
            $notes = [];
            $rest = [];
            foreach ($items as $item) {
                if ($this->isNote($item->input_type, $item->text)) {
                    $notes[] = $item;
                } else {
                    $rest[] = $item;
                }
            }

            foreach ([...$rest, ...$notes] as $item) {
                DB::table('questions')->where('id', $item->id)->update([
                    'position' => $position,
                    'updated_at' => now(),
                ]);
                $position++;
            }
        }

        DB::table('forms')->where('id', $formId)->update(['updated_at' => now()]);
    }

    private function groupLabel(?string $slim, ?string $name): string
    {
        $slim = trim((string) $slim);
        if ($slim !== '') {
            return $slim;
        }

        return Question::slimOf($name) ?? 'Geral';
    }

    private function compareLabels(string $a, string $b): int
    {
        $left = $this->rank($a);
        $right = $this->rank($b);
        if ($left[0] !== $right[0]) {
            return $left[0] <=> $right[0];
        }

        return strnatcasecmp($left[1], $right[1]);
    }

    /** @return array{0: int, 1: string} */
    private function rank(string $label): array
    {
        if (preg_match('/^meta\s*([\d.]+)/iu', trim($label), $matches) === 1) {
            return [0, $matches[1]];
        }

        return [1, mb_strtolower(trim($label), 'UTF-8')];
    }

    private function isNote(?string $inputType, ?string $text): bool
    {
        $kind = in_array($inputType, ['text', 'textarea'], true);
        $label = mb_strtoupper(trim((string) $text), 'UTF-8');

        return $kind && str_starts_with($label, 'OBSERVA');
    }
};
