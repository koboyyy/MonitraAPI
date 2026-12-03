<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterIndexRequest;
use App\Http\Requests\SantriIndexRequest;
use App\Http\Requests\StoreWaliRequest;
use App\Http\Requests\UpdateWaliRequest;
use App\Http\Resources\SantriResource;
use App\Http\Resources\SantriSummaryResource;
use App\Http\Resources\WaliResource;
use App\Models\Santri;
use App\Services\Dashboard\RingkasanSantriService;
use App\Services\SantriAccessService;
use App\Services\SantriService;
use App\Services\WaliService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaliController extends Controller
{
    public function __construct(
        private WaliService $waliService,
        private SantriService $santriService,
        private SantriAccessService $santriAccessService,
        private RingkasanSantriService $ringkasanSantriService,
    ) {}

    public function index(MasterIndexRequest $request): JsonResponse
    {
        $walis = $this->waliService->list($request->validated());

        return response()->json([
            'data' => WaliResource::collection($walis)->resolve($request),
            'meta' => [
                'page' => $walis->currentPage(),
                'per_page' => $walis->perPage(),
                'total' => $walis->total(),
            ],
        ]);
    }

    public function store(StoreWaliRequest $request): JsonResponse
    {
        $result = $this->waliService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                ...WaliResource::make($result['wali'])->resolve($request),
                'password_awal' => $result['password_awal'],
            ],
        ], 201);
    }

    public function show(int $wali): WaliResource
    {
        return new WaliResource($this->waliService->find($wali));
    }

    public function update(UpdateWaliRequest $request, int $wali): WaliResource
    {
        $updated = $this->waliService->update(
            $this->waliService->find($wali),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new WaliResource($updated);
    }

    public function destroy(Request $request, int $wali): JsonResponse
    {
        $this->waliService->delete(
            $this->waliService->find($wali),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['message' => __('api.data_induk.deleted')]]);
    }

    public function santri(SantriIndexRequest $request): JsonResponse
    {
        $santri = $this->santriService->listForWali($request->validated(), $request->user());

        return response()->json([
            'data' => SantriResource::collection($santri)->resolve($request),
            'meta' => [
                'page' => $santri->currentPage(),
                'per_page' => $santri->perPage(),
                'total' => $santri->total(),
            ],
        ]);
    }

    public function santriShow(Request $request, int $santri): SantriResource
    {
        return new SantriResource($this->ownedSantri($request, $santri));
    }

    public function santriSummary(Request $request, int $santri): SantriSummaryResource
    {
        return new SantriSummaryResource(
            $this->ringkasanSantriService->bangunUntukWali($santri, $request->user()),
        );
    }

    private function ownedSantri(Request $request, int $santriId): Santri
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        return $this->santriService->findForWali($santriId);
    }
}
