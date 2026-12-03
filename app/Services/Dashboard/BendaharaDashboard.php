<?php

namespace App\Services\Dashboard;

use App\Services\PembayaranService;
use App\Services\TagihanService;
use App\Services\UangSakuService;
use Illuminate\Support\Carbon;

class BendaharaDashboard
{
    public function __construct(
        private TagihanService $tagihanService,
        private PembayaranService $pembayaranService,
        private UangSakuService $uangSakuService,
    ) {}

    /**
     * @return array{kartu: array<string, mixed>, grafik: array<string, mixed>}
     */
    public function build(Carbon $hariIni, Carbon $bulanDari, Carbon $bulanSampai): array
    {
        $jatuhTempoHari = (int) config('pesantren.dashboard.jatuh_tempo_hari', 7);
        $tunggakan = $this->tagihanService->ringkasanTunggakan($hariIni);

        return [
            'kartu' => [
                'tagihan_jatuh_tempo_7_hari' => $this->tagihanService->ringkasanJatuhTempo($hariIni, $jatuhTempoHari),
                'total_tunggakan' => $tunggakan['total_tunggakan'],
                'jumlah_santri_menunggak' => $tunggakan['jumlah_santri_menunggak'],
                'penerimaan_hari_ini' => $this->pembayaranService->totalPenerimaanPeriode($hariIni, $hariIni),
                'penerimaan_bulan_ini' => $this->pembayaranService->totalPenerimaanPeriode($bulanDari, $bulanSampai),
                'total_saldo_uang_saku' => $this->uangSakuService->totalSaldoSantriAktif(),
            ],
            'grafik' => [
                'penerimaan_6_bulan' => $this->pembayaranService->penerimaanPerBulan($hariIni, 6),
            ],
        ];
    }
}
