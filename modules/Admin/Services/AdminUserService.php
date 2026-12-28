<?php

namespace Modules\Admin\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminUserService
{
    /**
     * @param  array{q?: string, role?: string, module?: string, per_page?: int}  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = User::query()->with(['roles', 'modules', 'forms', 'sector', 'managedSectors'])->orderBy('name');

        if (! empty($filters['q'])) {
            $term = '%'.mb_strtolower(trim((string) $filters['q'])).'%';
            $query->where(function ($builder) use ($term): void {
                $builder->whereRaw('LOWER(name) like ?', [$term])
                    ->orWhereRaw('LOWER(username) like ?', [$term])
                    ->orWhereRaw('LOWER(email) like ?', [$term]);
            });
        }

        if (! empty($filters['role'])) {
            $slug = (string) $filters['role'];
            $query->whereHas('roles', fn ($builder) => $builder->where('slug', $slug));
        }

        if (! empty($filters['module'])) {
            $module = (string) $filters['module'];
            $query->whereHas('modules', fn ($builder) => $builder->where('module', $module));
        }

        return $query->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 20))));
    }

    /**
     * @param  array{name: string, username: string, email?: string|null, password: string, role: string, modules: list<string>, sector_id?: int, managed_sector_ids?: list<int>, form_ids?: list<int>}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data['name'], 'sector_id' => $data['sector_id'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
            ]);

            $this->syncAccess($user, $data['role'], $data['modules']);
            if (array_key_exists('managed_sector_ids', $data)) {
                $user->managedSectors()->sync($data['managed_sector_ids']);
            }
            if (array_key_exists('form_ids', $data)) {
                $this->syncForms($user, $data['form_ids']);
            }

            return $user->fresh(['roles', 'modules', 'forms', 'sector', 'managedSectors']) ?? $user;
        });
    }

    /**
     * @param  array{name?: string, username?: string, email?: string|null, password?: string|null, role?: string, modules?: list<string>, sector_id?: int, managed_sector_ids?: list<int>, form_ids?: list<int>}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $payload = [];
            foreach (['name', 'username', 'email', 'sector_id'] as $field) {
                if (array_key_exists($field, $data)) {
                    $payload[$field] = $data[$field];
                }
            }
            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
            }
            if ($payload !== []) {
                $user->fill($payload)->save();
            }

            if (isset($data['role']) || isset($data['modules'])) {
                $role = $data['role'] ?? ($user->roleSlugs()[0] ?? Role::OPERATOR);
                $modules = $data['modules'] ?? $user->moduleIds();
                $this->syncAccess($user, $role, $modules);
            }

            if (array_key_exists('managed_sector_ids', $data)) {
                $user->managedSectors()->sync($data['managed_sector_ids']);
            }
            if (array_key_exists('form_ids', $data)) {
                $this->syncForms($user, $data['form_ids']);
            }

            $user->forgetPermissionCache();

            return $user->fresh(['roles', 'modules', 'forms', 'sector', 'managedSectors']) ?? $user;
        });
    }

    /**
     * @param  list<string>  $modules
     */
    private function syncAccess(User $user, string $roleSlug, array $modules): void
    {
        $role = Role::query()->where('slug', $roleSlug)->first();
        if ($role === null) {
            throw ValidationException::withMessages(['role' => 'Papel inválido.']);
        }

        $user->roles()->sync([$role->id]);

        $allowed = array_values(array_unique(array_filter($modules, fn ($module) => is_string($module) && $module !== '' && $module !== 'admin')));
        $user->modules()->whereNotIn('module', $allowed)->delete();
        foreach ($allowed as $module) {
            $user->modules()->firstOrCreate(['module' => $module]);
        }

        // Administradores enxergam o módulo admin automaticamente (sem gravar em user_modules).
        $user->forgetPermissionCache();
    }

    /**
     * @param  list<int|string>  $formIds
     */
    private function syncForms(User $user, array $formIds): void
    {
        $user->forms()->sync(array_values(array_unique(array_map('intval', $formIds))));
    }
}
