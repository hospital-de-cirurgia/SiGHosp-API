<?php

namespace Modules\Dashboards\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Support\DashboardCache;
use Modules\Dashboards\Tabs\ScihHygieneTab;
use Modules\Formularios\Models\Form;

class ConfigureScihHygieneDashboardCommand extends Command
{
    protected $signature = 'dashboard:configure-scih-higiene';

    protected $description = 'Cria ou atualiza o painel local de Indicadores SCIH para Higiene das Mãos';

    private const DASHBOARD_NAME = 'Indicadores SCIH';

    private const FORM_NAME = 'AUDITORIA - HIGIENE DAS MÃOS';

    private const FORM_GOAL = 'Meta 5 - Higiene das Mãos';

    private const TAB_KEY = 'higiene-das-maos';

    private const TAB_NAME = 'Higiene das Mãos';

    public function handle(): int
    {
        $forms = Form::query()->where('name', self::FORM_NAME)->get();
        if ($forms->count() !== 1) {
            $this->error($forms->isEmpty()
                ? 'Formulário "Higiene das mãos" não encontrado.'
                : 'Há mais de um formulário com esse nome. Renomeie ou ajuste a configuração para identificar o formulário sem ambiguidade.');

            return self::FAILURE;
        }

        $form = $forms->first();
        $dashboard = Dashboard::query()->where('name', self::DASHBOARD_NAME)->first();

        if ($dashboard !== null) {
            $otherTabs = $dashboard->tabs()->where('key', '!=', self::TAB_KEY)->pluck('name');
            $otherForms = $dashboard->forms()->where('forms.id', '!=', $form->id)->pluck('forms.name');

            if ($otherTabs->isNotEmpty() || $otherForms->isNotEmpty()) {
                $this->error('O painel já possui outras abas ou formulários. Nenhuma alteração foi feita.');
                $this->line('Abas existentes: '.($otherTabs->isEmpty() ? 'nenhuma' : $otherTabs->implode(', ')));
                $this->line('Formulários vinculados: '.($otherForms->isEmpty() ? 'nenhum' : $otherForms->implode(', ')));

                return self::FAILURE;
            }
        }

        $dashboard = DB::transaction(function () use ($form): Dashboard {
            $dashboard = Dashboard::query()->updateOrCreate(
                ['name' => self::DASHBOARD_NAME],
                ['description' => 'Indicadores do SCIH para Higiene das Mãos.', 'active' => true],
            );

            $dashboard->forms()->syncWithoutDetaching([
                $form->id => ['goal' => self::FORM_GOAL, 'position' => 0],
            ]);

            $dashboard->tabs()->updateOrCreate(
                ['key' => self::TAB_KEY],
                [
                    'name' => self::TAB_NAME,
                    'type' => ScihHygieneTab::TYPE,
                    'config' => ['months' => 10],
                    'position' => 0,
                ],
            );

            return $dashboard;
        });

        DashboardCache::bump();

        $this->info('Painel #'.$dashboard->id.' "'.$dashboard->name.'" configurado.');
        $this->line('Formulário: '.$form->name.' — '.self::FORM_GOAL);
        $this->line('Aba: '.self::TAB_NAME.' ('.ScihHygieneTab::TYPE.')');
        $this->line('Nenhum usuário adicional foi vinculado; administradores com acesso ao módulo de dashboards já o visualizam.');

        return self::SUCCESS;
    }
}
