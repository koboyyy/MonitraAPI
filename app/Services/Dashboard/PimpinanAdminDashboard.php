<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\KehadiranService;
use App\Services\PelanggaranService;
use App\Services\PembayaranService;
use App\Services\PerizinanService;
use App\Services\PoinService;
use App\Services\SantriService;
use App\Services\TagihanService;
use Illuminate\Support\Carbon;

class PimpinanAdminDashboard
{
    public function __construct(
        private SantriService $santriService,
        private KehadiranService $kehadiranService,
        private PelanggaranService $pelanggaranService,
        private PerizinanService $perizinanService,
        private TagihanService $tagihanService,
        private PembayaranService $pembayaranService,
        private PoinService $poinService,
    ) {}

    /**
     * @return array{kartu: array<string, mixed>, grafik: array<string, mixed>}
     */
    public function build(User $user, Carbon $hariIni, Carbon $bulanDari, Carbon $bulanSampai): array
    {
        $dari30 = $hariIni->copy()->subDays(29);
        $pelanggaranPerKategori = $this->pelanggaranService->rekapKategoriPeriode($bulanDari, $bulanSampai);
        $perizinan = $this->perizinanService->ringkasanDashboard($hariIni);
        $tunggakan = $this->tagihanService->ringkasanTunggakan($hariIni);

        return [
            'kartu' => [
                'santri_aktif' => $this->santriService->hitungSantriAktif(),
                'persen_hadir_hari_ini' => $this->kehadiranService->persenHadirRentang($hariIni, $hariIni),
                'pelanggaran_bulan_ini' => array_sum(array_column($pelanggaranPerKategori, 'nilai')),
                'izin_aktif' => $perizinan['izin_aktif'],
                'izin_terlambat_kembali' => $perizinan['terlambat_kembali'],
                'total_tunggakan' => $tunggakan['total_tunggakan'],
                'jumlah_santri_menunggak' => $tunggakan['jumlah_santri_menunggak'],
                'penerimaan_bulan_ini' => $this->pembayaranService->totalPenerimaanPeriode($bulanDari, $bulanSampai),
                'perlu_pembinaan' => count($this->poinService->daftarPerluPembinaan($user)),
            ],
            'grafik' => [
                'tren_kehadiran_30_hari' => $this->kehadiranService->trenKehadiranHarian($dari30, $hariIni),
                'penerimaan_6_bulan' => $this->pembayaranService->penerimaanPerBulan($hariIni, 6),
                'pelanggaran_per_kategori' => $pelanggaranPerKategori,
            ],
        ];
    }
}
