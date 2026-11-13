<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FormIdentificationFieldResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'label' => $this->label,
            'input_type' => $this->input_type,
            'required' => (bool) $this->required,
            'position' => (int) $this->position,
            'col_size' => $this->col_size,
            'placeholder' => $this->placeholder,
            'icon' => $this->icon,
            'options_source' => $this->options_source,
            'option_ids' => $this->option_ids ?? [],
            'options' => $this->options ?? [],
            'maps_to' => $this->maps_to,
        ];
    }
}
