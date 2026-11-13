<?php

namespace Modules\Formularios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'patient_name' => ['nullable', 'string', 'max:255'],
            'attendance_number' => ['nullable', 'string', 'max:100'],
            'identification' => ['sometimes', 'array'],
            'status' => ['nullable', 'string', 'in:draft,saved'],
            'answers' => ['sometimes', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.value' => ['nullable'],
        ];
    }
}
