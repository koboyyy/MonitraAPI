<?php

namespace App\Enums;

enum MetodePembayaran: string
{
    case Tunai = 'tunai';
    case Transfer = 'transfer';
    case Qris = 'qris';
}
