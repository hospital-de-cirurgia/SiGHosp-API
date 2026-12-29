<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'platform' => ['required', 'in:android'],
            'version' => ['required', 'string', 'max:40', 'regex:/^[0-9][0-9A-Za-z.+-]*$/D'],
            'version_code' => ['required', 'integer', 'between:1,2100000000',
                Rule::unique('app_releases')->where('platform', 'android')->ignore((int) $this->route('release'))],
            'min_version_code' => ['required', 'integer', 'min:0', 'lte:version_code'],
            'download_url' => ['required', 'url:https', 'max:2048'],
            'message' => ['nullable', 'string', 'max:255'],
            'release_notes' => ['present', 'array', 'list', 'max:50'],
            'release_notes.*' => ['required', 'string', 'max:500'],
        ];
    }
}
