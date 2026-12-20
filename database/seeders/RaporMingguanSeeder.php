<?php

namespace Database\Seeders;

use App\Services\RaporScheduler;
use App\Services\RaporService;
use Illuminate\Database\Seeder;

class RaporMingguanSeeder extends Seeder
{
    public function run(): void
    {
        $scheduler = app(RaporScheduler::class);
        $jadwal = $scheduler->jadwalBerikutnya(now('Asia/Jakarta'));

        app(RaporService::class)->siapkanDraf($jadwal->copy()->subHour());
    }
}
