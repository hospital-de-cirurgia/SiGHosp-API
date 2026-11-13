<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EvaluationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_name' => $this->patient_name,
            'attendance_number' => $this->attendance_number,
            'status' => $this->status === 'draft' ? 'draft' : 'saved',
            'starred' => $this->starred_at !== null,
            'confirmed' => $this->confirmed_at !== null,
            'form' => $this->whenLoaded('form', fn () => new FormResource($this->form)),
            'sector' => $this->whenLoaded('sector', fn () => new SectorResource($this->sector)),
            'answers' => AnswerResource::collection($this->whenLoaded('answers')),
            'identification_values' => $this->whenLoaded('identificationValues', function () {
                return $this->identificationValues->map(fn ($row) => [
                    'field_id' => (int) $row->field_id,
                    'key' => $row->relationLoaded('field') ? $row->field?->key : null,
                    'value' => $row->value,
                ])->values()->all();
            }),
            // Autor enxuto: UserResource puxa modules() e gera N+1 nas listas.
            'author' => $this->whenLoaded('author', function () {
                if (! $this->author) {
                    return null;
                }

                return [
                    'id' => $this->author->id,
                    'name' => $this->author->name,
                    'email' => $this->author->email,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
