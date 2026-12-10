<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WaliRegistrationService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function register(array $attributes, ?string $ip, ?string $userAgent): User
    {
        return DB::transaction(function () use ($attributes, $ip, $userAgent): User {
            $santri = Santri::query()
                ->with('wali')
                ->where('nis', $attributes['nis'])
                ->first();

            if ($santri?->wali === null) {
                throw ValidationException::withMessages([
                    'nis' => [__('api.auth.registration_nis_invalid')],
                ]);
            }

            $user = User::query()->create([
                'name' => $attributes['nama'],
                'username' => 'wali-'.Str::uuid(),
                'email' => $attributes['email'],
                'phone' => $attributes['no_hp'],
                'password' => $attributes['password'],
                'role' => Role::Wali,
                'is_active' => true,
                'must_change_password' => false,
            ]);

            $santri->wali->additionalAccounts()->attach($user->id);

            $this->auditService->log(
                $user->id,
                'create',
                'users',
                $user->id,
                null,
                [
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => Role::Wali->value,
                    'is_active' => $user->is_active,
                    'must_change_password' => $user->must_change_password,
                ],
                $ip,
                $userAgent,
            );

            $this->auditService->log(
                $user->id,
                'create',
                'wali_accounts',
                $user->id,
                null,
                [
                    'wali_id' => $santri->wali_id,
                    'user_id' => $user->id,
                ],
                $ip,
                $userAgent,
            );

            return $user;
        });
    }
}
