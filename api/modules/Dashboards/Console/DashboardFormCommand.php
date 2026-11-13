<?php

namespace Modules\Dashboards\Console;

use Illuminate\Console\Command;
use Modules\Dashboards\Console\Concerns\ResolvesRecords;

class DashboardFormCommand extends Command
{
    use ResolvesRecords;

    protected $signature = 'dashboard:form
        {action : attach|detach|list}
        {dashboard : ID ou trecho do nome do dashboard}
        {form? : ID ou trecho do nome do formulário}
        {--goal= : Conta todas as perguntas de escolha do formulário como esta meta satélite (aparece no dashboard, fora do total geral; ex.: "Meta 5 - Higiene das Mãos")}';

    protected $description = 'Vincula, desvincula ou lista os formulários de um dashboard';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        if (! in_array($action, ['attach', 'detach', 'list'], true)) {
            $this->error('Ação deve ser attach, detach ou list.');

            return self::FAILURE;
        }

        $dashboard = $this->resolveDashboard((string) $this->argument('dashboard'));
        if (! $dashboard) {
            return self::FAILURE;
        }

        if ($action !== 'list') {
            $form = $this->resolveForm((string) $this->argument('form'));
            if (! $form) {
                return self::FAILURE;
            }

            if ($action === 'detach') {
                $dashboard->forms()->detach($form->id);
            } else {
                $goal = trim((string) $this->option('goal')) ?: null;
                $current = $dashboard->forms()->whereKey($form->id)->first();
                $position = $current ? $current->pivot->position : (int) $dashboard->forms()->max('dashboard_form.position') + 1;
                $dashboard->forms()->syncWithoutDetaching([$form->id => ['goal' => $goal, 'position' => $position]]);
            }
        }

        $this->info("Formulários do dashboard #{$dashboard->id} \"{$dashboard->name}\":");
        $this->table(['#', 'Formulário', 'Meta'], $dashboard->forms()->get()->map(fn ($form) => [
            $form->id,
            $form->name,
            $form->pivot->goal ?? '(pelos grupos das perguntas)',
        ]));

        return self::SUCCESS;
    }
}
