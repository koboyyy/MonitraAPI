<?php

namespace App\Services;

use App\Contracts\SkorKarakterProvider;
use App\Enums\KategoriSkor;
use App\Enums\StatusPembinaan;
use App\Enums\StatusTagihan;
use App\Models\Aktivitas;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Santri;
use App\Models\Tagihan;
use Illuminate\Support\Carbon;

class RaporBuilder
{
    public function __construct(
        private KehadiranService $kehadiranService,
        private PoinService $poinService,
        private StreakSantriService $streakService,
        private TagihanService $tagihanService,
        private SkorKarakterProvider $skorProvider,
        private RaporSettingService $settingService,
    ) {}

    public function build(Santri $santri, Carbon $mulai, Carbon $sampai): array
    {
        $kehadiran = $this->kehadiranService->ringkasanSantriPeriode($santri, $mulai, $sampai);
        $poinMingguIni = $this->poinService->totalPoinRentang((int) $santri->id, $mulai, $sampai);
        $pelanggaran = Pelanggaran::query()
            ->where('santri_id', $santri->id)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->with('jenisPelanggaran:id,nama')
            ->orderBy('tanggal')
            ->get()
            ->map(fn (Pelanggaran $row): array => [
                'tanggal' => $row->tanggal->toDateString(),
                'nama' => $row->jenisPelanggaran?->nama,
                'poin' => (int) $row->poin,
            ])->all();
        $pembinaanAktif = Pembinaan::query()
            ->where('santri_id', $santri->id)
            ->where('status', StatusPembinaan::Direncanakan->value)
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->orderByDesc('tanggal')
            ->get(['id', 'jenis', 'tanggal'])
            ->map(fn (Pembinaan $row): array => [
                'jenis' => $row->jenis->value,
                'tanggal' => $row->tanggal->toDateString(),
            ])->all();

        $aktivitas = Aktivitas::query()
            ->where('santri_id', $santri->id)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->whereHas('jenisKegiatan', fn ($query) => $query->where('kategori', 'tahfidz'))
            ->orderBy('tanggal')
            ->get(['id', 'ringkasan', 'detail', 'tanggal']);
        $nilai = [];
        $ringkasanTahfidz = [];
        foreach ($aktivitas as $row) {
            $detail = is_array($row->detail) ? $row->detail : [];
            if (isset($detail['nilai']) && is_numeric($detail['nilai'])) {
                $nilai[] = (int) $detail['nilai'];
            }
            $ringkasanTahfidz[] = [
                'tanggal' => $row->tanggal->toDateString(),
                'ringkasan' => $row->ringkasan,
            ];
        }

        $keuangan = $this->tagihanService->ringkasanKeuangan((int) $santri->id);
        $terdekat = Tagihan::query()
            ->where('santri_id', $santri->id)
            ->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
            ->orderBy('jatuh_tempo')
            ->first();
        $terdekat?->loadMissing('jenisTagihan');
        $tagihanTerdekat = $terdekat === null ? null : [
            'jenis' => $terdekat->jenisTagihan?->nama,
            'nominal' => (int) $terdekat->nominal,
            'jatuh_tempo' => $terdekat->jatuh_tempo->toDateString(),
        ];

        $skor = $this->skorProvider->untukSantri((int) $santri->id, $mulai, $sampai);
        $skorKarakter = ['tersedia' => (bool) ($skor['tersedia'] ?? false)];
        if ($skorKarakter['tersedia']) {
            $nilaiSkor = max(0, min(100, (int) ($skor['skor'] ?? 0)));
            $skorKarakter['skor'] = $nilaiSkor;
            $skorKarakter['kategori'] = KategoriSkor::dari($nilaiSkor)->value;
            $skorKarakter['perubahan_dari_minggu_lalu'] = (int) ($skor['perubahan_dari_minggu_lalu'] ?? 0);

            if (isset($skor['pilar'])) {
                $skorKarakter['pilar'] = array_map(
                    fn (int $nilai): int => max(0, min(100, $nilai)),
                    $skor['pilar'],
                );
            }
        }

        $setting = $this->settingService->get();
        $streak = $this->streakService->ringkasan((int) $santri->id);
        $isi = [
            'santri' => [
                'id' => (int) $santri->id,
                'nis' => $santri->nis,
                'nama' => $santri->nama,
                'kelas' => $santri->kelas?->nama,
            ],
            'periode' => [
                'mulai' => $mulai->toDateString(),
                'selesai' => $sampai->toDateString(),
            ],
            'pesan_pembuka' => $setting['pesan_pembuka'],
            'skor_karakter' => $skorKarakter,
            'streak' => $streak,
            'kehadiran' => $kehadiran,
            'disiplin' => [
                'poin_minggu_ini' => $poinMingguIni,
                'total_poin_tahun_ajaran' => $this->poinService->totalPoin((int) $santri->id),
                'pelanggaran' => $pelanggaran,
                'pembinaan_aktif' => $pembinaanAktif,
            ],
            'tahfidz' => [
                'jumlah_setoran' => $aktivitas->count(),
                'ringkasan' => $ringkasanTahfidz,
                'rata_nilai' => $nilai === [] ? null : (int) round(array_sum($nilai) / count($nilai)),
            ],
            'tagihan' => [
                'jumlah_belum_lunas' => (int) $keuangan['jumlah_tagihan'],
                'total_sisa' => (int) $keuangan['sisa_tagihan'],
                'tunggakan' => (int) $keuangan['jumlah_tunggakan'] > 0,
                'tagihan_terdekat' => $tagihanTerdekat,
                'cicilan' => null,
            ],
            'catatan_ustadz' => null,
            'saran_tindak_lanjut' => [],
        ];

        return $isi;
    }
}
