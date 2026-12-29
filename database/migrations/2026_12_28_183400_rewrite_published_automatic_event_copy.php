<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $events = DB::table('hospital_events as e')
            ->join('event_types as t', 't.id', '=', 'e.event_type_id')
            ->whereNotNull('t.code')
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
        // O texto publicado é o que a pessoa leu. Não volta ao recorte antigo.
    }

    /** @return array{title: string, body: string}|null */
    private function rewritten(object $event): ?array
    {
        if ($event->code === 'system.update_available' && preg_match('/^Nova versão (.+) disponível$/', $event->title, $match) === 1
            && $event->body === 'Abra a atualização para consultar as novidades e atualizar o aplicativo.') {
            return [
                'title' => 'Versão '.$match[1].' disponível',
                'body' => 'Instale a versão nova neste aparelho pelo SIGHosp.',
            ];
        }

        $month = is_string($event->month) && strlen($event->month) === 7
            ? substr($event->month, 5).'/'.substr($event->month, 0, 4)
            : null;
        $dashboard = $this->dashboardName($event);

        if ($event->code === 'dashboards.indicators_ready' && $month && $dashboard
            && $event->title === 'Indicadores de '.$month.' disponíveis'
            && $event->body === 'Os indicadores de '.$dashboard.' já estão disponíveis para consulta.') {
            return [
                'title' => $dashboard.' · '.$month,
                'body' => 'Os indicadores deste painel já podem ser lidos no SIGHosp.',
            ];
        }

        if ($event->code === 'dashboards.indicators_corrected' && $month && $dashboard
            && $event->title === 'Indicadores de '.$month.' revisados'
            && preg_match('/^Os indicadores de '.preg_quote($dashboard, '/').' foram corrigidos\. Consulte a revisão (\d+)\.$/', $event->body, $match) === 1) {
            return [
                'title' => $dashboard.' · '.$month,
                'body' => 'Os indicadores deste painel foram corrigidos. Esta é a revisão '.$match[1].'.',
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
