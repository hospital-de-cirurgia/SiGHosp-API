<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Garante o recorte da aba Alas: ALAs + UTIs + CCG/CC/SRPA.
 * Em alguns ambientes o config voltou para `/^ALA\b/i` depois das migrations de dezembro.
 */
return new class extends Migration
{
    private const ALAS_UTIS_E_CC = '/^(ALA|UTI)\b|^(CENTRO\s+CIR[UÚ]RGICO\s+(GERAL|DA\s+CARDIO)|SRPA\s*-\s*CCG)\b/iu';

    public function up(): void
    {
        foreach ($this->tabs() as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['sector_pattern'] = self::ALAS_UTIS_E_CC;
            unset($config['exclude_pattern']);
            $this->save((int) $tab->id, $config);
        }
    }

    public function down(): void
    {
        foreach ($this->tabs() as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['sector_pattern'] = '/^ALA\b/i';
            $config['exclude_pattern'] = '/^meta\s*4\b/iu';
            $this->save((int) $tab->id, $config);
        }
    }

    /** @return Collection<int, object> */
    private function tabs()
    {
        return DB::table('dashboard_tabs')
            ->where('key', 'alas')
            ->where('type', 'sector_history')
            ->get(['id', 'config']);
    }

    private function save(int $id, array $config): void
    {
        DB::table('dashboard_tabs')->where('id', $id)->update([
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }
};
