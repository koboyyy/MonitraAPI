<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ConflictException;
use App\Models\Asrama;
use App\Models\User;
use App\Models\Ustadz;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UstadzService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Ustadz::query()->with(['kelas:id,nama', 'asramas:id,nama,musyrif_id']);

        if (isset($filters['q'])) {
            $query->where(function ($query) use ($filters): void {
                $query->where('nama', 'like', '%'.$filters['q'].'%')
                    ->orWhere('no_hp', 'like', '%'.$filters['q'].'%');
            });
        }

        return $query->orderBy('nama')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): Ustadz
    {
        return Ustadz::query()->with(['kelas:id,nama', 'asramas:id,nama,musyrif_id'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{ustadz: Ustadz, password_awal: string}
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): array
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): array {
            $username = $attributes['no_hp'];

            if (User::query()->where('username', $username)->exists()) {
                throw new ConflictException(__('api.data_induk.ustadz_username_conflict'));
            }

            $passwordAwal = 'A'.random_int(0, 9).Str::random(16);
            $user = User::query()->create([
                'name' => $attributes['nama'],
                'username' => $username,
                'phone' => $attributes['no_hp'],
                'password' => $passwordAwal,
                'role' => Role::Ustadz,
                'is_active' => true,
                'must_change_password' => true,
            ]);

            $ustadz = Ustadz::query()->create([
                ...Arr::only($attributes, ['nama', 'no_hp', 'jabatan']),
                'user_id' => $user->id,
            ]);

            $ustadz->kelas()->sync($attributes['kelas_ids'] ?? []);
            $this->assignAsramas($ustadz, $attributes['asrama_ids'] ?? []);

            $this->auditService->log(
                $actorId,
                'create',
                'ustadz',
                $ustadz->id,
                null,
                $this->snapshot($ustadz),
                $ip,
                $userAgent,
            );

            return ['ustadz' => $ustadz->load(['kelas:id,nama', 'asramas:id,nama,musyrif_id']), 'password_awal' => $passwordAwal];
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Ustadz $ustadz,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Ustadz {
        return DB::transaction(function () use ($ustadz, $attributes, $actorId, $ip, $userAgent): Ustadz {
            $before = $this->snapshot($ustadz);
            $ustadz->fill(Arr::only($attributes, ['nama', 'no_hp', 'jabatan']))->save();
            $ustadz->user()->update([
                'name' => $ustadz->nama,
                'phone' => $ustadz->no_hp,
            ]);

            if (array_key_exists('kelas_ids', $attributes)) {
                $ustadz->kelas()->sync($attributes['kelas_ids'] ?? []);
            }

            if (array_key_exists('asrama_ids', $attributes)) {
                $this->assignAsramas($ustadz, $attributes['asrama_ids'] ?? []);
            }

            $this->auditService->log(
                $actorId,
                'update',
                'ustadz',
                $ustadz->id,
                $before,
                $this->snapshot($ustadz),
                $ip,
                $userAgent,
            );

            return $ustadz->refresh()->load(['kelas:id,nama', 'asramas:id,nama,musyrif_id']);
        });
    }

    public function delete(Ustadz $ustadz, int $actorId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($ustadz, $actorId, $ip, $userAgent): void {
            if ($ustadz->kelas()->exists() || $ustadz->asramas()->exists()) {
                throw new ConflictException(__('api.data_induk.ustadz_has_assignments'));
            }

            $user = $ustadz->user;
            $this->auditService->log(
                $actorId,
                'delete',
                'ustadz',
                $ustadz->id,
                $this->snapshot($ustadz),
                null,
                $ip,
                $userAgent,
            );

            $ustadz->delete();
            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * @param  array<int, int>  $asramaIds
     */
    private function assignAsramas(Ustadz $ustadz, array $asramaIds): void
    {
        $ustadz->asramas()->update(['musyrif_id' => null]);

        if ($asramaIds !== []) {
            Asrama::query()->whereIn('id', $asramaIds)->update(['musyrif_id' => $ustadz->id]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Ustadz $ustadz): array
    {
        $ustadz->load(['kelas:id,nama', 'asramas:id,nama,musyrif_id']);

        return [
            'id' => $ustadz->id,
            'user_id' => $ustadz->user_id,
            'nama' => $ustadz->nama,
            'no_hp' => $ustadz->no_hp,
            'jabatan' => $ustadz->jabatan,
            'kelas_ids' => $ustadz->kelas->modelKeys(),
            'asrama_ids' => $ustadz->asramas->modelKeys(),
        ];
    }
}
