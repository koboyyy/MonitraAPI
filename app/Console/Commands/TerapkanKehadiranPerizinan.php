<?php

namespace App\Console\Commands;

use App\Enums\StatusPerizinan;
use App\Models\Perizinan;
use App\Services\MaterialisasiKehadiranIzin;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class TerapkanKehadiranPerizinan extends Command
{
    protected $signature = 'perizinan:terapkan-kehadiran {--tanggal=}';

    protected $description = 'Materialisasi kehadiran untuk perizinan yang disetujui.';

    public function __construct(private MaterialisasiKehadiranIzin $materialisasi)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $tanggal = $this->option('tanggal')
            ? Carbon::createFromFormat('Y-m-d', (string) $this->option('tanggal'), 'Asia/Jakarta')->startOfDay()
            : now()->timezone('Asia/Jakarta')->startOfDay();

        Perizinan::query()
            ->where('status', StatusPerizinan::Disetujui)
            ->whereHas('santri')
            ->with('santri')
            ->chunkById(200, function ($permits) use ($tanggal): void {
                foreach ($permits as $permit) {
                    $this->materialisasi->terapkan($permit, $tanggal);
                }
            });

        $this->components->info('Materialisasi kehadiran perizinan selesai.');

        return self::SUCCESS;
    }
}
