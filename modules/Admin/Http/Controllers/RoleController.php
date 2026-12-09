<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Http\Requests\UpdateRolePermissionsRequest;

class RoleController extends Controller
{
    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role)
    {
        abort_if($role->slug === Role::ADMIN, 422, 'O papel administrador já possui todas as permissões.');

        $keys = array_values(array_unique($request->validated('permissions')));
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id')->all();

        DB::transaction(function () use ($role, $ids): void {
            $role->permissions()->sync($ids);
        });

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'permissions' => $role->permissions()->pluck('key')->values()->all(),
            ],
        ]);
    }
}
