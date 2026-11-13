<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FormVisibilityRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'match_type' => $this->match_type,
            'match_value' => $this->match_value,
            'effect' => $this->effect,
            'position' => $this->position,
            'active' => $this->active,
            'question_ids' => $this->when(
                $this->relationLoaded('questions'),
                fn () => $this->resource->questionIds(),
            ),
        ];
    }
}
