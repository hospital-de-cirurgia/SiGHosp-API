<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite([
            'system.update_available' => [
                'from' => ['name' => 'Atualização do aplicativo', 'title' => 'Nova versão {versao} disponível', 'body' => 'Abra a atualização para consultar as novidades e atualizar o aplicativo.'],
                'to' => ['name' => 'Atualização do aplicativo', 'title' => 'Versão {versao} disponível', 'body' => 'Instale a versão nova neste aparelho pelo SIGHosp.'],
            ],
            'dashboards.indicators_ready' => [
                'from' => ['name' => 'Indicadores disponíveis', 'title' => 'Indicadores de {competencia} disponíveis', 'body' => 'Os indicadores de {dashboard} já estão disponíveis para consulta.'],
                'to' => ['name' => 'Indicadores publicados', 'title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel já podem ser lidos no SIGHosp.'],
            ],
            'dashboards.indicators_corrected' => [
                'from' => ['name' => 'Correção de indicadores', 'title' => 'Indicadores de {competencia} revisados', 'body' => 'Os indicadores de {dashboard} foram corrigidos. Consulte a revisão {revisao}.'],
                'to' => ['name' => 'Indicadores corrigidos', 'title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel foram corrigidos. Esta é a revisão {revisao}.'],
            ],
        ]);
    }

    public function down(): void
    {
        $this->rewrite([
            'system.update_available' => [
                'from' => ['name' => 'Atualização do aplicativo', 'title' => 'Versão {versao} disponível', 'body' => 'Instale a versão nova neste aparelho pelo SIGHosp.'],
                'to' => ['name' => 'Atualização do aplicativo', 'title' => 'Nova versão {versao} disponível', 'body' => 'Abra a atualização para consultar as novidades e atualizar o aplicativo.'],
            ],
            'dashboards.indicators_ready' => [
                'from' => ['name' => 'Indicadores publicados', 'title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel já podem ser lidos no SIGHosp.'],
                'to' => ['name' => 'Indicadores disponíveis', 'title' => 'Indicadores de {competencia} disponíveis', 'body' => 'Os indicadores de {dashboard} já estão disponíveis para consulta.'],
            ],
            'dashboards.indicators_corrected' => [
                'from' => ['name' => 'Indicadores corrigidos', 'title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel foram corrigidos. Esta é a revisão {revisao}.'],
                'to' => ['name' => 'Correção de indicadores', 'title' => 'Indicadores de {competencia} revisados', 'body' => 'Os indicadores de {dashboard} foram corrigidos. Consulte a revisão {revisao}.'],
            ],
        ]);
    }

    /**
     * @param  array<string, array{from: array{name: string, title: string, body: string}, to: array{name: string, title: string, body: string}}>  $rows
     */
    private function rewrite(array $rows): void
    {
        foreach ($rows as $code => $copy) {
            $type = DB::table('event_types')->where('code', $code)->first();
            if (! $type) {
                continue;
            }
            if ($type->title_template !== $copy['from']['title'] || $type->body_template !== $copy['from']['body']) {
                continue;
            }
            $name = $copy['to']['name'];
            if ($name !== $type->name && DB::table('event_types')->where('name', $name)->where('id', '!=', $type->id)->exists()) {
                $name = $type->name;
            }
            DB::table('event_types')->where('id', $type->id)->update([
                'name' => $type->name === $copy['from']['name'] ? $name : $type->name,
                'title_template' => $copy['to']['title'],
                'body_template' => $copy['to']['body'],
            ]);
        }
    }
};
