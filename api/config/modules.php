<?php

use Modules\Dashboards\Providers\DashboardsServiceProvider;
use Modules\Formularios\Providers\FormulariosServiceProvider;


return [
    'formularios' => [
        'name' => 'Formulários',
        'description' => 'Modelos, registros e respostas por setor.',
        'icon' => 'clipboard-check',
        'prefix' => 'formularios',
        'provider' => FormulariosServiceProvider::class,
        'enabled' => (bool) env('MODULE_FORMULARIOS_ENABLED', true),
    ],
    'dashboards' => [
        'name' => 'Dashboards',
        'description' => 'Painéis e indicadores do hospital.',
        'icon' => 'layout-dashboard',
        'prefix' => 'dashboards',
        'provider' => DashboardsServiceProvider::class,
        'enabled' => (bool) env('MODULE_DASHBOARDS_ENABLED', true),
    ],
];
