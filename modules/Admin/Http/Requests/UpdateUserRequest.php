<?php

namespace Modules\Admin\Http\Requests;

use App\Models\Role;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
        $routeUser = $this->route('user');
        $userId = $routeUser instanceof User ? (int) $routeUser->getKey() : (int) $routeUser;
        $moduleIds = array_keys(array_filter(
            $modules->enabled(),
            fn (array $module, string $id): bool => $id !== 'admin',
            ARRAY_FILTER_USE_BOTH,
        ));

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'username' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['sometimes', 'nullable', 'email', 'max:254', Rule::unique('users', 'email')->ignore($userId)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:255'],
            'role' => ['sometimes', 'required', 'string', Rule::in([Role::ADMIN, Role::OPERATOR])],
            'modules' => ['sometimes', 'required', 'array'],
            'modules.*' => ['string', Rule::in($moduleIds)],
            'sector_id' => ['sometimes', 'required', 'integer', Rule::exists('sectors', 'id')->where('active', true)],
            'managed_sector_ids' => ['sometimes', 'array'],
            'managed_sector_ids.*' => ['integer', 'distinct', Rule::exists('sectors', 'id')->where('active', true)],
            'form_ids' => ['sometimes', 'array'],
            'form_ids.*' => ['integer', 'distinct', Rule::exists('forms', 'id')->whereNull('deleted_at')],
        ];
    }
}
