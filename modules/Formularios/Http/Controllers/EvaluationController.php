<?php

namespace Modules\Formularios\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Dashboards\Support\Conformity;
use Modules\Formularios\Http\Requests\IndexEvaluationRequest;
use Modules\Formularios\Http\Requests\ShowEvaluationRequest;
use Modules\Formularios\Http\Requests\StoreEvaluationRequest;
use Modules\Formularios\Http\Requests\UpdateEvaluationRequest;
use Modules\Formularios\Http\Resources\EvaluationResource;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Services\EvaluationService;
use Modules\Formularios\Support\PaginatorMeta;

class EvaluationController extends Controller
{
    public function index(IndexEvaluationRequest $request, EvaluationService $evaluations)
    {
        $this->authorize('viewAny', Evaluation::class);

        $filters = $request->validated();
        $paginator = $evaluations->paginate($request->user(), $filters);
        $body = [
            'data' => EvaluationResource::collection($paginator->items()),
            'meta' => PaginatorMeta::from($paginator),
        ];
        if (($filters['status'] ?? 'saved') !== 'draft') {
            $body['tally'] = $evaluations->savedTally($request->user(), $filters);
        }

        return response()->json($body);
    }

    public function summary(Request $request, EvaluationService $evaluations)
    {
        $this->authorize('viewAny', Evaluation::class);

        return response()->json([
            'data' => $evaluations->summary($request->user()),
        ]);
    }

    public function show(ShowEvaluationRequest $request, Evaluation $evaluation, EvaluationService $evaluations)
    {
        $evaluation->loadMissing('form');
        $this->authorize('view', $evaluation);

        $evaluation = $evaluations->show($evaluation, $request->validated('known_forms'));

        return response()->json([
            'data' => new EvaluationResource($evaluation),
        ]);
    }

    public function store(StoreEvaluationRequest $request, EvaluationService $evaluations)
    {
        $this->authorize('create', Evaluation::class);

        $evaluation = $evaluations->create($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Avaliação registrada.',
            'data' => new EvaluationResource($evaluation),
            'meta' => ['conformity' => Conformity::forEvaluation($evaluation)],
        ], 201);
    }

    public function update(UpdateEvaluationRequest $request, Evaluation $evaluation, EvaluationService $evaluations)
    {
        $evaluation->loadMissing('form');
        $this->authorize('update', $evaluation);

        $evaluation = $evaluations->update($evaluation, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Avaliação atualizada.',
            'data' => new EvaluationResource($evaluation),
            'meta' => ['conformity' => Conformity::forEvaluation($evaluation)],
        ]);
    }

    public function destroy(Evaluation $evaluation, EvaluationService $evaluations)
    {
        $evaluation->loadMissing('form');
        $this->authorize('delete', $evaluation);

        $evaluations->delete($evaluation);

        return response()->json([
            'success' => true,
            'message' => 'Avaliação excluída.',
            'data' => null,
        ]);
    }

    public function toggleStar(Evaluation $evaluation, EvaluationService $evaluations)
    {
        $evaluation->loadMissing('form');
        $this->authorize('update', $evaluation);

        $evaluation = $evaluations->toggleStar($evaluation);

        return response()->json([
            'success' => true,
            'message' => $evaluation->isStarred() ? 'Avaliação marcada com estrela.' : 'Estrela removida.',
            'data' => new EvaluationResource($evaluation),
        ]);
    }

    public function toggleConfirm(Request $request, Evaluation $evaluation, EvaluationService $evaluations)
    {
        $evaluation->loadMissing('form');
        $this->authorize('update', $evaluation);

        $evaluation = $evaluations->toggleConfirm($evaluation, $request->user());

        return response()->json([
            'success' => true,
            'message' => $evaluation->isConfirmed() ? 'Avaliação confirmada.' : 'Confirmação desfeita.',
            'data' => new EvaluationResource($evaluation),
            'meta' => ['conformity' => Conformity::forEvaluation($evaluation)],
        ]);
    }
}
