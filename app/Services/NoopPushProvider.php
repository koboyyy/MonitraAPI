<?php

namespace App\Services;

use App\Enums\PushStatus;
use App\Models\Notifikasi;

class NoopPushProvider implements PushProvider
{
    public function send(Notifikasi $n): void
    {
        $status = config('services.notifications.noop_push_status')
            ?? (app()->environment('testing') ? PushStatus::Sent->value : PushStatus::Pending->value);

        $n->update(['push_status' => PushStatus::from($status)]);
    }
}
