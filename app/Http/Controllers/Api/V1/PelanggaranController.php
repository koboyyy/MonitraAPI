<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PelanggaranIndexRequest;
use App\Http\Requests\StorePelanggaranRequest;
use App\Http\Requests\UpdatePelanggaranRequest;
use App\Http\Resources\PelanggaranResource;
use App\Services\PelanggaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PelanggaranController extends Controller
{
    public function __construct(private PelanggaranService $pelanggaranService) {}

    public function index(PelanggaranIndexRequest $request): JsonResponse
    {
        $items = $this->pelanggaranService->list($request->validated(), $request->user());

        return response()->json([
            'data' => PelanggaranResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(Request $request, int $pelanggaran): PelanggaranResource
    {
        return new PelanggaranResource($this->pelanggaranService->find($pelanggaran, $request->user()));
    }

    public function store(StorePelanggaranRequest $request): JsonResponse
    {
        $record = $this->pelanggaranService->create(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return PelanggaranResource::make($record)->response()->setStatusCode(201);
    }

    public function update(UpdatePelanggaranRequest $request, int $pelanggaran): PelanggaranResource
    {
        $record = $this->pelanggaranService->find($pelanggaran, $request->user());

        return new PelanggaranResource($this->pelanggaranService->update(
            $record,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function destroy(Request $request, int $pelanggaran): JsonResponse
    {
        $record = $this->pelanggaranService->find($pelanggaran, $request->user());
        $this->pelanggaranService->delete(
            $record,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json()->setStatusCode(204);
    }
}
