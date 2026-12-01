<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterIndexRequest;
use App\Http\Requests\StoreUstadzRequest;
use App\Http\Requests\UpdateUstadzRequest;
use App\Http\Resources\UstadzResource;
use App\Services\UstadzService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UstadzController extends Controller
{
    public function __construct(private UstadzService $ustadzService) {}

    public function index(MasterIndexRequest $request): JsonResponse
    {
        $ustadzs = $this->ustadzService->list($request->validated());

        return response()->json([
            'data' => UstadzResource::collection($ustadzs)->resolve($request),
            'meta' => [
                'page' => $ustadzs->currentPage(),
                'per_page' => $ustadzs->perPage(),
                'total' => $ustadzs->total(),
            ],
        ]);
    }

    public function store(StoreUstadzRequest $request): JsonResponse
    {
        $result = $this->ustadzService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                ...UstadzResource::make($result['ustadz'])->resolve($request),
                'password_awal' => $result['password_awal'],
            ],
        ], 201);
    }

    public function show(int $ustadz): UstadzResource
    {
        return new UstadzResource($this->ustadzService->find($ustadz));
    }

    public function update(UpdateUstadzRequest $request, int $ustadz): UstadzResource
    {
        $updated = $this->ustadzService->update(
            $this->ustadzService->find($ustadz),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new UstadzResource($updated);
    }

    public function destroy(Request $request, int $ustadz): JsonResponse
    {
        $this->ustadzService->delete(
            $this->ustadzService->find($ustadz),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['message' => __('api.data_induk.deleted')]]);
    }
}
