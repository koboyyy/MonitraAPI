<?php

namespace App\Services;

use App\Contracts\SkorKarakterProvider;
use Illuminate\Support\Carbon;

class NullSkorKarakterProvider implements SkorKarakterProvider
{
    public function untukSantri(int $santriId, Carbon $periodeMulai, Carbon $periodeSelesai): array
    {
        return ['tersedia' => false];
    }
}
