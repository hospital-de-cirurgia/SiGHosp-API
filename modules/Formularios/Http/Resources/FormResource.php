<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FormResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'presentation' => $this->presentation,
            'active' => $this->active,
            'identification' => $this->resource->identificationFields(),
            'identification_fields' => FormIdentificationFieldResource::collection($this->whenLoaded('identificationFieldDefs')),
            'sector' => $this->whenLoaded('sector', fn () => new SectorResource($this->sector)),
            'sector_ids' => $this->whenLoaded('allowedSectors', fn () => $this->resource->allowedSectorIds()),
            'user_ids' => $this->whenLoaded('users', fn () => $this->users->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
            'questions_count' => $this->whenCounted('questions'),
            'evaluations_count' => $this->whenCounted('evaluations'),
            'sectors_count' => $this->whenCounted('allowedSectors'),
            'questions' => QuestionResource::collection($this->whenLoaded('questions')),
            'visibility_rules' => FormVisibilityRuleResource::collection($this->whenLoaded('visibilityRules')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
