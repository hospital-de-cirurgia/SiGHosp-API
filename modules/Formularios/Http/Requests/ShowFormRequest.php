<?php

namespace Modules\Formularios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShowFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'known' => ['nullable', 'string', 'max:64'],
        ];
    }
}
