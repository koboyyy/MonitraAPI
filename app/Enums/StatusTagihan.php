<?php

namespace App\Enums;

enum StatusTagihan: string
{
    case Belum = 'belum';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';
    case Dibatalkan = 'dibatalkan';
}
