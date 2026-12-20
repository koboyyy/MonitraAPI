<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\JenisTagihanIndexRequest;
use App\Http\Requests\StoreJenisTagihanRequest;
use App\Http\Requests\UpdateJenisTagihanRequest;
use App\Http\Resources\JenisTagihanResource;
use App\Services\JenisTagihanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JenisTagihanController extends Controller
{
    public function __construct(private JenisTagihanService $jenisTagihanService) {}

    public function index(JenisTagihanIndexRequest $request): JsonResponse
    {
        $jenisTagihans = $this->jenisTagihanService->list($request->validated());

        return response()->json([
            'data' => JenisTagihanResource::collection($jenisTagihans)->resolve($request),
            'meta' => [
                'page' => $jenisTagihans->currentPage(),
                'per_page' => $jenisTagihans->perPage(),
                'total' => $jenisTagihans->total(),
            ],
        ]);
    }

    public function show(int $jenisTagihan): JenisTagihanResource
    {
        return new JenisTagihanResource($this->jenisTagihanService->find($jenisTagihan));
    }

    public function store(StoreJenisTagihanRequest $request): JsonResponse
    {
        $jenisTagihan = $this->jenisTagihanService->create(
            $request->validated(),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return JenisTagihanResource::make($jenisTagihan)->response()->setStatusCode(201);
    }

    public function update(UpdateJenisTagihanRequest $request, int $jenisTagihan): JenisTagihanResource
    {
        $updated = $this->jenisTagihanService->update(
            $this->jenisTagihanService->find($jenisTagihan),
            $request->validated(),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new JenisTagihanResource($updated);
    }

    public function destroy(Request $request, int $jenisTagihan): JenisTagihanResource
    {
        $deactivated = $this->jenisTagihanService->deactivate(
            $this->jenisTagihanService->find($jenisTagihan),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new JenisTagihanResource($deactivated);
    }
}
