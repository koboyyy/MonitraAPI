<?php

namespace App\Enums;

enum StatusPerizinan: string
{
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case SedangIzin = 'sedang_izin';
    case Kembali = 'kembali';
    case TerlambatKembali = 'terlambat_kembali';
    case Dibatalkan = 'dibatalkan';
}
