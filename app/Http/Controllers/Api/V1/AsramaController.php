<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterIndexRequest;
use App\Http\Requests\StoreAsramaRequest;
use App\Http\Requests\UpdateAsramaRequest;
use App\Http\Resources\AsramaResource;
use App\Services\AsramaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AsramaController extends Controller
{
    public function __construct(private AsramaService $asramaService) {}

    public function index(MasterIndexRequest $request): JsonResponse
    {
        $asramas = $this->asramaService->list($request->validated());

        return response()->json([
            'data' => AsramaResource::collection($asramas)->resolve($request),
            'meta' => [
                'page' => $asramas->currentPage(),
                'per_page' => $asramas->perPage(),
                'total' => $asramas->total(),
            ],
        ]);
    }

    public function store(StoreAsramaRequest $request): JsonResponse
    {
        $asrama = $this->asramaService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return AsramaResource::make($asrama)->response()->setStatusCode(201);
    }

    public function show(int $asrama): AsramaResource
    {
        return new AsramaResource($this->asramaService->find($asrama));
    }

    public function update(UpdateAsramaRequest $request, int $asrama): AsramaResource
    {
        $updated = $this->asramaService->update(
            $this->asramaService->find($asrama),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new AsramaResource($updated);
    }

    public function destroy(Request $request, int $asrama): JsonResponse
    {
        $this->asramaService->delete(
            $this->asramaService->find($asrama),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['message' => __('api.data_induk.deleted')]]);
    }
}
