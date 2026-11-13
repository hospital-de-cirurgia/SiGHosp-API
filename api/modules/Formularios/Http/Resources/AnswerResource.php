<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnswerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $value = $this->value;
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return [
            'question_id' => $this->question_id,
            'value' => is_array($decoded) ? $decoded : $value,
        ];
    }
}
