<?php

namespace App\Services;

use App\Models\Notifikasi;

interface PushProvider
{
    public function send(Notifikasi $n): void;
}
