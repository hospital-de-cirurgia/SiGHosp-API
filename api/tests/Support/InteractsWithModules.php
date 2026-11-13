<?php

namespace Tests\Support;

use App\Models\Role;
use App\Models\User;
use App\Models\UserModule;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Tabs\GoalsBySectorTab;
use Modules\Dashboards\Tabs\SectorHistoryTab;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;
use Modules\Formularios\Services\FormService;

trait InteractsWithModules
{
    protected function actingAsAdmin(array $modules = ['formularios', 'dashboards']): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::ADMIN);
        $this->grantModules($user, $modules);

        return $user;
    }

    protected function actingAsOperator(array $modules = ['formularios']): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::OPERATOR);
        $this->grantModules($user, $modules);

        return $user;
    }

    /**
     * @param  list<string>  $modules
     */
    protected function grantModules(User $user, array $modules): void
    {
        foreach ($modules as $module) {
            UserModule::query()->firstOrCreate([
                'user_id' => $user->id,
                'module' => $module,
            ]);
        }
    }

    protected function makeSector(string $name = 'ALA TESTE'): Sector
    {
        return Sector::query()->create([
            'name' => $name,
            'active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeForm(User $owner, array $overrides = []): Form
    {
        $payload = array_merge([
            'name' => 'Checklist teste',
            'active' => true,
            'identification' => [
                'patient' => 'optional',
                'sector' => 'optional',
                'attendance' => 'optional',
            ],
            'questions' => [
                [
                    'text' => 'Paciente identificado?',
                    'group_name' => 'Meta 1 - Identificação',
                    'group_name_slim' => 'Meta 1',
                    'input_type' => 'radio',
                    'required' => true,
                    'options' => [
                        ['label' => 'SIM'],
                        ['label' => 'NÃO'],
                        ['label' => 'N/A'],
                    ],
                ],
            ],
        ], $overrides);

        return app(FormService::class)->create($owner, $payload);
    }

    protected function makeDashboard(User $user, Form $form, string $name = 'Painel NSP'): Dashboard
    {
        $dashboard = Dashboard::query()->create([
            'name' => $name,
            'description' => 'Painel de teste',
            'active' => true,
        ]);

        $dashboard->tabs()->create([
            'key' => 'geral',
            'name' => 'Geral',
            'type' => GoalsBySectorTab::TYPE,
            'config' => ['group_pattern' => '/^meta\b/i'],
            'position' => 0,
        ]);
        $dashboard->tabs()->create([
            'key' => 'alas',
            'name' => 'Alas',
            'type' => SectorHistoryTab::TYPE,
            'config' => [
                'group_pattern' => '/^meta\b/i',
                'sector_pattern' => '/^ALA\b/i',
                'months' => 6,
            ],
            'position' => 1,
        ]);

        $dashboard->forms()->attach($form->id, ['position' => 1, 'goal' => null]);
        $dashboard->users()->attach($user->id);

        return $dashboard->fresh(['forms', 'tabs']);
    }
}
