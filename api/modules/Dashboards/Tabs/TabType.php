<?php

namespace Modules\Dashboards\Tabs;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Models\DashboardTab;

interface TabType
{
    /**
     * @return array<string, mixed>
     */
    public function build(Dashboard $dashboard, DashboardTab $tab, CarbonInterface $from, CarbonInterface $to, Request $request): array;
}
