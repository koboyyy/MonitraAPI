<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeviceTokenService
{
    public function __construct(private AuditService $auditService) {}

    public function register(
        User $user,
        string $token,
        string $platform,
        ?string $ip,
        ?string $userAgent,
    ): bool {
        return DB::transaction(function () use ($user, $token, $platform, $ip, $userAgent): bool {
            $existing = DeviceToken::query()->where('token', $token)->first();

            if ($existing?->user_id === $user->id && $existing->platform === $platform) {
                return false;
            }

            $deviceToken = DeviceToken::query()->updateOrCreate(
                ['token' => $token],
                ['user_id' => $user->id, 'platform' => $platform],
            );

            $this->auditService->log(
                $user->id,
                $existing === null ? 'create' : 'update',
                'device_token',
                $deviceToken->id,
                $existing === null ? null : [
                    'user_id' => $existing->user_id,
                    'platform' => $existing->platform,
                ],
                [
                    'user_id' => $deviceToken->user_id,
                    'platform' => $deviceToken->platform,
                ],
                $ip,
                $userAgent,
            );

            return $existing === null;
        });
    }

    public function unregister(User $user, string $token, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($user, $token, $ip, $userAgent): bool {
            $deviceToken = DeviceToken::query()
                ->whereBelongsTo($user)
                ->where('token', $token)
                ->first();

            if ($deviceToken === null) {
                return false;
            }

            $this->auditService->log(
                $user->id,
                'delete',
                'device_token',
                $deviceToken->id,
                ['user_id' => $deviceToken->user_id, 'platform' => $deviceToken->platform],
                null,
                $ip,
                $userAgent,
            );

            $deviceToken->delete();

            return true;
        });
    }
}
