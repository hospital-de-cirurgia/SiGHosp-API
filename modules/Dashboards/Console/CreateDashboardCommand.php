<?php

namespace Modules\Dashboards\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Console\Concerns\ResolvesRecords;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Tabs\GoalsBySectorTab;
use Modules\Dashboards\Tabs\SectorHistoryTab;

class CreateDashboardCommand extends Command
{
    use ResolvesRecords;

    protected $signature = 'dashboard:create
        {name : Nome do dashboard}
        {forms?* : IDs ou trechos do nome dos formulários a vincular}';

    protected $description = 'Cria (ou atualiza) um dashboard com as abas Geral e Alas e vincula formulários';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $forms = [];
        foreach ((array) $this->argument('forms') as $term) {
            $form = $this->resolveForm((string) $term);
            if (! $form) {
                return self::FAILURE;
            }
            $forms[] = $form;
        }

        $dashboard = DB::transaction(function () use ($name, $forms) {
            $dashboard = Dashboard::query()->firstOrCreate(['name' => $name], ['active' => true]);
            $dashboard->tabs()->firstOrCreate(['key' => 'geral'], [
                'name' => 'Geral',
                'type' => GoalsBySectorTab::TYPE,
                'config' => ['group_pattern' => '/^meta\b/i'],
                'position' => 0,
            ]);
            $dashboard->tabs()->firstOrCreate(['key' => 'alas'], [
                'name' => 'Alas',
                'type' => SectorHistoryTab::TYPE,
                'config' => [
                    'group_pattern' => '/^meta\b/i',
                    'exclude_pattern' => '/^meta\s*4\b/iu',
                    'sector_pattern' => '/^(ALA|UTI)\b|^(CENTRO\s+CIR[UÚ]RGICO\s+(GERAL|DA\s+CARDIO)|SRPA\s*-\s*CCG)\b/iu',
                    'months' => 6,
                ],
                'position' => 1,
            ]);
            $dashboard->tabs()->firstOrCreate(['key' => 'ccg-cc'], [
                'name' => 'CCG e CC',
                'type' => SectorHistoryTab::TYPE,
                'config' => [
                    'group_pattern' => '/^meta\b/i',
                    'sector_pattern' => '/^(CENTRO\s+CIR[UÚ]RGICO\s+(GERAL|DA\s+CARDIO)|SRPA\s*-\s*CCG)\b/iu',
                    'months' => 6,
                ],
                'position' => 2,
            ]);
            $dashboard->tabs()->firstOrCreate(['key' => 'urgencia-ortopedica'], [
                'name' => 'Urgência Ortopédica',
                'type' => SectorHistoryTab::TYPE,
                'config' => [
                    'group_pattern' => '/^meta\b/i',
                    'form_ids' => [28, 18],
                    'sector_pattern' => '/^URGENCIA\s+ORTOPEDICA/iu',
                    'months' => 6,
                ],
                'position' => 3,
            ]);

            $position = (int) $dashboard->forms()->max('dashboard_form.position');
            foreach ($forms as $form) {
                $dashboard->forms()->syncWithoutDetaching([$form->id => ['position' => ++$position]]);
            }

            return $dashboard;
        });

        $this->info("Dashboard #{$dashboard->id} \"{$dashboard->name}\" pronto.");
        $this->call('dashboard:form', ['action' => 'list', 'dashboard' => (string) $dashboard->id]);

        return self::SUCCESS;
    }
}
