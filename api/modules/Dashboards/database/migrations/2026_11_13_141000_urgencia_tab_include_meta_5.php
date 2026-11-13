<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Aba Urgência Ortopédica: inclui Meta 5 (form 18 — higiene das mãos) no mesmo
 * setor da urgência. Setores ficam no padrão URGENCIA ORTOPEDICA*.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $config = [
            'group_pattern' => '/^meta\b/i',
            'form_ids' => [28, 18],
            'sector_pattern' => '/^URGENCIA\\s+ORTOPEDICA/iu',
            'months' => 6,
        ];

        DB::table('dashboard_tabs')->where('key', 'urgencia-ortopedica')->update([
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $now = now();
        $config = [
            'group_pattern' => '/^meta\b/i',
            'form_id' => 28,
            'months' => 6,
        ];

        DB::table('dashboard_tabs')->where('key', 'urgencia-ortopedica')->update([
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'updated_at' => $now,
        ]);
    }
};
