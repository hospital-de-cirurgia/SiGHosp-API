<?php

namespace Modules\Dashboards\Listeners;

use App\Service\V1\EventPublisher;
use Modules\Dashboards\Events\IndicatorsPublished;

class NotifyIndicatorsPublished
{
    public function __construct(private readonly EventPublisher $publisher) {}

    public function handle(IndicatorsPublished $event): void
    {
        $dashboard = $event->dashboard;
        $this->publisher->automatic(
            code: IndicatorsPublished::codeFor($event->revision),
            source: $dashboard->id.':'.$event->month.':'.$event->revision,
            actor: $event->actor,
            userIds: collect($event->recipientIds),
            variables: [
                '{dashboard}' => $dashboard->name,
                '{competencia}' => substr($event->month, 5).'/'.substr($event->month, 0, 4),
                '{revisao}' => (string) $event->revision,
            ],
            action: ['screen' => 'dashboard', 'dashboard_id' => $dashboard->id, 'month' => $event->month, 'revision' => $event->revision],
            month: $event->month,
        );
    }
}
