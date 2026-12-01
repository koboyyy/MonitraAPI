<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterIndexRequest;
use App\Http\Requests\StoreKelasRequest;
use App\Http\Requests\UpdateKelasRequest;
use App\Http\Resources\KelasResource;
use App\Services\KelasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KelasController extends Controller
{
    public function __construct(private KelasService $kelasService) {}

    public function index(MasterIndexRequest $request): JsonResponse
    {
        $kelas = $this->kelasService->list($request->validated());

        return response()->json([
            'data' => KelasResource::collection($kelas)->resolve($request),
            'meta' => [
                'page' => $kelas->currentPage(),
                'per_page' => $kelas->perPage(),
                'total' => $kelas->total(),
            ],
        ]);
    }

    public function store(StoreKelasRequest $request): JsonResponse
    {
        $kelas = $this->kelasService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return KelasResource::make($kelas)->response()->setStatusCode(201);
    }

    public function show(int $kelas): KelasResource
    {
        return new KelasResource($this->kelasService->find($kelas));
    }

    public function update(UpdateKelasRequest $request, int $kelas): KelasResource
    {
        $updated = $this->kelasService->update(
            $this->kelasService->find($kelas),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new KelasResource($updated);
    }

    public function destroy(Request $request, int $kelas): JsonResponse
    {
        $this->kelasService->delete(
            $this->kelasService->find($kelas),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['message' => __('api.data_induk.deleted')]]);
    }
}
