<?php

namespace App\Services;

use App\Exceptions\AuthenticationFailedException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int, user: User}
     */
    public function login(string $identity, string $password, ?string $ip, ?string $userAgent): array
    {
        $user = User::query()
            ->where('username', $identity)
            ->orWhere('email', $identity)
            ->first();

        if ($user?->locked_until !== null && $user->locked_until->isFuture()) {
            $this->recordFailedLogin($user, $ip, $userAgent, incrementCount: false);

            throw new AuthenticationFailedException(__('api.auth.failed'));
        }

        if ($user !== null && $user->locked_until !== null) {
            $user->forceFill([
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();
        }

        if ($user === null || ! $user->is_active || ! Hash::check($password, $user->password)) {
            $this->recordFailedLogin($user, $ip, $userAgent);

            throw new AuthenticationFailedException(__('api.auth.failed'));
        }

        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        $tokens = $this->createTokenPair($user);

        $this->auditService->log(
            $user->id,
            'login',
            'users',
            $user->id,
            null,
            ['last_login_at' => $user->last_login_at?->toIso8601String()],
            $ip,
            $userAgent,
        );

        return $tokens;
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int, user: User}
     */
    public function refreshToken(
        User $user,
        PersonalAccessToken $refreshToken,
    ): array {
        return DB::transaction(function () use ($user, $refreshToken): array {
            $refreshToken->delete();

            return $this->createTokenPair($user);
        });
    }

    public function logout(User $user, PersonalAccessToken $accessToken, ?string $deviceToken = null): void
    {
        DB::transaction(function () use ($user, $accessToken, $deviceToken): void {
            $refreshTokenName = str_replace(':access', ':refresh', $accessToken->name);

            $user->tokens()->where('name', $refreshTokenName)->delete();
            $accessToken->delete();
            if ($deviceToken !== null) {
                $user->deviceTokens()->where('token', $deviceToken)->delete();
            } else {
                $user->deviceTokens()->delete();
            }
        });
    }

    public function changePassword(
        User $user,
        string $currentPassword,
        string $newPassword,
        ?string $ip,
        ?string $userAgent,
    ): bool {
        if (! Hash::check($currentPassword, $user->password)) {
            return false;
        }

        $before = ['must_change_password' => $user->must_change_password];

        $user->forceFill([
            'password' => $newPassword,
            'must_change_password' => false,
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->save();
        $user->tokens()->delete();

        $this->auditService->log(
            $user->id,
            'update',
            'users',
            $user->id,
            $before,
            ['must_change_password' => false],
            $ip,
            $userAgent,
        );

        return true;
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int, user: User}
     */
    private function createTokenPair(User $user): array
    {
        $sessionId = (string) Str::uuid();
        $accessToken = $user->createToken(
            "session:{$sessionId}:access",
            ['access'],
            now()->addMinutes(15),
        );
        $refreshToken = $user->createToken(
            "session:{$sessionId}:refresh",
            ['refresh'],
            now()->addDays(7),
        );

        return [
            'access_token' => $accessToken->plainTextToken,
            'refresh_token' => $refreshToken->plainTextToken,
            'expires_in' => 900,
            'user' => $user->refresh(),
        ];
    }

    private function recordFailedLogin(
        ?User $user,
        ?string $ip,
        ?string $userAgent,
        bool $incrementCount = true,
    ): void {
        if ($incrementCount && $user !== null && $user->is_active) {
            $failedCount = $user->failed_login_count + 1;
            $attributes = ['failed_login_count' => $failedCount];

            if ($failedCount >= 5) {
                $attributes['locked_until'] = now()->addMinutes(15);
            }

            $user->forceFill($attributes)->save();
        }

        $this->auditService->log(
            $user?->id,
            'login_gagal',
            'users',
            $user?->id,
            null,
            $user === null ? null : [
                'failed_login_count' => $user->failed_login_count,
                'locked_until' => $user->locked_until?->toIso8601String(),
            ],
            $ip,
            $userAgent,
        );
    }
}
