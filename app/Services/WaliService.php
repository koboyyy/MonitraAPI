<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ConflictException;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WaliService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Wali::query()->withCount('santris');

        if (isset($filters['q'])) {
            $query->where(function ($query) use ($filters): void {
                $query->where('nama', 'like', '%'.$filters['q'].'%')
                    ->orWhere('no_hp', 'like', '%'.$filters['q'].'%');
            });
        }

        return $query->orderBy('nama')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): Wali
    {
        return Wali::query()->withCount('santris')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{wali: Wali, password_awal: string}
     */
    public function create(
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
        ?string $firstSantriNis = null,
    ): array {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent, $firstSantriNis): array {
            $username = $attributes['no_hp'];

            if (User::query()->where('username', $username)->exists()) {
                if ($firstSantriNis === null) {
                    throw new ConflictException(__('api.data_induk.wali_username_conflict'));
                }

                $username = $firstSantriNis;
            }

            if (User::query()->where('username', $username)->exists()) {
                throw new ConflictException(__('api.data_induk.wali_username_conflict'));
            }

            $passwordAwal = 'A'.random_int(0, 9).Str::random(16);
            $user = User::query()->create([
                'name' => $attributes['nama'],
                'username' => $username,
                'phone' => $attributes['no_hp'],
                'password' => $passwordAwal,
                'role' => Role::Wali,
                'is_active' => true,
                'must_change_password' => true,
            ]);

            $wali = Wali::query()->create([
                ...$attributes,
                'user_id' => $user->id,
            ]);

            $this->auditService->log(
                $actorId,
                'create',
                'wali',
                $wali->id,
                null,
                $this->snapshot($wali),
                $ip,
                $userAgent,
            );

            return ['wali' => $wali, 'password_awal' => $passwordAwal];
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Wali $wali,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Wali {
        return DB::transaction(function () use ($wali, $attributes, $actorId, $ip, $userAgent): Wali {
            $before = $this->snapshot($wali);
            $wali->fill($attributes)->save();
            $wali->user()->update([
                'name' => $wali->nama,
                'phone' => $wali->no_hp,
            ]);

            $this->auditService->log(
                $actorId,
                'update',
                'wali',
                $wali->id,
                $before,
                $this->snapshot($wali),
                $ip,
                $userAgent,
            );

            return $wali->refresh()->loadCount('santris');
        });
    }

    public function delete(Wali $wali, int $actorId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($wali, $actorId, $ip, $userAgent): void {
            if ($wali->santris()->exists()) {
                throw new ConflictException(__('api.data_induk.wali_has_santri'));
            }

            $user = $wali->user;
            $this->auditService->log(
                $actorId,
                'delete',
                'wali',
                $wali->id,
                $this->snapshot($wali),
                null,
                $ip,
                $userAgent,
            );

            $wali->delete();
            $user->tokens()->delete();
            $user->delete();
        });
    }

    public function findByPhone(string $noHp): ?Wali
    {
        $walis = Wali::query()->where('no_hp', $noHp)->limit(2)->get();

        if ($walis->count() > 1) {
            throw new ConflictException(__('api.data_induk.duplicate_wali_phone'));
        }

        return $walis->first();
    }

    /**
     * @param  array<int, string>  $phoneNumbers
     * @return Collection<int, Wali>
     */
    public function listByPhoneNumbers(array $phoneNumbers): Collection
    {
        return Wali::query()->whereIn('no_hp', $phoneNumbers)->get();
    }

    /**
     * @return array{id: int, user_id: int, nama: string, no_hp: string, alamat: ?string, pekerjaan: ?string}
     */
    private function snapshot(Wali $wali): array
    {
        return [
            'id' => $wali->id,
            'user_id' => $wali->user_id,
            'nama' => $wali->nama,
            'no_hp' => $wali->no_hp,
            'alamat' => $wali->alamat,
            'pekerjaan' => $wali->pekerjaan,
        ];
    }
}
