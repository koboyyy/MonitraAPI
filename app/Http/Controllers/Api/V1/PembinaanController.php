<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PembinaanIndexRequest;
use App\Http\Requests\StorePembinaanRequest;
use App\Http\Requests\UpdatePembinaanRequest;
use App\Http\Resources\PembinaanResource;
use App\Services\PembinaanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PembinaanController extends Controller
{
    public function __construct(private PembinaanService $pembinaanService) {}

    public function index(PembinaanIndexRequest $request): JsonResponse
    {
        $items = $this->pembinaanService->list($request->validated(), $request->user());

        return response()->json([
            'data' => PembinaanResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(Request $request, int $pembinaan): PembinaanResource
    {
        return new PembinaanResource($this->pembinaanService->find($pembinaan, $request->user()));
    }

    public function store(StorePembinaanRequest $request): JsonResponse
    {
        $record = $this->pembinaanService->create(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return PembinaanResource::make($record)->response()->setStatusCode(201);
    }

    public function update(UpdatePembinaanRequest $request, int $pembinaan): PembinaanResource
    {
        $record = $this->pembinaanService->find($pembinaan, $request->user());

        return new PembinaanResource($this->pembinaanService->update(
            $record,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function destroy(Request $request, int $pembinaan): JsonResponse
    {
        $record = $this->pembinaanService->find($pembinaan, $request->user());
        $this->pembinaanService->delete(
            $record,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json()->setStatusCode(204);
    }
}
