<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_types', function (Blueprint $table): void {
            $table->string('code', 90)->nullable()->unique();
            $table->boolean('enabled')->default(true);
            $table->boolean('push')->default(false);
            $table->string('title_template', 140)->nullable();
            $table->text('body_template')->nullable();
        });
        Schema::table('hospital_events', function (Blueprint $table): void {
            $table->string('source_key', 150)->nullable()->unique();
            $table->json('action')->nullable();
        });
        Schema::table('push_devices', function (Blueprint $table): void {
            $table->string('platform', 20)->nullable();
            $table->unsignedInteger('version_code')->nullable();
        });

        foreach ([
            ['system.update_available', 'Atualização do aplicativo', 'Nova versão {versao} disponível', 'Abra a atualização para consultar as novidades e atualizar o aplicativo.'],
            ['dashboards.indicators_ready', 'Indicadores disponíveis', 'Indicadores de {competencia} disponíveis', 'Os indicadores de {dashboard} já estão disponíveis para consulta.'],
            ['dashboards.indicators_corrected', 'Correção de indicadores', 'Indicadores de {competencia} revisados', 'Os indicadores de {dashboard} foram corrigidos. Consulte a revisão {revisao}.'],
        ] as [$code, $label, $title, $body]) {
            $name = $label;
            $suffix = 1;
            while (DB::table('event_types')->where('name', $name)->exists()) {
                $name = $label.' (sistema '.($suffix++).')';
            }
            DB::table('event_types')->insert([
                'name' => $name, 'code' => $code, 'requires_month' => str_starts_with($code, 'dashboards.'),
                'title_template' => $title, 'body_template' => $body, 'push' => true,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('push_devices', function (Blueprint $table): void {
            $table->dropColumn(['platform', 'version_code']);
        });
        Schema::table('hospital_events', function (Blueprint $table): void {
            $table->dropUnique(['source_key']);
            $table->dropColumn(['source_key', 'action']);
        });
        DB::table('event_types')->whereNotNull('code')
            ->whereNotIn('id', DB::table('hospital_events')->select('event_type_id'))->delete();
        Schema::table('event_types', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'enabled', 'push', 'title_template', 'body_template']);
        });
    }
};
