<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FIELD_IDS = [12, 15, 17, 30, 34];

    public function up(): void
    {
        DB::transaction(function (): void {
            $fields = DB::table('form_identification_fields')->whereIn('id', self::FIELD_IDS)
                ->where('key', 'turno')->where('input_type', 'text')->get(['id', 'form_id']);
            $options = array_map(fn (string $label): array => ['value' => $label, 'label' => $label], ['MANHÃ', 'TARDE', 'NOITE']);
            DB::table('form_identification_fields')->whereIn('id', $fields->pluck('id'))->update([
                'input_type' => 'select',
                'options_source' => 'static',
                'options' => json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'placeholder' => null,
                'updated_at' => now(),
            ]);
            DB::table('forms')->whereIn('id', $fields->pluck('form_id'))->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Keep the configured options and historical values; reverting requires a deliberate editor change.
    }
};
