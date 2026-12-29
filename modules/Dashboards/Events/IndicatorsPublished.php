<?php

namespace Modules\Dashboards\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Dashboards\Models\Dashboard;

class IndicatorsPublished
{
    use Dispatchable;

    public static function codeFor(int $revision): string
    {
        return $revision === 1 ? 'dashboards.indicators_ready' : 'dashboards.indicators_corrected';
    }

    /** @param list<int> $recipientIds */
    public function __construct(
        public readonly Dashboard $dashboard,
        public readonly User $actor,
        public readonly string $month,
        public readonly int $revision,
        public readonly array $recipientIds,
    ) {}
}
