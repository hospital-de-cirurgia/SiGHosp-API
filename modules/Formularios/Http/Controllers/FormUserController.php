<?php

namespace Modules\Formularios\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Formularios\Http\Requests\SyncFormUsersRequest;
use Modules\Formularios\Http\Resources\FormUserResource;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Services\FormService;

class FormUserController extends Controller
{
    public function index(Form $form, FormService $forms)
    {
        $this->authorize('syncUsers', $form);

        return response()->json([
            'data' => FormUserResource::collection($forms->users($form)),
        ]);
    }

    public function sync(SyncFormUsersRequest $request, Form $form, FormService $forms)
    {
        $this->authorize('syncUsers', $form);

        $users = $forms->syncUsers($form, $request->validated('user_ids'));

        return response()->json([
            'success' => true,
            'message' => 'Usuários do formulário atualizados.',
            'data' => FormUserResource::collection($users),
        ]);
    }
}
