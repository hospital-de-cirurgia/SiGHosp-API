<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cirurgia segura (Meta 4) só entra em CCG e CC. A aba Alas deixa essa meta
 * fora do filtro, dos cards e do total.
 */
return new class extends Migration
{
    private const EXCLUDE = '/^meta\\s*4\\b/iu';

    public function up(): void
    {
        $now = now();
        foreach (DB::table('dashboard_tabs')->where('key', 'alas')->get(['id', 'config']) as $tab) {
            $config = json_decode((string) $tab->config, true);
            $config = is_array($config) ? $config : [];
            $config['exclude_pattern'] = self::EXCLUDE;

            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $now = now();
        foreach (DB::table('dashboard_tabs')->where('key', 'alas')->get(['id', 'config']) as $tab) {
            $config = json_decode((string) $tab->config, true);
            if (! is_array($config) || ! array_key_exists('exclude_pattern', $config)) {
                continue;
            }
            unset($config['exclude_pattern']);

            DB::table('dashboard_tabs')->where('id', $tab->id)->update([
                'config' => json_encode($config, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
        }
    }
};
