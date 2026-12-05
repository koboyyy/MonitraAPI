<?php

namespace App\Console\Commands;

use App\Services\RaporService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rapor:proses')]
#[Description('Menyiapkan dan mengirim rapor mingguan jatuh tempo')]
class RaporProses extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RaporService $service): int
    {
        $result = $service->proses();
        $this->info(json_encode($result, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
