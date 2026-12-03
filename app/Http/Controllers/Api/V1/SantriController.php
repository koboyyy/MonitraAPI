<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\SantriTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\SantriImportRequest;
use App\Http\Requests\SantriIndexRequest;
use App\Http\Requests\StoreSantriRequest;
use App\Http\Requests\UpdateSantriRequest;
use App\Http\Resources\SantriResource;
use App\Http\Resources\SantriSummaryResource;
use App\Services\Dashboard\RingkasanSantriService;
use App\Services\SantriImportService;
use App\Services\SantriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SantriController extends Controller
{
    public function __construct(
        private SantriService $santriService,
        private SantriImportService $santriImportService,
        private RingkasanSantriService $ringkasanSantriService,
    ) {}

    public function index(SantriIndexRequest $request): JsonResponse
    {
        $santri = $this->santriService->list($request->validated(), $request->user());

        return response()->json([
            'data' => SantriResource::collection($santri)->resolve($request),
            'meta' => [
                'page' => $santri->currentPage(),
                'per_page' => $santri->perPage(),
                'total' => $santri->total(),
            ],
        ]);
    }

    public function store(StoreSantriRequest $request): JsonResponse
    {
        $santri = $this->santriService->create(
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return SantriResource::make($santri)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $santri): SantriResource
    {
        return new SantriResource($this->santriService->find($santri, $request->user()));
    }

    public function update(UpdateSantriRequest $request, int $santri): SantriResource
    {
        $updated = $this->santriService->update(
            $this->santriService->find($santri, $request->user()),
            $request->validated(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new SantriResource($updated);
    }

    public function destroy(Request $request, int $santri): SantriResource
    {
        $archived = $this->santriService->archive(
            $this->santriService->find($santri, $request->user()),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new SantriResource($archived);
    }

    public function summary(Request $request, int $santri): SantriSummaryResource
    {
        return new SantriSummaryResource(
            $this->ringkasanSantriService->bangunUntukPengurus($santri, $request->user()),
        );
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new SantriTemplateExport, 'template-santri.xlsx');
    }

    public function import(SantriImportRequest $request): JsonResponse
    {
        $result = $this->santriImportService->import(
            $request->file('file'),
            $request->boolean('preview'),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => $result]);
    }
}
