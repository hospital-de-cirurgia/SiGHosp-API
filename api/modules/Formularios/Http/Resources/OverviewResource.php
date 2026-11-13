<?php

namespace Modules\Formularios\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{recent: mixed, last_draft: mixed, summary: array<string, int>} $resource
 */
class OverviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = is_array($this->resource) ? $this->resource : [];

        return [
            'recent' => EvaluationResource::collection($data['recent'] ?? [])->resolve(),
            'last_draft' => ($data['last_draft'] ?? null)
                ? (new EvaluationResource($data['last_draft']))->resolve()
                : null,
            'summary' => $data['summary'] ?? [],
        ];
    }
}
