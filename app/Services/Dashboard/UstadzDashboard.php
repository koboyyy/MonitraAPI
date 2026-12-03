<?php

namespace App\Services\Dashboard;

use App\Models\JenisKegiatan;
use App\Models\User;
use App\Services\JenisKegiatanService;
use App\Services\KehadiranService;
use App\Services\PelanggaranService;
use Illuminate\Support\Carbon;

class UstadzDashboard
{
    public function __construct(
        private JenisKegiatanService $jenisKegiatanService,
        private KehadiranService $kehadiranService,
        private PelanggaranService $pelanggaranService,
    ) {}

    /**
     * @return array{kartu: array<string, mixed>, grafik: array<string, mixed>}
     */
    public function build(User $user, Carbon $hariIni, Carbon $bulanDari, Carbon $bulanSampai): array
    {
        $dari30 = $hariIni->copy()->subDays(29);
        $alpaMin = (int) config('pesantren.dashboard.alpa_berulang_min', 3);
        $alpaHari = (int) config('pesantren.dashboard.alpa_berulang_hari', 14);
        $topList = (int) config('pesantren.dashboard.top_list', 5);

        $kegiatanModels = $this->jenisKegiatanService->kegiatanHariIni($hariIni);
        $kegiatanHariIni = $kegiatanModels->map(fn (JenisKegiatan $item): array => [
            'id' => (int) $item->id,
            'nama' => $item->nama,
            'kategori' => $item->kategori->value,
            'jam_mulai' => substr((string) $item->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $item->jam_selesai, 0, 5),
            'wajib' => (bool) $item->wajib,
        ])->values()->all();

        return [
            'kartu' => [
                'kegiatan_hari_ini' => $kegiatanHariIni,
                'kehadiran_belum_diisi' => $this->kehadiranService->kehadiranBelumDiisi(
                    $user,
                    $hariIni,
                    $kegiatanModels,
                ),
                'santri_alpa_berulang' => $this->kehadiranService->santriAlpaBerulang(
                    $user,
                    $hariIni,
                    $alpaMin,
                    $alpaHari,
                    $topList,
                ),
            ],
            'grafik' => [
                'tren_kehadiran_30_hari' => $this->kehadiranService->trenKehadiranHarian($dari30, $hariIni, $user),
                'pelanggaran_per_kategori' => $this->pelanggaranService->rekapKategoriPeriode($bulanDari, $bulanSampai, $user),
            ],
        ];
    }
}
