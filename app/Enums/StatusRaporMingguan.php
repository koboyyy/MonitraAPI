<?php

namespace App\Enums;

enum StatusRaporMingguan: string
{
    case Draf = 'draf';
    case SiapKirim = 'siap_kirim';
    case Terkirim = 'terkirim';
}
