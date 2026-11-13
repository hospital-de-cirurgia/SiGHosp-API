<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('dashboard_tabs')->where('key', 'analise')->update([
            'name' => 'Análise de Indicadores',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('dashboard_tabs')->where('key', 'analise')->update([
            'name' => 'Análise',
            'updated_at' => now(),
        ]);
    }
};
