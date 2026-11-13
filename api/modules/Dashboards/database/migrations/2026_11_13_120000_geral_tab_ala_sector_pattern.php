<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alinha a aba Geral ao BI NSP: conformidade só nas ALAs (mesmo recorte da aba Alas).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tabs = DB::table('dashboard_tabs')
            ->where('key', 'geral')
            ->where('type', 'goals_by_sector')
            ->get(['id', 'config']);

        foreach ($tabs as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['group_pattern'] = $config['group_pattern'] ?? '/^meta\b/i';
            $config['sector_pattern'] = '/^ALA\b/i';
            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $tabs = DB::table('dashboard_tabs')
            ->where('key', 'geral')
            ->where('type', 'goals_by_sector')
            ->get(['id', 'config']);

        foreach ($tabs as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            unset($config['sector_pattern']);
            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
