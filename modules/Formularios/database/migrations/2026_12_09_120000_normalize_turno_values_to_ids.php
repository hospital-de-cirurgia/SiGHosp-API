<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Padroniza campos de identificação `turno` para o ID da tabela legada:
 * 1 = MANHÃ · 2 = TARDE · 3 = NOITE.
 *
 * Campos/options que ainda usavam o rótulo como value passam a usar o ID;
 * valores históricos são reescritos pelo mapeamento.
 */
return new class extends Migration
{
    private const OPTIONS = [
        ['value' => '1', 'label' => 'MANHÃ'],
        ['value' => '2', 'label' => 'TARDE'],
        ['value' => '3', 'label' => 'NOITE'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $fields = DB::table('form_identification_fields')
                ->where(function ($query): void {
                    $query->where('key', 'turno')
                        ->orWhereRaw("LOWER(TRIM(label)) IN ('turno', 'turnos')");
                })
                ->get(['id', 'form_id', 'options']);

            foreach ($fields as $field) {
                $options = json_decode((string) $field->options, true) ?: [];
                $usesIds = collect($options)->contains(
                    fn ($option): bool => (string) ($option['value'] ?? '') === '1'
                        && str_contains($this->ascii((string) ($option['label'] ?? '')), 'manha'),
                );

                if (! $usesIds) {
                    DB::table('form_identification_fields')->where('id', $field->id)->update([
                        'input_type' => 'select',
                        'options_source' => 'static',
                        'options' => json_encode(self::OPTIONS, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'placeholder' => 'Selecione o turno',
                        'updated_at' => now(),
                    ]);
                    DB::table('forms')->where('id', $field->form_id)->update(['updated_at' => now()]);
                }

                DB::table('evaluation_identification_values')
                    ->where('field_id', $field->id)
                    ->orderBy('id')
                    ->select(['id', 'value'])
                    ->chunkById(500, function ($rows): void {
                        foreach ($rows as $row) {
                            $mapped = $this->mapTurno($row->value);
                            if ($mapped === null || (string) $row->value === $mapped) {
                                continue;
                            }
                            DB::table('evaluation_identification_values')->where('id', $row->id)->update([
                                'value' => $mapped,
                                'updated_at' => now(),
                            ]);
                        }
                    });
            }
        });
    }

    public function down(): void
    {
        // Dados históricos já estavam misturados; reverter para texto exigiria backup.
    }

    private function ascii(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', Str::ascii(mb_strtolower($value))) ?? '');
    }

    private function mapTurno(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (in_array($raw, ['1', '2', '3'], true)) {
            return $raw;
        }

        $normalized = $this->ascii($raw);

        if ($normalized === 'manha' || str_starts_with($normalized, 'manha')) {
            return '1';
        }
        if ($normalized === 'tarde' || str_starts_with($normalized, 'tarde') || $normalized === 'tade' || $normalized === 'tare') {
            return '2';
        }
        if ($normalized === 'noite' || str_starts_with($normalized, 'noite')) {
            return '3';
        }

        return null;
    }
};
