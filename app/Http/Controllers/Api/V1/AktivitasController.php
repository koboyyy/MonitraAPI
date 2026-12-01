<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AktivitasIndexRequest;
use App\Http\Requests\StoreAktivitasBulkRequest;
use App\Http\Requests\StoreAktivitasRequest;
use App\Http\Requests\UpdateAktivitasRequest;
use App\Http\Requests\WaliAktivitasIndexRequest;
use App\Http\Resources\AktivitasResource;
use App\Services\AktivitasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AktivitasController extends Controller
{
    public function __construct(private AktivitasService $aktivitasService) {}

    public function index(AktivitasIndexRequest $request): JsonResponse
    {
        $activities = $this->aktivitasService->list($request->validated(), $request->user());

        return response()->json([
            'data' => AktivitasResource::collection($activities)->resolve($request),
            'meta' => [
                'page' => $activities->currentPage(),
                'per_page' => $activities->perPage(),
                'total' => $activities->total(),
            ],
        ]);
    }

    public function show(Request $request, int $aktivitas): AktivitasResource
    {
        return new AktivitasResource($this->aktivitasService->find($aktivitas, $request->user()));
    }

    public function store(StoreAktivitasRequest $request): JsonResponse
    {
        $activity = $this->aktivitasService->create(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return AktivitasResource::make($activity)->response()->setStatusCode(201);
    }

    public function bulk(StoreAktivitasBulkRequest $request): JsonResponse
    {
        $activities = $this->aktivitasService->createBulk(
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                'dibuat' => $activities->count(),
                'aktivitas' => AktivitasResource::collection($activities)->resolve($request),
            ],
        ], 201);
    }

    public function update(UpdateAktivitasRequest $request, int $aktivitas): AktivitasResource
    {
        return new AktivitasResource($this->aktivitasService->update(
            $aktivitas,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    public function destroy(Request $request, int $aktivitas): JsonResponse
    {
        $this->aktivitasService->delete(
            $aktivitas,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json()->setStatusCode(204);
    }

    public function waliIndex(WaliAktivitasIndexRequest $request, int $santri): JsonResponse
    {
        $student = $this->aktivitasService->findForWali($santri, $request->user());
        $activities = $this->aktivitasService->listForWali($student, $request->validated());

        return response()->json([
            'data' => AktivitasResource::collection($activities)->resolve($request),
            'meta' => [
                'page' => $activities->currentPage(),
                'per_page' => $activities->perPage(),
                'total' => $activities->total(),
            ],
        ]);
    }
}
