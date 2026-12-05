<?php

namespace App\Jobs;

use App\Enums\PushStatus;
use App\Models\Notifikasi;
use App\Services\PushProvider;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendNotifikasiPush implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function uniqueId(): string
    {
        return 'notifikasi-push-'.$this->notifikasiId;
    }

    public function __construct(private int $notifikasiId) {}

    public function handle(PushProvider $provider): void
    {
        $notifikasi = Notifikasi::query()->find($this->notifikasiId);

        if ($notifikasi === null) {
            return;
        }

        $notifikasi->update(['push_status' => PushStatus::Pending]);
        $provider->send($notifikasi);
    }

    public function failed(?Throwable $exception): void
    {
        $notifikasi = Notifikasi::query()->find($this->notifikasiId);

        if ($notifikasi !== null) {
            $notifikasi->update(['push_status' => PushStatus::Failed]);
        }
    }
}
