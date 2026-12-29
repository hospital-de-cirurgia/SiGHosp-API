<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveReleaseRequest;
use App\Service\V1\AppReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManageReleaseController extends Controller
{
    public function __construct(private readonly AppReleaseService $releases) {}

    public function index(): JsonResponse
    {
        $releases = DB::table('app_releases')->orderByDesc('version_code')->paginate(20);
        $releases->through(fn (object $row): object => $this->releases->decode($row));

        return response()->json($releases);
    }

    public function store(SaveReleaseRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->releases->draft($request->user(), $request->validated())], 201);
    }

    public function update(SaveReleaseRequest $request, int $release): JsonResponse
    {
        return response()->json(['data' => $this->releases->draft($request->user(), $request->validated(), $release)]);
    }

    public function publish(Request $request, int $release): JsonResponse
    {
        $request->validate(['notify' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->releases->publish($release, $request->user(), $request->boolean('notify', true))]);
    }

    public function withdraw(Request $request, int $release): JsonResponse
    {
        return response()->json(['data' => $this->releases->withdraw($release, $request->user())]);
    }
}
