<?php

namespace App\Enums;

enum StatusPerizinan: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    case Diajukan = 'diajukan';
    case SedangIzin = 'sedang_izin';
    case Kembali = 'kembali';
    case TerlambatKembali = 'terlambat_kembali';
}
