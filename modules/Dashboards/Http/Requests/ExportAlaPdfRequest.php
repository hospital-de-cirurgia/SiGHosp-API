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
        ];
    }
}
