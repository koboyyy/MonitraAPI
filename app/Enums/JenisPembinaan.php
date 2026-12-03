<?php

namespace App\Enums;

enum JenisPembinaan: string
{
    case Teguran = 'teguran';
    case Peringatan = 'peringatan';
    case Konseling = 'konseling';
    case PanggilanWali = 'panggilan_wali';
    case Skorsing = 'skorsing';
    case Lainnya = 'lainnya';
}
