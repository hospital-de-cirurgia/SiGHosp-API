<?php

namespace Modules\Admin\Http\Requests;

use App\Models\Role;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ModuleRegistry $modules): array
    {
        $moduleIds = array_keys($modules->enabled());

        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'role' => ['sometimes', 'nullable', 'string', Rule::in([Role::ADMIN, Role::OPERATOR])],
            'module' => ['sometimes', 'nullable', 'string', Rule::in($moduleIds)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
