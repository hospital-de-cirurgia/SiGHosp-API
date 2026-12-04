<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A aba Alas passa a cobrir também as UTIs (UTI U…Z), que não tinham relatório por setor.
 */
return new class extends Migration
{
    private const ALAS = '/^ALA\b/i';

    private const ALAS_E_UTIS = '/^(ALA|UTI)\b/i';

    public function up(): void
    {
        $this->setPattern(self::ALAS_E_UTIS);
    }

    public function down(): void
    {
        $this->setPattern(self::ALAS);
    }

    private function setPattern(string $pattern): void
    {
        $tabs = DB::table('dashboard_tabs')
            ->where('key', 'alas')
            ->where('type', 'sector_history')
            ->get(['id', 'config']);

        foreach ($tabs as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['sector_pattern'] = $pattern;
            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
