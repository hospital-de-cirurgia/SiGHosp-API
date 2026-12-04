<?php

namespace Modules\Dashboards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DashboardTabRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sector_id' => ['nullable', 'integer'],
            'sector_ids' => ['nullable', 'array', 'max:50'],
            'sector_ids.*' => ['integer'],
            'goal' => ['nullable', 'string', 'max:100'],
        ];
    }
}
