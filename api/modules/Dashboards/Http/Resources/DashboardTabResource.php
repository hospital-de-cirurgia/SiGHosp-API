<?php

namespace Modules\Dashboards\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Envelope da aba: o payload varia por tipo (`goals_by_sector`, `sector_history`, …).
 *
 * @property array<string, mixed> $resource
 */
class DashboardTabResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return is_array($this->resource) ? $this->resource : [];
    }
}
