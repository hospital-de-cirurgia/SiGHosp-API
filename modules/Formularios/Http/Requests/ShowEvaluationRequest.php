<?php

namespace Modules\Formularios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShowEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'known_forms' => ['nullable', 'array'],
            'known_forms.*' => ['nullable', 'string', 'max:64'],
        ];
    }
}
