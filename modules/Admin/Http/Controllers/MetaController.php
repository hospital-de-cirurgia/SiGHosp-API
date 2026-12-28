<?php

namespace Modules\Admin\Http\Controllers;

use App\Auth\Permissions;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Modules\ModuleRegistry;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;

class MetaController extends Controller
{
    public function __invoke(ModuleRegistry $modules)
    {
        $roles = Role::query()->with('permissions:id,key')->orderBy('name')->get(['id', 'name', 'slug', 'description']);
        $permissionRows = Permission::query()->orderBy('module')->orderBy('key')->get(['id', 'module', 'key', 'name']);
        $known = collect(Permissions::all());
        $forms = Form::query()->orderBy('name')->get(['id', 'name', 'active']);

        return response()->json([
            'data' => [
                'roles' => $roles->map(fn (Role $role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'description' => $role->description,
                    'permissions' => $role->permissions->pluck('key')->values()->all(),
                ])->all(),
                'permissions' => $permissionRows
                    ->filter(fn (Permission $permission): bool => $known->contains($permission->key))
                    ->map(fn (Permission $permission): array => [
                        'id' => $permission->id,
                        'module' => $permission->module,
                        'key' => $permission->key,
                        'name' => $permission->name,
                    ])
                    ->values()
                    ->all(),
                'modules' => collect($modules->enabled())
                    ->reject(fn (array $module, string $id): bool => $id === 'admin')
                    ->map(fn (array $module, string $id): array => [
                        'id' => $id,
                        'name' => $module['name'],
                        'description' => $module['description'] ?? null,
                        'icon' => $module['icon'] ?? null,
                    ])
                    ->values()
                    ->all(),
                'sectors' => Sector::query()->orderBy('name')->get(['id', 'name', 'active']),
                'forms' => $forms->map(fn (Form $form): array => [
                    'id' => (int) $form->id,
                    'name' => $form->name,
                    'active' => (bool) $form->active,
                ])->all(),
            ],
        ]);
    }
}
