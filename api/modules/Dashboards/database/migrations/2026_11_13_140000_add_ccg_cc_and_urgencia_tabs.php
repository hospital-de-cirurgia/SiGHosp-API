<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Tabs\SectorHistoryTab;

/**
 * Abas setoriais no padrão Alas:
 * - CCG e CC: CENTRO CIRÚRGICO GERAL, CENTRO CIRÚRGICO DA CARDIO, SRPA-CCG
 * - Urgência Ortopédica: formulário 28 (Serviço de Urgência) inteiro
 */
return new class extends Migration
{
    private const CCG_PATTERN = '/^(CENTRO\\s+CIR[UÚ]RGICO\\s+(GERAL|DA\\s+CARDIO)|SRPA\\s*-\\s*CCG)\\b/iu';

    public function up(): void
    {
        $now = now();
        foreach (DB::table('dashboards')->orderBy('id')->get(['id']) as $dashboard) {
            $id = (int) $dashboard->id;

            $this->ensureTab($id, 'ccg-cc', [
                'name' => 'CCG e CC',
                'type' => SectorHistoryTab::TYPE,
                'config' => [
                    'group_pattern' => '/^meta\b/i',
                    'sector_pattern' => self::CCG_PATTERN,
                    'months' => 6,
                ],
                'position' => 2,
            ], $now);

            $this->ensureTab($id, 'urgencia-ortopedica', [
                'name' => 'Urgência Ortopédica',
                'type' => SectorHistoryTab::TYPE,
                'config' => [
                    'group_pattern' => '/^meta\b/i',
                    'form_id' => 28,
                    'months' => 6,
                ],
                'position' => 3,
            ], $now);

            // Mantém Unidades / Análise depois das novas abas.
            DB::table('dashboard_tabs')->where('dashboard_id', $id)->where('key', 'unidades')->update([
                'position' => 4,
                'updated_at' => $now,
            ]);
            DB::table('dashboard_tabs')->where('dashboard_id', $id)->where('key', 'analise')->update([
                'position' => 5,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('dashboard_tabs')->whereIn('key', ['ccg-cc', 'urgencia-ortopedica'])->delete();
        $now = now();
        foreach (DB::table('dashboards')->orderBy('id')->pluck('id') as $id) {
            DB::table('dashboard_tabs')->where('dashboard_id', $id)->where('key', 'unidades')->update([
                'position' => 2,
                'updated_at' => $now,
            ]);
            DB::table('dashboard_tabs')->where('dashboard_id', $id)->where('key', 'analise')->update([
                'position' => 3,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array{name: string, type: string, config: array<string, mixed>, position: int}  $attrs
     */
    private function ensureTab(int $dashboardId, string $key, array $attrs, $now): void
    {
        $exists = DB::table('dashboard_tabs')->where('dashboard_id', $dashboardId)->where('key', $key)->exists();
        if ($exists) {
            DB::table('dashboard_tabs')->where('dashboard_id', $dashboardId)->where('key', $key)->update([
                'name' => $attrs['name'],
                'type' => $attrs['type'],
                'config' => json_encode($attrs['config'], JSON_UNESCAPED_UNICODE),
                'position' => $attrs['position'],
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('dashboard_tabs')->insert([
            'dashboard_id' => $dashboardId,
            'key' => $key,
            'name' => $attrs['name'],
            'type' => $attrs['type'],
            'config' => json_encode($attrs['config'], JSON_UNESCAPED_UNICODE),
            'position' => $attrs['position'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
