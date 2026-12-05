<?php

namespace App\Jobs;

use App\Services\StreakSantriService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class HitungUlangStreak implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public int $santriId) {}

    public function uniqueId(): string
    {
        return (string) $this->santriId;
    }

    public function handle(StreakSantriService $service): void
    {
        $service->hitungUlang($this->santriId);
    }
}
