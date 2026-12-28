<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Modules\Admin\Http\Requests\IndexUserRequest;
use Modules\Admin\Http\Requests\StoreUserRequest;
use Modules\Admin\Http\Requests\UpdateUserRequest;
use Modules\Admin\Http\Resources\AdminUserResource;
use Modules\Admin\Services\AdminUserService;

class UserController extends Controller
{
    public function index(IndexUserRequest $request, AdminUserService $users)
    {
        $paginator = $users->paginate($request->validated());

        return response()->json([
            'data' => AdminUserResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreUserRequest $request, AdminUserService $users)
    {
        $user = $users->create($request->validated());

        return response()->json(['data' => new AdminUserResource($user)], 201);
    }

    public function show(User $user)
    {
        abort_unless(request()->user()?->isAdmin(), 403);
        $user->load(['roles', 'modules', 'forms', 'sector', 'managedSectors']);

        return response()->json(['data' => new AdminUserResource($user)]);
    }

    public function update(UpdateUserRequest $request, User $user, AdminUserService $users)
    {
        $updated = $users->update($user, $request->validated());

        return response()->json(['data' => new AdminUserResource($updated)]);
    }
}
