<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Formularios\Models\Question;

/**
 * Segrega GERENCIAMENTO DE RISCOS em 4 blocos independentes com portão:
 * Flebite, Broncoaspiração, Nutricional e Alergia Medicamentosa (itens 3.4–3.6).
 * Desativa checks órfãos de Queda/Lesão (já cobertos pelas Metas 6.1 e 6.2).
 */
return new class extends Migration
{
    private const FORM_ID = 1;

    public function up(): void
    {
        $now = now();

        $blocks = [
            'flebite' => [
                'group' => 'Gerenciamento de Risco – Flebite',
                'slim' => 'Risco Flebite',
                'gate_id' => 1111180,
                'gate_text' => 'Risco de Flebite',
                'items' => [
                    1111184 => '0.2 – Paciente avaliado quanto ao risco de flebite pela Escala de Maddox?',
                    1111185 => '0.3 – Registradas em prontuário as orientações de prevenção do risco de flebite?',
                    1111259 => '0.10 – A placa de identificação do leito está demarcada com risco de flebite, conforme o gerenciamento de riscos?',
                ],
            ],
            'bronco' => [
                'group' => 'Gerenciamento de Risco – Broncoaspiração',
                'slim' => 'Risco Broncoaspiração',
                'gate_id' => 1111179,
                'gate_text' => 'Risco de Broncoaspiração',
                'items' => [
                    1111186 => '0.4 – Aplicado o Termo de Consentimento Livre e Esclarecido (TCLE) para risco de broncoaspiração e preenchido na sua totalidade?',
                    1111187 => '0.5 – Reaplicado o TCLE para risco de broncoaspiração, conforme POP institucional?',
                    1111188 => '0.6 – Registradas em prontuário as orientações de prevenção do risco de broncoaspiração (P.E.)?',
                    1111189 => '0.7 – Evidenciada cabeceira elevada em, no mínimo, 30°?',
                ],
                'create_placa' => true,
            ],
            'nutricional' => [
                'group' => 'Gerenciamento de Risco – Nutricional',
                'slim' => 'Risco Nutricional',
                'gate_id' => 1111182,
                'gate_text' => 'Risco Nutricional',
                'items' => [
                    1111190 => '0.8 – Realizada evolução nutricional na admissão do paciente (até 72 horas na enfermaria e até 24 horas na UTI, após prescrição médica)?',
                    1111191 => '0.9 – Avaliado o risco nutricional (até 72 horas na enfermaria e até 24 horas na UTI)?',
                    1111260 => '0.11 – A placa de identificação do leito está demarcada com risco nutricional, conforme o gerenciamento de riscos?',
                ],
            ],
            'alergia' => [
                'group' => 'Gerenciamento de Risco – Alergia Medicamentosa',
                'slim' => 'Risco Alergia',
                'gate_id' => 1111178,
                'gate_text' => 'Risco de Alergia Medicamentosa',
                'items' => [
                    241 => '3.4 – Há sinalização de alergia medicamentosa na placa do leito quando aplicável?',
                    242 => '3.5 – Paciente identificado com alergia possui pulseira?',
                    243 => '3.6 – A descrição da alergia está registrada no prontuário eletrônico (PEP)?',
                ],
            ],
        ];

        foreach ($blocks as $block) {
            $this->updateQuestion($block['gate_id'], [
                'text' => $block['gate_text'],
                'group_name' => $block['group'],
                'group_name_slim' => $block['slim'],
                'updated_at' => $now,
            ]);

            foreach ($block['items'] as $id => $text) {
                $this->updateQuestion((int) $id, [
                    'text' => $text,
                    'group_name' => $block['group'],
                    'group_name_slim' => $block['slim'],
                    'updated_at' => $now,
                ]);
            }

            if (! empty($block['create_placa'])) {
                $this->createPlacaBroncoaspiracao($block['group'], $block['slim'], $now);
            }
        }

        // Queda e Lesão por Pressão ficam só nas Metas 6.1 / 6.2.
        foreach ([1111181, 1111183] as $orphanGateId) {
            DB::table('questions')->where('id', $orphanGateId)->whereNull('deleted_at')->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Observação única do bloco antigo: vai para o último grupo (Alergia).
        $this->updateQuestion(1111215, [
            'group_name' => 'Gerenciamento de Risco – Alergia Medicamentosa',
            'group_name_slim' => 'Risco Alergia',
            'updated_at' => $now,
        ]);

        $this->reorderForm($now);

        DB::table('forms')->where('id', self::FORM_ID)->update(['updated_at' => $now]);
    }

    public function down(): void
    {
        // Estrutura institucional; rollback manual se necessário.
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function updateQuestion(int $id, array $attributes): void
    {
        DB::table('questions')->where('id', $id)->where('form_id', self::FORM_ID)->update($attributes);
    }

    private function createPlacaBroncoaspiracao(string $group, string $slim, $now): void
    {
        if (! DB::table('forms')->where('id', self::FORM_ID)->exists()) {
            return;
        }

        $exists = DB::table('questions')
            ->where('form_id', self::FORM_ID)
            ->whereNull('deleted_at')
            ->where('text', 'like', '%placa%broncoaspir%')
            ->exists();

        if ($exists) {
            return;
        }

        $id = DB::table('questions')->insertGetId([
            'form_id' => self::FORM_ID,
            'text' => '0.12 – A placa de identificação do leito está demarcada com risco de broncoaspiração, conforme o gerenciamento de riscos?',
            'group_name' => $group,
            'group_name_slim' => $slim,
            'input_type' => 'select',
            'required' => false,
            'position' => 999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (['CONFORME', 'NÃO CONFORME', 'NÃO SE APLICA'] as $index => $label) {
            DB::table('question_options')->insert([
                'question_id' => $id,
                'label' => $label,
                'position' => $index + 1,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function reorderForm($now): void
    {
        $questions = DB::table('questions')
            ->where('form_id', self::FORM_ID)
            ->whereNull('deleted_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'text', 'group_name', 'group_name_slim', 'input_type', 'position']);

        $groups = [];
        foreach ($questions as $question) {
            $label = trim((string) ($question->group_name_slim ?: Question::slimOf($question->group_name) ?: 'Geral'));
            $groups[$label][] = $question;
        }

        uksort($groups, function (string $a, string $b) {
            return $this->compareLabels($a, $b);
        });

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
            // Portão (checkbox) primeiro no bloco de risco.
            usort($rest, function ($a, $b) {
                $aGate = $a->input_type === 'checkbox' ? 0 : 1;
                $bGate = $b->input_type === 'checkbox' ? 0 : 1;

                return $aGate <=> $bGate ?: ((int) $a->position <=> (int) $b->position);
            });

            foreach ([...$rest, ...$notes] as $item) {
                DB::table('questions')->where('id', $item->id)->update([
                    'position' => $position,
                    'updated_at' => $now,
                ]);
                $position++;
            }
        }
    }

    private function compareLabels(string $a, string $b): int
    {
        return $this->rank($a) <=> $this->rank($b) ?: strnatcasecmp($a, $b);
    }

    /** @return array{0: int, 1: string} */
    private function rank(string $label): array
    {
        if (preg_match('/^meta\s*([\d.]+)/iu', trim($label), $matches) === 1) {
            return [0, $matches[1]];
        }
        if (preg_match('/^risco\b/iu', trim($label)) === 1) {
            $order = [
                'risco flebite' => '1',
                'risco broncoaspiração' => '2',
                'risco broncoaspiracao' => '2',
                'risco nutricional' => '3',
                'risco alergia' => '4',
            ];
            $key = mb_strtolower(trim($label), 'UTF-8');

            return [1, $order[$key] ?? $key];
        }

        return [2, mb_strtolower(trim($label), 'UTF-8')];
    }

    private function isNote(?string $inputType, ?string $text): bool
    {
        $kind = in_array($inputType, ['text', 'textarea'], true);
        $label = mb_strtoupper(trim((string) $text), 'UTF-8');

        return $kind && str_starts_with($label, 'OBSERVA');
    }
};
