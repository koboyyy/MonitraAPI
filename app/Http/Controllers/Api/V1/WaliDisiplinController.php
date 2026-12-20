<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SantriPoinRequest;
use App\Http\Requests\WaliPelanggaranIndexRequest;
use App\Http\Requests\WaliPembinaanIndexRequest;
use App\Http\Resources\AmbangPoinResource;
use App\Http\Resources\WaliPelanggaranResource;
use App\Http\Resources\WaliPembinaanResource;
use App\Models\Santri;
use App\Services\PelanggaranService;
use App\Services\PembinaanService;
use App\Services\PoinService;
use App\Services\SantriAccessService;
use App\Services\SantriService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaliDisiplinController extends Controller
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private SantriService $santriService,
        private PelanggaranService $pelanggaranService,
        private PembinaanService $pembinaanService,
        private PoinService $poinService,
    ) {}

    public function pelanggaran(WaliPelanggaranIndexRequest $request, int $santri): JsonResponse
    {
        $ownedSantri = $this->ownedSantri($request, $santri);
        $items = $this->pelanggaranService->listForWali($ownedSantri, $request->validated());

        return response()->json([
            'data' => WaliPelanggaranResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function pembinaan(WaliPembinaanIndexRequest $request, int $santri): JsonResponse
    {
        $ownedSantri = $this->ownedSantri($request, $santri);
        $items = $this->pembinaanService->listForWali($ownedSantri, $request->validated());

        return response()->json([
            'data' => WaliPembinaanResource::collection($items)->resolve($request),
            'meta' => [
                'page' => $items->currentPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function poin(SantriPoinRequest $request, int $santri): JsonResponse
    {
        $ownedSantri = $this->ownedSantri($request, $santri);
        $tahunAjaran = $request->validated('tahun_ajaran');
        $summary = $this->poinService->ringkasanSantri(
            (int) $ownedSantri->id,
            $tahunAjaran !== null ? (int) $tahunAjaran : null,
        );

        return response()->json([
            'data' => [
                'santri_id' => $summary['santri_id'],
                'tahun_ajaran' => $summary['tahun_ajaran'],
                'periode' => $summary['periode'],
                'total_poin' => $summary['total_poin'],
                'jumlah_pelanggaran' => $summary['jumlah_pelanggaran'],
                'ambang_tercapai' => $summary['ambang_tercapai'] === null
                    ? null
                    : AmbangPoinResource::make($summary['ambang_tercapai'])->resolve($request),
                'tindakan_disarankan' => $summary['tindakan_disarankan'],
                'status_peringatan' => $summary['status_peringatan'],
                'perlu_pembinaan' => $summary['perlu_pembinaan'],
            ],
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
