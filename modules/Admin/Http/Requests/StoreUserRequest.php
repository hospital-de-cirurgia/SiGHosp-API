<?php

namespace Modules\Admin\Http\Requests;

use App\Models\Role;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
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
        $moduleIds = array_keys(array_filter(
            $modules->enabled(),
            fn (array $module, string $id): bool => $id !== 'admin',
            ARRAY_FILTER_USE_BOTH,
        ));

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique('users', 'username')],
            'email' => ['nullable', 'email', 'max:254', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'role' => ['required', 'string', Rule::in([Role::ADMIN, Role::OPERATOR])],
            'modules' => ['required', 'array'],
            'modules.*' => ['string', Rule::in($moduleIds)],
            'form_ids' => ['sometimes', 'array'],
            'form_ids.*' => ['integer', 'distinct', Rule::exists('forms', 'id')->whereNull('deleted_at')],
        ];
    }
}
