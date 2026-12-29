<?php

use Modules\Admin\Providers\AdminServiceProvider;
use Modules\Comunicacao\Providers\ComunicacaoServiceProvider;
use Modules\Dashboards\Providers\DashboardsServiceProvider;
use Modules\Formularios\Providers\FormulariosServiceProvider;

return [
    'admin' => [
        'name' => 'Administração',
        'description' => 'Contas de acesso, papéis e permissões',
        'icon' => 'shield',
        'prefix' => 'admin',
        'provider' => AdminServiceProvider::class,
        'enabled' => (bool) env('MODULE_ADMIN_ENABLED', true),
    ],
    'comunicacao' => [
        'name' => 'Comunicação',
        'description' => 'Comunicados, envios e eventos automáticos',
        'icon' => 'bell',
        'prefix' => 'comunicacao',
        'provider' => ComunicacaoServiceProvider::class,
        'enabled' => (bool) env('MODULE_COMUNICACAO_ENABLED', true),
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
];
