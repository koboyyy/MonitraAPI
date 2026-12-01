<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePembayaranRequest;
use App\Http\Requests\VoidPembayaranRequest;
use App\Http\Resources\PembayaranResource;
use App\Models\Pembayaran;
use App\Services\KuitansiService;
use App\Services\PembayaranService;
use App\Services\TagihanService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PembayaranController extends Controller
{
    public function __construct(
        private PembayaranService $pembayaranService,
        private TagihanService $tagihanService,
        private KuitansiService $kuitansiService,
    ) {}

    public function store(StorePembayaranRequest $request, int $tagihan): JsonResponse
    {
        $bill = $this->tagihanService->find($tagihan, $request->user());
        $file = $request->file('bukti');
        $path = $file?->store('pembayaran/bukti', 'local');

        if ($file !== null && $path === false) {
            throw new \RuntimeException('Bukti pembayaran gagal disimpan.');
        }

        try {
            $pembayaran = $this->pembayaranService->create(
                $bill,
                $request->validated(),
                (int) $request->user()->id,
                $path === false ? null : $path,
                $request->ip(),
                $request->userAgent(),
            );
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        return PembayaranResource::make($pembayaran)->response()->setStatusCode(201);
    }

    public function show(int $pembayaran): PembayaranResource
    {
        return new PembayaranResource($this->pembayaranService->find($pembayaran));
    }

    public function void(VoidPembayaranRequest $request, int $pembayaran): PembayaranResource
    {
        $updated = $this->pembayaranService->void(
            $this->pembayaranService->find($pembayaran),
            $request->validated('alasan'),
            (int) $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return new PembayaranResource($updated);
    }

    public function kuitansi(int $pembayaran): Response
    {
        $payment = $this->pembayaranService->find($pembayaran);
        $fileName = str_replace('/', '-', $payment->no_kuitansi).'.pdf';

        return response($this->kuitansiService->render($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function bukti(int $pembayaran): StreamedResponse
    {
        $payment = $this->pembayaranService->find($pembayaran);

        if ($payment->bukti_path === null || ! Storage::disk('local')->exists($payment->bukti_path)) {
            throw (new ModelNotFoundException)->setModel(Pembayaran::class, [$pembayaran]);
        }

        return Storage::disk('local')->download($payment->bukti_path);
    }
}
