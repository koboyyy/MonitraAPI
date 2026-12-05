<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class StreakCalculator
{
    /**
     * Menghitung streak secara murni dari jadwal dan data kehadiran.
     *
     * Panggilan yang didukung:
     * - hitung(hariTerjadwal, tglMasuk, kehadiran, sampai)
     * - hitung(hariTerjadwal, kehadiran, tglMasuk, dari, sampai)
     *
     * @param  array<int, int>  $jadwalHari
     * @param  array<string, string|array<string, mixed>>  $kehadiran
     */
    public static function hitung(
        array $jadwalHari,
        mixed $second,
        mixed $third,
        mixed $fourth = null,
        mixed $fifth = null,
    ): array {
        if (is_array($second)) {
            $kehadiran = $second;
            $tglMasuk = $third;
            $dari = $fourth;
            $sampai = $fifth;
        } else {
            $tglMasuk = $second;
            $kehadiran = is_array($third) ? $third : [];
            $dari = null;
            $sampai = $fourth;
        }

        $mulaiMasuk = Carbon::parse((string) $tglMasuk, 'Asia/Jakarta')->startOfDay();
        $akhir = $sampai === null
            ? now()->timezone('Asia/Jakarta')->startOfDay()
            : Carbon::parse((string) $sampai, 'Asia/Jakarta')->startOfDay();
        $awal = $dari === null
            ? $mulaiMasuk->copy()
            : Carbon::parse((string) $dari, 'Asia/Jakarta')->startOfDay()->max($mulaiMasuk);
        $hariTerjadwal = array_map('intval', $jadwalHari);

        $statusMap = [];
        foreach ($kehadiran as $tanggal => $nilai) {
            if (is_array($nilai)) {
                $nilai = $nilai['status'] ?? null;
            }
            $statusMap[substr((string) $tanggal, 0, 10)] = (string) $nilai;
        }

        $sekarang = 0;
        $terpanjang = 0;
        $tanggalMulai = null;
        $terakhirTerpenuhi = null;
        $statusTerakhir = 'belum_mulai';
        $harian = [];
        $tanggalAmbang = [];

        $cursor = $awal->copy();
        while ($cursor->lte($akhir)) {
            $tanggal = $cursor->toDateString();
            $terjadwal = $cursor->gte($mulaiMasuk) && in_array($cursor->dayOfWeek, $hariTerjadwal, true);

            if (! $terjadwal) {
                $harian[$tanggal] = [
                    'tanggal' => $tanggal,
                    'status' => 'dilewati',
                    'keterangan' => 'Tidak sesuai jadwal kegiatan.',
                ];
            } else {
                $rekaman = $statusMap[$tanggal] ?? null;
                $klasifikasi = self::klasifikasi($tanggal, $rekaman, $mulaiMasuk, $akhir);

                if ($klasifikasi === 'terpenuhi') {
                    $sekarang++;
                    $terpanjang = max($terpanjang, $sekarang);
                    $tanggalMulai ??= $tanggal;
                    $terakhirTerpenuhi = $tanggal;
                    foreach ([7, 14, 30, 60, 100] as $ambang) {
                        if ($sekarang === $ambang) {
                            $tanggalAmbang[$ambang] = $tanggal;
                        }
                    }
                    $statusTerakhir = 'aktif';
                } elseif ($klasifikasi === 'beku') {
                    $statusTerakhir = 'beku';
                } elseif ($klasifikasi === 'putus') {
                    $sekarang = 0;
                    $tanggalMulai = null;
                    $statusTerakhir = 'putus';
                } elseif ($klasifikasi === 'belum_tercatat') {
                    if ($sekarang === 0) {
                        $statusTerakhir = 'belum_mulai';
                    } elseif ($statusTerakhir !== 'beku') {
                        $statusTerakhir = 'aktif';
                    }
                } elseif ($klasifikasi === 'netral') {
                    if ($sekarang > 0) {
                        $statusTerakhir = 'beku';
                    } elseif ($statusTerakhir === 'putus') {
                        $statusTerakhir = 'putus';
                    } else {
                        $statusTerakhir = 'belum_mulai';
                    }
                }

                $harian[$tanggal] = [
                    'tanggal' => $tanggal,
                    'status' => $klasifikasi,
                    'keterangan' => self::keterangan($klasifikasi),
                ];
            }

            $cursor->addDay();
        }

        if ($akhir->lt($awal)) {
            $statusTerakhir = 'belum_mulai';
        }

        return [
            'streak_sekarang' => $sekarang,
            'streak_terpanjang' => $terpanjang,
            'tanggal_mulai_streak' => $tanggalMulai,
            'terakhir_terpenuhi' => $terakhirTerpenuhi,
            'status' => $statusTerakhir,
            'dihitung_sampai' => $akhir->toDateString(),
            'kalender' => array_values($harian),
            'tanggal_ambang' => $tanggalAmbang,
        ];
    }

    /**
     * Klasifikasi satu hari menggunakan satu fungsi yang juga dipakai kalender.
     */
    public static function klasifikasi(
        string $tanggal,
        ?string $statusKehadiran,
        mixed $tglMasuk,
        mixed $tanggalHariIni,
    ): string {
        $hari = Carbon::parse($tanggal, 'Asia/Jakarta')->startOfDay();
        $mulai = Carbon::parse((string) $tglMasuk, 'Asia/Jakarta')->startOfDay();
        $today = Carbon::parse((string) $tanggalHariIni, 'Asia/Jakarta')->startOfDay();

        if ($hari->lt($mulai)) {
            return 'dilewati';
        }

        return match ($statusKehadiran) {
            'hadir', 'terlambat' => 'terpenuhi',
            'izin', 'sakit' => 'beku',
            'alpa' => 'putus',
            null, '' => $hari->isSameDay($today) ? 'belum_tercatat' : 'netral',
            default => 'netral',
        };
    }

    public static function keterangan(string $klasifikasi): string
    {
        return match ($klasifikasi) {
            'terpenuhi' => 'Hari subuh berjamaah terpenuhi.',
            'beku' => 'Streak dibekukan untuk hari ini.',
            'putus' => 'Streak terputus. Mulai lagi dari hari ini.',
            'netral' => 'Belum ada catatan kehadiran pada hari ini.',
            'belum_tercatat' => 'Belum tercatat.',
            'dilewati' => 'Tidak sesuai jadwal atau sebelum tanggal masuk.',
            default => 'Belum ada keterangan.',
        };
    }
}
