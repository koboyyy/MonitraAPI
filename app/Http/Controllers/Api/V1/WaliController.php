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
use App\Services\AuditService;
use App\Services\Dashboard\RingkasanSantriService;
use App\Services\Laporan\LaporanFilterValidator;
use App\Services\Laporan\LaporanMetadataHelper;
use App\Services\Laporan\LaporanRegistry;
use App\Services\Laporan\LaporanRenderer;
use App\Services\SantriAccessService;
use App\Services\SantriService;
use App\Services\WaliService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WaliController extends Controller
{
    public function __construct(
        private WaliService $waliService,
        private SantriService $santriService,
        private SantriAccessService $santriAccessService,
        private RingkasanSantriService $ringkasanSantriService,
        private LaporanRegistry $laporanRegistry,
        private LaporanFilterValidator $laporanFilterValidator,
        private LaporanRenderer $laporanRenderer,
        private LaporanMetadataHelper $laporanMetadataHelper,
        private AuditService $auditService,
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

    public function ringkasanExport(Request $request, int $santri): Response|BinaryFileResponse
    {
        $this->ownedSantri($request, $santri);
        $validated = $this->laporanFilterValidator->validateWaliRingkasan($request->query());

        $laporan = $this->laporanRegistry->get('LP-08');
        $filter = [
            'santri_id' => $santri,
            'dari' => $validated['dari'],
            'sampai' => $validated['sampai'],
        ];

        if ($validated['format'] === 'xlsx') {
            $result = $this->laporanRenderer->toXlsx($laporan, $filter, $request->user(), true);

            $this->auditService->log(
                (int) $request->user()->id,
                'export',
                'laporan',
                $laporan->kode(),
                null,
                [
                    'kode' => $laporan->kode(),
                    'format' => 'xlsx',
                    'filter' => $this->laporanMetadataHelper->activeFilter($filter),
                    'jumlah_baris' => $result['jumlah_baris'],
                ],
                $request->ip(),
                $request->userAgent(),
            );

            return $result['response'];
        }

        $result = $this->laporanRenderer->toPdf($laporan, $filter, $request->user(), true);

        $this->auditService->log(
            (int) $request->user()->id,
            'export',
            'laporan',
            $laporan->kode(),
            null,
            [
                'kode' => $laporan->kode(),
                'format' => 'pdf',
                'filter' => $this->laporanMetadataHelper->activeFilter($filter),
                'jumlah_baris' => $result['jumlah_baris'],
            ],
            $request->ip(),
            $request->userAgent(),
        );

        return response($result['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
        ]);
    }

    private function ownedSantri(Request $request, int $santriId): Santri
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        return $this->santriService->findForWali($santriId);
    }
}
