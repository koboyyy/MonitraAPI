<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PembayaranIndexRequest;
use App\Http\Requests\TagihanIndexRequest;
use App\Http\Requests\TunggakanIndexRequest;
use App\Http\Resources\PembayaranResource;
use App\Http\Resources\TagihanResource;
use App\Http\Resources\TunggakanResource;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Services\KuitansiService;
use App\Services\PembayaranService;
use App\Services\SantriAccessService;
use App\Services\TagihanService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WaliKeuanganController extends Controller
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private TagihanService $tagihanService,
        private PembayaranService $pembayaranService,
        private KuitansiService $kuitansiService,
    ) {}

    public function tagihan(TagihanIndexRequest $request, int $santri): JsonResponse
    {
        $this->assertOwnedSantri($request, $santri);
        $tagihans = $this->tagihanService->listForSantri($santri, $request->validated());

        return response()->json([
            'data' => TagihanResource::collection($tagihans)->resolve($request),
            'meta' => [
                'page' => $tagihans->currentPage(),
                'per_page' => $tagihans->perPage(),
                'total' => $tagihans->total(),
            ],
        ]);
    }

    public function pembayaran(PembayaranIndexRequest $request, int $santri): JsonResponse
    {
        $this->assertOwnedSantri($request, $santri);
        $pembayarans = $this->pembayaranService->listForSantri($santri, $request->validated());

        return response()->json([
            'data' => PembayaranResource::collection($pembayarans)->resolve($request),
            'meta' => [
                'page' => $pembayarans->currentPage(),
                'per_page' => $pembayarans->perPage(),
                'total' => $pembayarans->total(),
            ],
        ]);
    }

    public function tunggakan(TunggakanIndexRequest $request, int $santri): JsonResponse
    {
        $this->assertOwnedSantri($request, $santri);
        $result = $this->tagihanService->tunggakan([
            ...$request->validated(),
            'santri_id' => $santri,
        ]);
        $tagihans = $result['tagihans'];

        return response()->json([
            'data' => TunggakanResource::collection($tagihans)->resolve($request),
            'meta' => [
                'page' => $tagihans->currentPage(),
                'per_page' => $tagihans->perPage(),
                'total' => $tagihans->total(),
                'total_sisa' => $result['total_sisa'],
            ],
        ]);
    }

    public function kuitansi(Request $request, int $santri, int $pembayaran): Response
    {
        $this->assertOwnedSantri($request, $santri);
        $payment = $this->pembayaranService->findForSantri($pembayaran, $santri);
        $fileName = str_replace('/', '-', $payment->no_kuitansi).'.pdf';

        return response($this->kuitansiService->render($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function bukti(Request $request, int $santri, int $pembayaran): StreamedResponse
    {
        $this->assertOwnedSantri($request, $santri);
        $payment = $this->pembayaranService->findForSantri($pembayaran, $santri);

        if ($payment->bukti_path === null || ! Storage::disk('local')->exists($payment->bukti_path)) {
            throw (new ModelNotFoundException)->setModel(Pembayaran::class, [$pembayaran]);
        }

        return Storage::disk('local')->download($payment->bukti_path);
    }

    private function assertOwnedSantri(Request $request, int $santriId): void
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }
    }
}
