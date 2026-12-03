<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\JenisPelanggaranIndexRequest;
use App\Http\Requests\StoreJenisPelanggaranRequest;
use App\Http\Requests\UpdateJenisPelanggaranRequest;
use App\Http\Resources\JenisPelanggaranResource;
use App\Services\JenisPelanggaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JenisPelanggaranController extends Controller
{
    public function __construct(private JenisPelanggaranService $jenisPelanggaranService) {}

    public function index(JenisPelanggaranIndexRequest $request): JsonResponse
    {
        $items = $this->jenisPelanggaranService->list($request->validated());

        return response()->json([
            'data' => JenisPelanggaranResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(int $jenis_pelanggaran): JenisPelanggaranResource
    {
        return new JenisPelanggaranResource($this->jenisPelanggaranService->find($jenis_pelanggaran));
    }

    public function store(StoreJenisPelanggaranRequest $request): JsonResponse
    {
        $jenis = $this->jenisPelanggaranService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return JenisPelanggaranResource::make($jenis)->response()->setStatusCode(201);
    }

    public function update(UpdateJenisPelanggaranRequest $request, int $jenis_pelanggaran): JenisPelanggaranResource
    {
        $updated = $this->jenisPelanggaranService->update(
            $this->jenisPelanggaranService->find($jenis_pelanggaran),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new JenisPelanggaranResource($updated);
    }

    public function destroy(Request $request, int $jenis_pelanggaran): JsonResponse|JenisPelanggaranResource
    {
        $jenis = $this->jenisPelanggaranService->find($jenis_pelanggaran);
        $wasDeactivated = $this->jenisPelanggaranService->delete(
            $jenis,
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        if ($wasDeactivated) {
            return new JenisPelanggaranResource($this->jenisPelanggaranService->find($jenis_pelanggaran));
        }

        return response()->json()->setStatusCode(204);
    }
}
