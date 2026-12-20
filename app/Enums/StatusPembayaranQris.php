<?php

namespace App\Enums;

enum StatusPembayaranQris: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
}
