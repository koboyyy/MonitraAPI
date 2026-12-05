<?php

namespace App\Console\Commands;

use App\Models\Santri;
use App\Services\StreakSantriService;
use Illuminate\Console\Command;

class HitungUlangStreakCommand extends Command
{
    protected $signature = 'streak:hitung-ulang';

    protected $description = 'Menghitung ulang streak subuh berjamaah seluruh santri.';

    public function __construct(private StreakSantriService $service)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        Santri::query()
            ->select(['id', 'tgl_masuk'])
            ->chunkById(200, function ($santris): void {
                $this->service->hitungUlangBanyak($santris);
            });

        $this->components->info('Perhitungan streak selesai.');

        return self::SUCCESS;
    }
}
