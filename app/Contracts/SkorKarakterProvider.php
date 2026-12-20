<?php

namespace App\Contracts;

use Illuminate\Support\Carbon;

interface SkorKarakterProvider
{
    /**
     * @return array{
     *     tersedia: bool,
     *     skor?: int,
     *     perubahan_dari_minggu_lalu?: int,
     *     pilar?: array{ibadah_harian: int, kedisiplinan: int, tahfidz: int, kehadiran: int}
     * }
     */
    public function untukSantri(int $santriId, Carbon $periodeMulai, Carbon $periodeSelesai): array;
}
