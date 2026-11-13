<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Setores únicos já usados em avaliações → setores permitidos do formulário.
        // Só preenche forms que ainda não têm nenhum vínculo em form_sector
        // (vazio = libera todos; não sobrescreve configuração manual).
        $pairs = DB::table('evaluations')
            ->select('form_id', 'sector_id')
            ->whereNotNull('sector_id')
            ->whereNull('deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('form_sector')
                    ->whereColumn('form_sector.form_id', 'evaluations.form_id');
            })
            ->groupBy('form_id', 'sector_id')
            ->get();

        $rows = [];
        foreach ($pairs as $pair) {
            $rows[] = [
                'form_id' => (int) $pair->form_id,
                'sector_id' => (int) $pair->sector_id,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('form_sector')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        // Não remove vínculos: podem misturar backfill com configuração manual.
    }
};
