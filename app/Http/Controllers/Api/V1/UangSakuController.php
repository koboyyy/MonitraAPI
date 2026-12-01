<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TipeUangSaku;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUangSakuRequest;
use App\Http\Requests\UangSakuIndexRequest;
use App\Http\Requests\UangSakuSaldoRequest;
use App\Http\Requests\UpdateUangSakuRequest;
use App\Http\Requests\VoidUangSakuRequest;
use App\Http\Resources\UangSakuTransaksiResource;
use App\Models\Santri;
use App\Services\SantriAccessService;
use App\Services\UangSakuService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class UangSakuController extends Controller
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private UangSakuService $uangSakuService,
    ) {}

    public function index(UangSakuIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $santriId = (int) $filters['santri_id'];
        $this->assertSantriInScope($request, $santriId);
        $result = $this->uangSakuService->listForSantri($santriId, $filters);
        $transactions = $result['transaksi'];

        return response()->json([
            'data' => UangSakuTransaksiResource::collection($transactions)->resolve($request),
            'meta' => [
                'page' => $transactions->currentPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
                'saldo_terkini' => $result['saldo_terkini'],
                'total_setor' => $result['total_setor'],
                'total_tarik' => $result['total_tarik'],
            ],
        ]);
    }

    public function saldo(UangSakuSaldoRequest $request): JsonResponse
    {
        $santriId = (int) $request->validated('santri_id');
        $this->assertSantriInScope($request, $santriId);

        return response()->json([
            'data' => [
                'santri_id' => $santriId,
                'saldo' => $this->uangSakuService->hitungSaldo($santriId),
            ],
        ]);
    }

    public function store(StoreUangSakuRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $transaksi = $this->uangSakuService->catat(
            (int) $attributes['santri_id'],
            TipeUangSaku::from($attributes['tipe']),
            (int) $attributes['jumlah'],
            $attributes['tanggal'],
            $attributes['keterangan'] ?? null,
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return UangSakuTransaksiResource::make($transaksi)->response()->setStatusCode(201);
    }

    public function update(UpdateUangSakuRequest $request, int $uangSaku): UangSakuTransaksiResource
    {
        $transaksi = $this->uangSakuService->updateKeterangan(
            $this->uangSakuService->find($uangSaku),
            $request->validated('keterangan'),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new UangSakuTransaksiResource($transaksi);
    }

    public function void(VoidUangSakuRequest $request, int $uangSaku): UangSakuTransaksiResource
    {
        $transaksi = $this->uangSakuService->void(
            $this->uangSakuService->find($uangSaku),
            $request->validated('alasan'),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new UangSakuTransaksiResource($transaksi);
    }

    private function assertSantriInScope(UangSakuIndexRequest|UangSakuSaldoRequest $request, int $santriId): void
    {
        if (! $this->santriAccessService->santriScope($request->user())->whereKey($santriId)->exists()) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }
    }
}
