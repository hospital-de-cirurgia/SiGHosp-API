<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuestionOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'position' => $this->position,
            'indicator_tone' => $this->indicator_tone,
        ];
    }
}
