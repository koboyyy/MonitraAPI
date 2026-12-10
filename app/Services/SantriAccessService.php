<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Database\Eloquent\Builder;

class SantriAccessService
{
    public function santriScope(User $user): Builder
    {
        $role = $user->role instanceof Role ? $user->role : Role::tryFrom((string) $user->role);

        if (in_array($role, [
            Role::Admin,
            Role::Pimpinan,
            Role::KepalaPengasuhan,
            Role::Bendahara,
        ], true)) {
            return Santri::query();
        }

        $ustadz = $user->ustadz;

        if ($role !== Role::Ustadz || $ustadz === null) {
            return Santri::query()->whereKey([]);
        }

        $ustadzId = $ustadz->id;

        return Santri::query()->where(function (Builder $query) use ($ustadzId): void {
            $query->whereHas('kelas.ustadzs', function (Builder $kelasQuery) use ($ustadzId): void {
                $kelasQuery->where('ustadzs.id', $ustadzId);
            })->orWhereHas('asrama', function (Builder $asramaQuery) use ($ustadzId): void {
                $asramaQuery->where('asramas.musyrif_id', $ustadzId);
            });
        });
    }

    public function waliOwnsSantri(User $user, int $santriId): bool
    {
        $role = $user->role instanceof Role ? $user->role : Role::tryFrom((string) $user->role);

        if ($role !== Role::Wali) {
            return false;
        }

        return Wali::query()
            ->where(function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhereHas('additionalAccounts', fn (Builder $accountsQuery) => $accountsQuery->whereKey($user->id));
            })
            ->whereHas('santris', fn (Builder $query) => $query->whereKey($santriId))
            ->exists();
    }
}
