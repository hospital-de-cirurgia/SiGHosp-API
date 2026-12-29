<?php

use Modules\Admin\Providers\AdminServiceProvider;
use Modules\Dashboards\Providers\DashboardsServiceProvider;
use Modules\Formularios\Providers\FormulariosServiceProvider;
use Modules\Patrimonio\Providers\PatrimonioServiceProvider;

return [
    'admin' => [
        'name' => 'Administração',
        'description' => 'Contas de acesso, papéis e permissões',
        'icon' => 'shield',
        'prefix' => 'admin',
        'provider' => AdminServiceProvider::class,
        'enabled' => (bool) env('MODULE_ADMIN_ENABLED', true),
    ],
    'formularios' => [
        'name' => 'Formulários',
        'description' => 'Avaliações e modelos por setor',
        'icon' => 'clipboard-check',
        'prefix' => 'formularios',
        'provider' => FormulariosServiceProvider::class,
        'enabled' => (bool) env('MODULE_FORMULARIOS_ENABLED', true),
    ],
    'dashboards' => [
        'name' => 'Dashboards',
        'description' => 'Painéis e indicadores',
        'icon' => 'layout-dashboard',
        'prefix' => 'dashboards',
        'provider' => DashboardsServiceProvider::class,
        'enabled' => (bool) env('MODULE_DASHBOARDS_ENABLED', true),
    ],
    'patrimonio' => [
        'name' => 'Patrimônio',
        'description' => 'Gestão de bens do hospital',
        'icon' => 'package',
        'prefix' => 'patrimonio',
        'provider' => PatrimonioServiceProvider::class,
        'enabled' => (bool) env('MODULE_PATRIMONIO_ENABLED', true),
    ],
];
