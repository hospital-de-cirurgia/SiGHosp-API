<?php

namespace Modules\Dashboards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExportAlaPdfRequest extends FormRequest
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
            'goals' => ['nullable', 'array', 'max:20'],
            'goals.*' => ['string', 'max:100'],
        ];
    }
}
