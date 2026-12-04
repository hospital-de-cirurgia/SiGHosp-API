<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Formularios\Models\Question;

class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'text' => $this->text,
            'icon_url' => $this->icon_url,
            'group_name' => $this->group_name,
            'group_name_slim' => $this->group_name_slim,
            'group_type' => $this->group_type,
            'behavior' => $this->group_type === Question::GROUP_TYPE_RISK && $this->input_type === 'checkbox' && $this->resource->relationLoaded('options') && $this->options->isEmpty() ? 'risk_gate' : null,
            'input_type' => $this->input_type,
            'required' => $this->required,
            'generates_indicator' => $this->generates_indicator,
            'position' => $this->position,
            'active' => $this->deleted_at === null,
            'options' => QuestionOptionResource::collection($this->whenLoaded('options')),
        ];
    }
}
