<?php

namespace App\Services;

use App\Enums\MetodePembayaran;
use App\Enums\StatusPembayaranQris;
use App\Exceptions\ConflictException;
use App\Models\PembayaranQris;
use App\Models\Tagihan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PembayaranQrisService
{
    public function __construct(
        private AuditService $auditService,
        private TagihanService $tagihanService,
        private PembayaranService $pembayaranService,
    ) {}

    public function create(
        int $santriId,
        int $tagihanId,
        int $jumlah,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): PembayaranQris {
        if (config('qris.mode') !== 'demo') {
            throw new ConflictException('Pembayaran QRIS mandiri belum aktif. Hanya mode demo yang tersedia.');
        }

        return DB::transaction(function () use ($santriId, $tagihanId, $jumlah, $actorId, $ip, $userAgent): PembayaranQris {
            $tagihan = Tagihan::query()
                ->whereKey($tagihanId)
                ->where('santri_id', $santriId)
                ->firstOrFail();

            if ($tagihan->status->value === 'dibatalkan') {
                throw new ConflictException('Pembayaran QRIS tidak dapat dibuat untuk tagihan yang dibatalkan.');
            }

            if ($jumlah <= 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah pembayaran harus lebih dari nol.',
                ]);
            }

            $sisa = TagihanService::sisaTagihan(
                (int) $tagihan->nominal,
                $this->tagihanService->totalPembayaranNonVoid($tagihan),
            );

            if ($jumlah > $sisa) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah pembayaran melebihi sisa tagihan.',
                ]);
            }

            $reference = 'DEMO-QRIS-'.Str::upper(Str::random(12));
            $expiresAt = now()->addMinutes((int) config('qris.expires_minutes', 30));
            $qris = PembayaranQris::query()->create([
                'tagihan_id' => $tagihan->id,
                'santri_id' => $santriId,
                'user_id' => $actorId,
                'reference' => $reference,
                'jumlah' => $jumlah,
                'status' => StatusPembayaranQris::Pending,
                'qr_payload' => "DEMO|{$reference}|{$jumlah}|{$santriId}",
                'expires_at' => $expiresAt,
            ]);

            $this->auditService->log(
                $actorId,
                'create',
                'pembayaran_qris',
                $qris->id,
                null,
                $this->snapshot($qris),
                $ip,
                $userAgent,
            );

            return $qris->load(['tagihan', 'santri']);
        });
    }

    public function find(int $santriId, int $qrisId): PembayaranQris
    {
        return PembayaranQris::query()
            ->whereKey($qrisId)
            ->where('santri_id', $santriId)
            ->with(['tagihan', 'santri', 'pembayaran'])
            ->firstOrFail();
    }

    public function simulatePaid(
        int $santriId,
        int $qrisId,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): PembayaranQris {
        if (config('qris.mode') !== 'demo') {
            throw new ConflictException('Simulasi pembayaran hanya tersedia dalam mode demo.');
        }

        return DB::transaction(function () use ($santriId, $qrisId, $actorId, $ip, $userAgent): PembayaranQris {
            $qris = PembayaranQris::query()
                ->whereKey($qrisId)
                ->where('santri_id', $santriId)
                ->firstOrFail();

            if ($qris->status === StatusPembayaranQris::Paid) {
                throw new ConflictException('Pembayaran QRIS tersebut sudah berhasil.');
            }

            if ($qris->status === StatusPembayaranQris::Expired) {
                throw new ConflictException('Pembayaran QRIS tersebut sudah kedaluwarsa.');
            }

            if ($qris->expires_at->lt(now())) {
                $before = $this->snapshot($qris);
                $qris->forceFill(['status' => StatusPembayaranQris::Expired])->save();
                $this->auditService->log(
                    $actorId,
                    'update',
                    'pembayaran_qris',
                    $qris->id,
                    $before,
                    $this->snapshot($qris),
                    $ip,
                    $userAgent,
                );

                throw new ConflictException('Pembayaran QRIS tersebut sudah kedaluwarsa.');
            }

            if ($qris->status !== StatusPembayaranQris::Pending) {
                throw new ConflictException('Pembayaran QRIS tidak dapat diselesaikan pada status saat ini.');
            }

            $pembayaran = $this->pembayaranService->create(
                $qris->tagihan,
                [
                    'tgl_bayar' => now()->toDateString(),
                    'jumlah' => $qris->jumlah,
                    'metode' => MetodePembayaran::Qris->value,
                ],
                $actorId,
                null,
                $ip,
                $userAgent,
            );

            $before = $this->snapshot($qris);
            $qris->forceFill([
                'status' => StatusPembayaranQris::Paid,
                'paid_at' => now(),
                'pembayaran_id' => $pembayaran->id,
            ])->save();
            $this->auditService->log(
                $actorId,
                'update',
                'pembayaran_qris',
                $qris->id,
                $before,
                $this->snapshot($qris),
                $ip,
                $userAgent,
            );

            return $qris->fresh()->load(['tagihan', 'santri', 'pembayaran']);
        });
    }

    private function snapshot(PembayaranQris $qris): array
    {
        return [
            'id' => $qris->id,
            'tagihan_id' => $qris->tagihan_id,
            'santri_id' => $qris->santri_id,
            'reference' => $qris->reference,
            'jumlah' => $qris->jumlah,
            'status' => $qris->status->value,
            'expires_at' => $qris->expires_at->toIso8601String(),
            'paid_at' => $qris->paid_at?->toIso8601String(),
            'pembayaran_id' => $qris->pembayaran_id,
        ];
    }
}
