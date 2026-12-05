<?php

namespace App\Enums;

enum RealisasiPerizinan: string
{
    case BelumBerangkat = 'belum_berangkat';
    case SedangIzin = 'sedang_izin';
    case Kembali = 'kembali';
    case TerlambatKembali = 'terlambat_kembali';
}
