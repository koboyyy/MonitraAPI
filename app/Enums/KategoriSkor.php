<?php

namespace App\Enums;

enum KategoriSkor: string
{
    case SangatBaik = 'Sangat Baik';
    case Baik = 'Baik';
    case Cukup = 'Cukup';
    case PerluPendampingan = 'Perlu Pendampingan';

    public static function dari(int $skor): self
    {
        return match (true) {
            $skor >= 85 => self::SangatBaik,
            $skor >= 70 => self::Baik,
            $skor >= 55 => self::Cukup,
            default => self::PerluPendampingan,
        };
    }
}
