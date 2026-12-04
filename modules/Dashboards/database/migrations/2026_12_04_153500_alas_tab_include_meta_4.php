<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Com CCG/CC na aba Alas, a Meta 4 (Cirurgia Segura) volta a entrar no total,
 * alinhando o percentual ao BI institucional (~90,9% em set/2026).
 */
return new class extends Migration
{
    private const EXCLUDE_META_4 = '/^meta\s*4\b/iu';

    public function up(): void
    {
        foreach ($this->tabs() as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            unset($config['exclude_pattern']);
            $this->save((int) $tab->id, $config);
        }
    }

    public function down(): void
    {
        foreach ($this->tabs() as $tab) {
            $config = json_decode((string) $tab->config, true) ?: [];
            $config['exclude_pattern'] = self::EXCLUDE_META_4;
            $this->save((int) $tab->id, $config);
        }
    }

    /** @return \Illuminate\Support\Collection<int, object> */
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
