<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Dashboards\Support\AnswerTone;

/**
 * Tom da resposta (yes/no/na) gravado na escrita. O painel soma a coluna curta
 * em vez de UPPER(TRIM(value)) em centenas de milhares de textos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->char('tone', 3)->nullable()->after('value');
        });

        $yes = $this->sqlList(AnswerTone::YES);
        $no = $this->sqlList(AnswerTone::NO);
        $na = $this->sqlList(AnswerTone::NA);
        $sql = "UPDATE answers SET tone = CASE
            WHEN UPPER(TRIM(value)) IN ({$yes}) THEN 'yes'
            WHEN UPPER(TRIM(value)) IN ({$no}) THEN 'no'
            WHEN UPPER(TRIM(value)) IN ({$na}) THEN 'na'
            ELSE NULL END
            WHERE id BETWEEN ? AND ? AND value IS NOT NULL AND value <> ''";

        $min = (int) DB::table('answers')->min('id');
        $max = (int) DB::table('answers')->max('id');
        for ($start = $min; $max > 0 && $start <= $max; $start += 20000) {
            DB::update($sql, [$start, $start + 19999]);
        }
    }

    public function down(): void
    {
        Schema::table('answers', function (Blueprint $table) {
            $table->dropColumn('tone');
        });
    }

    /**
     * @param  array<int, string>  $labels
     */
    private function sqlList(array $labels): string
    {
        return implode(',', array_map(fn (string $label) => DB::getPdo()->quote($label), $labels));
    }
};
