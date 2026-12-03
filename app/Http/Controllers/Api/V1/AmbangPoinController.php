<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterIndexRequest;
use App\Http\Requests\StoreAmbangPoinRequest;
use App\Http\Requests\UpdateAmbangPoinRequest;
use App\Http\Resources\AmbangPoinResource;
use App\Services\AmbangPoinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AmbangPoinController extends Controller
{
    public function __construct(private AmbangPoinService $ambangPoinService) {}

    public function index(MasterIndexRequest $request): JsonResponse
    {
        $items = $this->ambangPoinService->list($request->validated());

        return response()->json([
            'data' => AmbangPoinResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(int $ambang_poin): AmbangPoinResource
    {
        return new AmbangPoinResource($this->ambangPoinService->find($ambang_poin));
    }

    public function store(StoreAmbangPoinRequest $request): JsonResponse
    {
        $ambang = $this->ambangPoinService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return AmbangPoinResource::make($ambang)->response()->setStatusCode(201);
    }

    public function update(UpdateAmbangPoinRequest $request, int $ambang_poin): AmbangPoinResource
    {
        $updated = $this->ambangPoinService->update(
            $this->ambangPoinService->find($ambang_poin),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new AmbangPoinResource($updated);
    }

    public function destroy(Request $request, int $ambang_poin): JsonResponse
    {
        $this->ambangPoinService->delete(
            $this->ambangPoinService->find($ambang_poin),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json()->setStatusCode(204);
    }
}
