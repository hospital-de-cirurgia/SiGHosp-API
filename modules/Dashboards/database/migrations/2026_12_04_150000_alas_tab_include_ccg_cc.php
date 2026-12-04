<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A aba Alas passa a listar também CCG, CC da Cardio e SRPA-CCG
 * (antes ficavam só na aba própria "CCG e CC").
 */
return new class extends Migration
{
    private const ANTERIOR = '/^(ALA|UTI)\b/i';

    private const ALAS_UTIS_E_CC = '/^(ALA|UTI)\b|^(CENTRO\s+CIR[UÚ]RGICO\s+(GERAL|DA\s+CARDIO)|SRPA\s*-\s*CCG)\b/iu';

    public function up(): void
    {
        $this->setPattern(self::ALAS_UTIS_E_CC);
    }

    public function down(): void
    {
        $this->setPattern(self::ANTERIOR);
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
