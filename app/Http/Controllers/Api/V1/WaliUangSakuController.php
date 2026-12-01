<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\WaliUangSakuIndexRequest;
use App\Http\Resources\UangSakuTransaksiResource;
use App\Models\Santri;
use App\Services\SantriAccessService;
use App\Services\UangSakuService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class WaliUangSakuController extends Controller
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private UangSakuService $uangSakuService,
    ) {}

    public function index(WaliUangSakuIndexRequest $request, int $santri): JsonResponse
    {
        if (! $this->santriAccessService->waliOwnsSantri($request->user(), $santri)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santri]);
        }

        $result = $this->uangSakuService->listForSantri($santri, $request->validated());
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
}
