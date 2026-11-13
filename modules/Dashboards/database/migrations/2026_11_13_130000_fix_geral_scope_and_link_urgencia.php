<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O BI NSP da Meta 1 usa id_formulario 1 + 28 (checklist de Urgência) e todos os setores
 * (ALA, UTI, CCC, CCG, Urgência…). Remove o sector_pattern só-ALA da aba Geral e vincula
 * o formulário 28 ao painel Indicadores NSP.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('dashboard_tabs')->where('key', 'geral')->where('type', 'goals_by_sector')->get(['id', 'config']) as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            unset($config['sector_pattern']);
            $config['group_pattern'] = $config['group_pattern'] ?? '/^meta\b/i';
            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }

        $dashboardId = DB::table('dashboards')->where('name', 'Indicadores NSP')->value('id')
            ?? DB::table('dashboards')->orderBy('id')->value('id');
        if (! $dashboardId || ! DB::table('forms')->where('id', 28)->exists()) {
            return;
        }

        $exists = DB::table('dashboard_form')
            ->where('dashboard_id', $dashboardId)
            ->where('form_id', 28)
            ->exists();
        if ($exists) {
            return;
        }

        $position = (int) DB::table('dashboard_form')->where('dashboard_id', $dashboardId)->max('position');
        DB::table('dashboard_form')->insert([
            'dashboard_id' => $dashboardId,
            'form_id' => 28,
            'goal' => null,
            'position' => $position + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $dashboardId = DB::table('dashboards')->where('name', 'Indicadores NSP')->value('id')
            ?? DB::table('dashboards')->orderBy('id')->value('id');
        if ($dashboardId) {
            DB::table('dashboard_form')->where('dashboard_id', $dashboardId)->where('form_id', 28)->delete();
        }

        foreach (DB::table('dashboard_tabs')->where('key', 'geral')->where('type', 'goals_by_sector')->get(['id', 'config']) as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['sector_pattern'] = '/^ALA\b/i';
            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
