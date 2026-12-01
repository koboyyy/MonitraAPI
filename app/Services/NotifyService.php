<?php

namespace App\Services;

use App\Enums\TipeNotifikasi;
use App\Models\Notifikasi;
use App\Models\Santri;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotifyService
{
    public function __construct(
        private AuditService $auditService,
        private PushProvider $pushProvider,
    ) {}

    public function notify(
        int $santriId,
        TipeNotifikasi $tipe,
        string $judul,
        string $isi,
        ?string $refType,
        ?int $refId,
    ): void {
        try {
            $santri = Santri::query()->with('wali.user')->find($santriId);
            $userId = $santri?->wali?->user?->id;

            if ($userId === null) {
                Log::warning('Notifikasi wali diabaikan karena santri atau akun wali tidak ditemukan.', [
                    'santri_id' => $santriId,
                ]);

                return;
            }

            $notifikasi = Notifikasi::query()->firstOrCreate(
                [
                    'user_id' => $userId,
                    'tipe' => $tipe,
                    'ref_type' => $refType,
                    'ref_id' => $refId,
                ],
                [
                    'judul' => $judul,
                    'isi' => $isi,
                ],
            );

            if (! $notifikasi->wasRecentlyCreated) {
                return;
            }

            try {
                $this->auditService->log(
                    null,
                    'create',
                    'notifikasi',
                    $notifikasi->id,
                    null,
                    [
                        'user_id' => $userId,
                        'tipe' => $tipe->value,
                        'ref_type' => $refType,
                        'ref_id' => $refId,
                    ],
                    null,
                    null,
                );
            } catch (Throwable $exception) {
                Log::warning('Gagal mencatat audit notifikasi.', [
                    'notifikasi_id' => $notifikasi->id,
                    'exception' => $exception->getMessage(),
                ]);
            }

            $sendPush = function () use ($notifikasi): void {
                try {
                    $this->pushProvider->send($notifikasi);
                } catch (Throwable $exception) {
                    Log::warning('Pengiriman push notifikasi gagal.', [
                        'notifikasi_id' => $notifikasi->id,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            };

            if (DB::transactionLevel() > 0) {
                DB::afterCommit($sendPush);
            } else {
                $sendPush();
            }
        } catch (Throwable $exception) {
            Log::warning('Gagal membuat notifikasi wali.', [
                'santri_id' => $santriId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
