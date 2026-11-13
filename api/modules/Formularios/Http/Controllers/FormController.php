<?php

namespace Modules\Formularios\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Formularios\Http\Requests\IndexFormRequest;
use Modules\Formularios\Http\Requests\ShowFormRequest;
use Modules\Formularios\Http\Requests\StoreFormRequest;
use Modules\Formularios\Http\Requests\UpdateFormRequest;
use Modules\Formularios\Http\Resources\FormResource;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Services\FormService;
use Modules\Formularios\Support\PaginatorMeta;

class FormController extends Controller
{
    public function index(IndexFormRequest $request, FormService $forms)
    {
        $this->authorize('viewAny', Form::class);

        $paginator = $forms->paginate($request->user(), $request->validated());

        return response()->json([
            'data' => FormResource::collection($paginator->items()),
            'meta' => PaginatorMeta::from($paginator),
        ]);
    }

    public function summary(Request $request, FormService $forms)
    {
        $this->authorize('viewAny', Form::class);

        return response()->json([
            'data' => $forms->summary($request->user()),
        ]);
    }

    /** `known=updated_at` devolve só `unchanged` quando a cópia do app ainda vale. */
    public function show(ShowFormRequest $request, Form $form, FormService $forms)
    {
        $this->authorize('view', $form);

        $result = $forms->show($form, $request->validated('known'));
        if ($result['unchanged']) {
            return response()->json(['data' => null, 'unchanged' => true]);
        }

        return response()->json([
            'data' => new FormResource($result['form']),
        ]);
    }

    public function store(StoreFormRequest $request, FormService $forms)
    {
        $this->authorize('create', Form::class);

        $form = $forms->create($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Formulário criado.',
            'data' => new FormResource($form),
        ], 201);
    }

    public function update(UpdateFormRequest $request, Form $form, FormService $forms)
    {
        $this->authorize('update', $form);

        $form = $forms->update($form, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Formulário atualizado.',
            'data' => new FormResource($form),
        ]);
    }

    public function destroy(Form $form, FormService $forms)
    {
        $this->authorize('delete', $form);

        $forms->delete($form);

        return response()->json([
            'success' => true,
            'message' => 'Formulário excluído.',
            'data' => null,
        ]);
    }
}
