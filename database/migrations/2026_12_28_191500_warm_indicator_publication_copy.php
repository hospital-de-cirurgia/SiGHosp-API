<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->rewriteTypes([
            'dashboards.indicators_ready' => [
                'from' => ['title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel já podem ser lidos no SIGHosp.'],
                'to' => ['title' => '{dashboard} já estão no ar', 'body' => 'A competência {competencia} já pode ser conferida. Toque para abrir o painel.'],
            ],
            'dashboards.indicators_corrected' => [
                'from' => ['title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel foram corrigidos. Esta é a revisão {revisao}.'],
                'to' => ['title' => '{dashboard} foram atualizados', 'body' => 'A competência {competencia} ganhou a revisão {revisao}. Toque para ver o que mudou.'],
            ],
        ]);

        $events = DB::table('hospital_events as e')
            ->join('event_types as t', 't.id', '=', 'e.event_type_id')
            ->whereIn('t.code', ['dashboards.indicators_ready', 'dashboards.indicators_corrected'])
            ->get(['e.id', 'e.title', 'e.body', 'e.month', 'e.action', 't.code']);

        foreach ($events as $event) {
            $next = $this->rewritten($event);
            if ($next === null) {
                continue;
            }
            DB::table('hospital_events')->where('id', $event->id)->update($next);
        }
    }

    public function down(): void
    {
        $this->rewriteTypes([
            'dashboards.indicators_ready' => [
                'from' => ['title' => '{dashboard} já estão no ar', 'body' => 'A competência {competencia} já pode ser conferida. Toque para abrir o painel.'],
                'to' => ['title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel já podem ser lidos no SIGHosp.'],
            ],
            'dashboards.indicators_corrected' => [
                'from' => ['title' => '{dashboard} foram atualizados', 'body' => 'A competência {competencia} ganhou a revisão {revisao}. Toque para ver o que mudou.'],
                'to' => ['title' => '{dashboard} · {competencia}', 'body' => 'Os indicadores deste painel foram corrigidos. Esta é a revisão {revisao}.'],
            ],
        ]);
    }

    /**
     * @param  array<string, array{from: array{title: string, body: string}, to: array{title: string, body: string}}>  $rows
     */
    private function rewriteTypes(array $rows): void
    {
        foreach ($rows as $code => $copy) {
            $type = DB::table('event_types')->where('code', $code)->first();
            if (! $type) {
                continue;
            }
            if ($type->title_template !== $copy['from']['title'] || $type->body_template !== $copy['from']['body']) {
                continue;
            }
            DB::table('event_types')->where('id', $type->id)->update([
                'title_template' => $copy['to']['title'],
                'body_template' => $copy['to']['body'],
            ]);
        }
    }

    /** @return array{title: string, body: string}|null */
    private function rewritten(object $event): ?array
    {
        $month = is_string($event->month) && strlen($event->month) === 7
            ? substr($event->month, 5).'/'.substr($event->month, 0, 4)
            : null;
        $dashboard = $this->dashboardName($event);
        if (! $month || ! $dashboard) {
            return null;
        }

        if ($event->code === 'dashboards.indicators_ready'
            && $event->title === $dashboard.' · '.$month
            && $event->body === 'Os indicadores deste painel já podem ser lidos no SIGHosp.') {
            return [
                'title' => $dashboard.' já estão no ar',
                'body' => 'A competência '.$month.' já pode ser conferida. Toque para abrir o painel.',
            ];
        }

        if ($event->code === 'dashboards.indicators_corrected'
            && $event->title === $dashboard.' · '.$month
            && preg_match('/^Os indicadores deste painel foram corrigidos\. Esta é a revisão (\d+)\.$/', $event->body, $match) === 1) {
            return [
                'title' => $dashboard.' foram atualizados',
                'body' => 'A competência '.$month.' ganhou a revisão '.$match[1].'. Toque para ver o que mudou.',
            ];
        }

        return null;
    }

    private function dashboardName(object $event): ?string
    {
        $action = is_string($event->action) ? json_decode($event->action, true) : null;
        $id = is_array($action) ? ($action['dashboard_id'] ?? null) : null;
        if (! is_numeric($id)) {
            return null;
        }
        $name = DB::table('dashboards')->where('id', (int) $id)->value('name');

        return is_string($name) && $name !== '' ? $name : null;
    }
};
