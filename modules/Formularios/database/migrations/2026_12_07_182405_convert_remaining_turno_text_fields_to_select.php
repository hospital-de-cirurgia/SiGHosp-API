<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turno em texto livre gera inconsistência (MANHÃ / manhã / T / digitação).
 * Converte todo campo de identificação `turno` ainda em text para select estático.
 */
return new class extends Migration
{
    private const OPTIONS = ['MANHÃ', 'TARDE', 'NOITE'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $fields = DB::table('form_identification_fields')
                ->where('input_type', 'text')
                ->where(function ($query): void {
                    $query->where('key', 'turno')
                        ->orWhereRaw("LOWER(TRIM(label)) IN ('turno', 'turnos')");
                })
                ->get(['id', 'form_id']);

            if ($fields->isEmpty()) {
                return;
            }

            $options = array_map(
                fn (string $label): array => ['value' => $label, 'label' => $label],
                self::OPTIONS,
            );

            DB::table('form_identification_fields')
                ->whereIn('id', $fields->pluck('id'))
                ->update([
                    'input_type' => 'select',
                    'options_source' => 'static',
                    'options' => json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'placeholder' => 'Selecione o turno',
                    'updated_at' => now(),
                ]);

            DB::table('forms')
                ->whereIn('id', $fields->pluck('form_id')->unique()->values())
                ->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Mantém select e histórico; reverter exigiria edição manual no formulário.
    }
};
