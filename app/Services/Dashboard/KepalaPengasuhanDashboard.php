<?php

namespace App\Services\Dashboard;

use App\Models\Pelanggaran;
use App\Models\User;
use App\Services\KehadiranService;
use App\Services\PelanggaranService;
use App\Services\PerizinanService;
use App\Services\PoinService;
use Illuminate\Support\Carbon;

class KepalaPengasuhanDashboard
{
    public function __construct(
        private PerizinanService $perizinanService,
        private PoinService $poinService,
        private PelanggaranService $pelanggaranService,
        private KehadiranService $kehadiranService,
    ) {}

    /**
     * @return array{kartu: array<string, mixed>, grafik: array<string, mixed>}
     */
    public function build(User $user, Carbon $hariIni, Carbon $bulanDari, Carbon $bulanSampai): array
    {
        $topList = (int) config('pesantren.dashboard.top_list', 5);
        $dari30 = $hariIni->copy()->subDays(29);
        $perizinan = $this->perizinanService->ringkasanDashboard($hariIni);
        $perluPembinaan = $this->poinService->daftarPerluPembinaan($user);

        $perluPembinaanTeratas = collect($perluPembinaan)
            ->sort(function (array $a, array $b): int {
                $pointDiff = $b['total_poin'] <=> $a['total_poin'];
                if ($pointDiff !== 0) {
                    return $pointDiff;
                }

                return [$a['santri']->nama, $a['santri']->id] <=> [$b['santri']->nama, $b['santri']->id];
            })
            ->take($topList)
            ->map(fn (array $entry): array => [
                'santri' => [
                    'id' => (int) $entry['santri']->id,
                    'nis' => $entry['santri']->nis,
                    'nama' => $entry['santri']->nama,
                    'kelas' => $entry['santri']->kelas?->nama,
                ],
                'total_poin' => (int) $entry['total_poin'],
                'tindakan_disarankan' => $entry['tindakan_disarankan'],
            ])
            ->values()
            ->all();

        $pelanggaranTerbaru = $this->pelanggaranService->terbaru($topList)
            ->map(fn (Pelanggaran $item): array => [
                'id' => (int) $item->id,
                'santri' => [
                    'id' => (int) $item->santri->id,
                    'nis' => $item->santri->nis,
                    'nama' => $item->santri->nama,
                ],
                'jenis' => [
                    'id' => (int) $item->jenisPelanggaran->id,
                    'nama' => $item->jenisPelanggaran->nama,
                    'kategori' => $item->jenisPelanggaran->kategori->value,
                    'poin' => (int) $item->poin,
                ],
                'tanggal' => $item->tanggal->toDateString(),
            ])
            ->values()
            ->all();

        return [
            'kartu' => [
                'izin_menunggu_persetujuan' => $perizinan['menunggu_persetujuan'],
                'izin_aktif' => $perizinan['izin_aktif'],
                'izin_terlambat_kembali' => $perizinan['terlambat_kembali'],
                'perlu_pembinaan' => count($perluPembinaan),
                'pelanggaran_terbaru' => $pelanggaranTerbaru,
                'perlu_pembinaan_teratas' => $perluPembinaanTeratas,
            ],
            'grafik' => [
                'tren_kehadiran_30_hari' => $this->kehadiranService->trenKehadiranHarian($dari30, $hariIni),
                'pelanggaran_per_kategori' => $this->pelanggaranService->rekapKategoriPeriode($bulanDari, $bulanSampai),
            ],
        ];
    }
}
