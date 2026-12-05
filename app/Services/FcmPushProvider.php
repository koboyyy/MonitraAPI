<?php

namespace App\Services;

use App\Enums\PushStatus;
use App\Models\DeviceToken;
use App\Models\Notifikasi;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Throwable;

class FcmPushProvider implements PushProvider
{
    public function send(Notifikasi $n): void
    {
        $tokens = DeviceToken::query()
            ->where('user_id', $n->user_id)
            ->where('platform', 'android')
            ->pluck('token')
            ->filter()
            ->values();

        if ($tokens->isEmpty()) {
            $n->update(['push_status' => PushStatus::Skipped]);

            return;
        }

        $baseMessage = CloudMessage::new()
            ->withNotification(Notification::create($n->judul, $n->isi))
            ->withData([
                'notifikasi_id' => (string) $n->id,
                'tipe' => $n->tipe->value,
                'ref_type' => $n->ref_type ?? '',
                'ref_id' => $n->ref_id === null ? '' : (string) $n->ref_id,
            ]);

        $sent = false;
        $temporaryFailure = null;

        foreach ($tokens as $token) {
            try {
                Firebase::messaging()->send($baseMessage->withToken((string) $token));
                $sent = true;
            } catch (Throwable $exception) {
                $class = mb_strtolower($exception::class);
                if (str_contains($class, 'notfound') || str_contains($class, 'invalidargument')) {
                    DeviceToken::query()->where('token', (string) $token)->delete();
                } else {
                    $temporaryFailure ??= $exception;
                }
            }
        }

        if ($temporaryFailure !== null) {
            throw $temporaryFailure;
        }

        $n->update(['push_status' => $sent ? PushStatus::Sent : PushStatus::Failed]);
    }
}
