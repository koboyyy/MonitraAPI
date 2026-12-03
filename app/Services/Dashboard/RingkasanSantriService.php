<?php

namespace App\Services\Dashboard;

use App\Http\Resources\NotifikasiResource;
use App\Models\Santri;
use App\Models\User;
use App\Services\KehadiranService;
use App\Services\NotifikasiService;
use App\Services\PerizinanService;
use App\Services\PoinService;
use App\Services\SantriAccessService;
use App\Services\TagihanService;
use App\Services\UangSakuService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class RingkasanSantriService
{
    public function __construct(
        private SantriAccessService $santriAccessService,
        private KehadiranService $kehadiranService,
        private PoinService $poinService,
        private PerizinanService $perizinanService,
        private TagihanService $tagihanService,
        private UangSakuService $uangSakuService,
        private NotifikasiService $notifikasiService,
    ) {}

    /**
     * @return array{profil: Santri, ringkasan: array<string, mixed>}
     */
    public function bangunUntukPengurus(int $santriId, User $user): array
    {
        if (! $this->santriAccessService->santriScope($user)->whereKey($santriId)->exists()) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        return $this->bangun($santriId);
    }

    /**
     * @return array{profil: Santri, ringkasan: array<string, mixed>}
     */
    public function bangunUntukWali(int $santriId, User $waliUser): array
    {
        if (! $this->santriAccessService->waliOwnsSantri($waliUser, $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        return $this->bangun($santriId, $waliUser);
    }

    /**
     * @return array{profil: Santri, ringkasan: array<string, mixed>}
     */
    public function bangun(int $santriId, ?User $waliUser = null): array
    {
        $santri = Santri::query()
            ->with(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp'])
            ->findOrFail($santriId);

        $kehadiran = $this->kehadiranService->ringkasanSantri($santri);
        $kehadiran['persentase'] = $kehadiran['persen_hadir'];
        $kehadiran['persen_hadir_30_hari'] = $kehadiran['persen_hadir'];

        $poin = $this->poinService->ringkasanSantri($santriId);
        $perizinan = $this->perizinanService->ringkasanSantri($santriId);

        $keuangan = $this->tagihanService->ringkasanKeuangan($santriId);
        $keuangan['saldo_uang_saku'] = $this->uangSakuService->hitungSaldo($santriId);
        $keuangan['tagihan_belum_lunas'] = [
            'jumlah' => $keuangan['jumlah_tagihan'],
            'total_sisa' => $keuangan['sisa_tagihan'],
        ];
        $keuangan['tunggakan'] = [
            'jumlah' => $keuangan['jumlah_tunggakan'],
            'total_sisa' => $keuangan['total_tunggakan'],
        ];

        $ringkasan = [
            'kehadiran' => $kehadiran,
            'pelanggaran' => [
                'jumlah' => $poin['jumlah_pelanggaran'],
                'jumlah_pelanggaran' => $poin['jumlah_pelanggaran'],
                'total_poin' => $poin['total_poin'],
                'perlu_pembinaan' => $poin['perlu_pembinaan'],
            ],
            'perizinan' => $perizinan,
            'keuangan' => $keuangan,
        ];

        if ($waliUser !== null) {
            $ringkasan['notifikasi_terbaru'] = NotifikasiResource::collection(
                $this->notifikasiService->terbaruUntukUser($waliUser, 3),
            )->resolve();
        }

        return [
            'profil' => $santri,
            'ringkasan' => $ringkasan,
        ];
    }
}
