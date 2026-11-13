<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'text' => $this->text,
            'group_name' => $this->group_name,
            'group_name_slim' => $this->group_name_slim,
            'input_type' => $this->input_type,
            'required' => $this->required,
            'position' => $this->position,
            'active' => $this->deleted_at === null,
            'options' => QuestionOptionResource::collection($this->whenLoaded('options')),
        ];
    }
}
