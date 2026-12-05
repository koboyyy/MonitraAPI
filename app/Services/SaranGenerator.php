<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class SaranGenerator
{
    public function buat(array $isi): array
    {
        $saran = [];
        $kehadiran = $isi['kehadiran'] ?? [];
        $disiplin = $isi['disiplin'] ?? [];
        $tagihan = $isi['tagihan'] ?? [];
        $streak = $isi['streak'] ?? [];
        $tahfidz = $isi['tahfidz'] ?? [];

        if ((int) ($kehadiran['alpa'] ?? 0) >= 1) {
            $saran[] = 'Mari menjaga kehadiran agar alpa dapat dicegah minggu depan.';
        }
        if (($kehadiran['persen_hadir'] ?? null) !== null && (float) $kehadiran['persen_hadir'] < 80) {
            $saran[] = 'Dukung santri agar lebih rajin hadir pada semua kegiatan.';
        }
        if ((int) ($disiplin['poin_minggu_ini'] ?? 0) > 0) {
            $saran[] = 'Ajak santri membiasakan perilaku baik dan lebih berhati-hati.';
        }
        if ((bool) ($tagihan['tunggakan'] ?? false) || (int) ($tagihan['jumlah_belum_lunas'] ?? 0) > 0 && $this->jatuhTempoDekat($tagihan)) {
            $saran[] = 'Segera koordinasikan penyelesaian tagihan agar kebutuhan santri tetap lancar.';
        }
        if (in_array((string) ($streak['status'] ?? ''), ['putus', 'beku'], true)) {
            $saran[] = 'Mulai kembali rutinitas subuh secara bertahap dan konsisten.';
        }
        $sisaLencana = (int) (($streak['lencana_berikutnya']['sisa_hari'] ?? 999));
        if ($sisaLencana <= 3 && $sisaLencana > 0) {
            $saran[] = 'Semangat, sisa sedikit lagi untuk meraih lencana berikutnya.';
        }
        if ((int) ($tahfidz['jumlah_setoran'] ?? 0) === 0) {
            $saran[] = 'Dorong santri untuk menambah setoran tahfidz minggu ini.';
        }

        if ($saran === []) {
            $saran[] = 'Pertahankan kebiasaan baik dan terus belajar dengan semangat.';
        }

        return array_values(array_slice($saran, 0, 3));
    }

    private function jatuhTempoDekat(array $tagihan): bool
    {
        $terdekat = $tagihan['tagihan_terdekat'] ?? null;
        if (! is_array($terdekat) || empty($terdekat['jatuh_tempo'])) {
            return false;
        }

        $date = Carbon::createFromFormat('Y-m-d', (string) $terdekat['jatuh_tempo'], 'Asia/Jakarta');

        return $date !== false && $date->lte(Carbon::now('Asia/Jakarta')->addDays(7));
    }
}
