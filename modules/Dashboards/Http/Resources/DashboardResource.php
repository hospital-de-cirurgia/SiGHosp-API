<?php

namespace Modules\Dashboards\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'can_publish_indicators' => $request->user()->can('publishIndicators', $this->resource),
            'description' => $this->description,
            'forms' => $this->whenLoaded('forms', fn () => $this->forms->map(fn ($form) => [
                'id' => $form->id,
                'name' => $form->name,
                'goal' => $form->pivot->goal,
            ])->values()->all()),
            'tabs' => $this->whenLoaded('tabs', fn () => $this->tabs->map(fn ($tab) => [
                'key' => $tab->key,
                'name' => $tab->name,
                'type' => $tab->type,
            ])->values()->all()),
        ];
    }
}
