<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\JenisKegiatanIndexRequest;
use App\Http\Requests\StoreJenisKegiatanRequest;
use App\Http\Requests\UpdateJenisKegiatanRequest;
use App\Http\Resources\JenisKegiatanResource;
use App\Services\JenisKegiatanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JenisKegiatanController extends Controller
{
    public function __construct(private JenisKegiatanService $jenisKegiatanService) {}

    public function index(JenisKegiatanIndexRequest $request): JsonResponse
    {
        $kinds = $this->jenisKegiatanService->list($request->validated());

        return response()->json([
            'data' => JenisKegiatanResource::collection($kinds)->resolve($request),
            'meta' => [
                'page' => $kinds->currentPage(),
                'per_page' => $kinds->perPage(),
                'total' => $kinds->total(),
            ],
        ]);
    }

    public function show(int $jenis_kegiatan): JenisKegiatanResource
    {
        return new JenisKegiatanResource($this->jenisKegiatanService->find($jenis_kegiatan));
    }

    public function store(StoreJenisKegiatanRequest $request): JsonResponse
    {
        $kind = $this->jenisKegiatanService->create(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return JenisKegiatanResource::make($kind)->response()->setStatusCode(201);
    }

    public function update(UpdateJenisKegiatanRequest $request, int $jenis_kegiatan): JenisKegiatanResource
    {
        $kind = $this->jenisKegiatanService->update(
            $this->jenisKegiatanService->find($jenis_kegiatan),
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return new JenisKegiatanResource($kind);
    }

    public function destroy(Request $request, int $jenis_kegiatan): JsonResponse|JenisKegiatanResource
    {
        $kind = $this->jenisKegiatanService->find($jenis_kegiatan);
        $wasDeactivated = $this->jenisKegiatanService->delete(
            $kind,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        if ($wasDeactivated) {
            return new JenisKegiatanResource($this->jenisKegiatanService->find($jenis_kegiatan));
        }

        return response()->json()->setStatusCode(204);
    }
}
