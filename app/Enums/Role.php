<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Pimpinan = 'pimpinan';
    case KepalaPengasuhan = 'kepala_pengasuhan';
    case Bendahara = 'bendahara';
    case Ustadz = 'ustadz';
    case Wali = 'wali';
}
