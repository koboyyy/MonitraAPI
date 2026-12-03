<?php

namespace App\Services;

use App\Models\JenisPelanggaran;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class JenisPelanggaranService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = JenisPelanggaran::query();

        if (array_key_exists('aktif', $filters) && $filters['aktif'] !== null) {
            $aktif = filter_var($filters['aktif'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($aktif !== null) {
                $query->where('is_active', $aktif);
            }
        }

        if (isset($filters['kategori'])) {
            $query->where('kategori', $filters['kategori']);
        }

        return $query->orderBy('nama')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): JenisPelanggaran
    {
        return JenisPelanggaran::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): JenisPelanggaran
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): JenisPelanggaran {
            $jenis = JenisPelanggaran::query()->create([
                'nama' => trim((string) $attributes['nama']),
                'kategori' => $attributes['kategori'],
                'poin' => (int) $attributes['poin'],
                'is_active' => $attributes['is_active'] ?? true,
            ]);

            $this->auditService->log(
                $actorId,
                'create',
                'jenis_pelanggaran',
                $jenis->id,
                null,
                $this->snapshot($jenis),
                $ip,
                $userAgent,
            );

            return $jenis;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        JenisPelanggaran $jenis,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): JenisPelanggaran {
        return DB::transaction(function () use ($jenis, $attributes, $actorId, $ip, $userAgent): JenisPelanggaran {
            $before = $this->snapshot($jenis);

            if (isset($attributes['nama'])) {
                $attributes['nama'] = trim((string) $attributes['nama']);
            }

            $jenis->update($attributes);
            $jenis->refresh();

            $this->auditService->log(
                $actorId,
                'update',
                'jenis_pelanggaran',
                $jenis->id,
                $before,
                $this->snapshot($jenis),
                $ip,
                $userAgent,
            );

            return $jenis;
        });
    }

    /**
     * Deactivate when referenced by existing violations; hard delete otherwise.
     */
    public function delete(JenisPelanggaran $jenis, int $actorId, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($jenis, $actorId, $ip, $userAgent): bool {
            $before = $this->snapshot($jenis);

            if ($jenis->pelanggarans()->exists()) {
                $jenis->update(['is_active' => false]);
                $jenis->refresh();

                $this->auditService->log(
                    $actorId,
                    'delete',
                    'jenis_pelanggaran',
                    $jenis->id,
                    $before,
                    $this->snapshot($jenis),
                    $ip,
                    $userAgent,
                );

                return true;
            }

            $jenisId = $jenis->id;
            $jenis->delete();

            $this->auditService->log(
                $actorId,
                'delete',
                'jenis_pelanggaran',
                $jenisId,
                $before,
                null,
                $ip,
                $userAgent,
            );

            return false;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(JenisPelanggaran $jenis): array
    {
        return [
            'id' => $jenis->id,
            'nama' => $jenis->nama,
            'kategori' => $jenis->kategori->value,
            'poin' => $jenis->poin,
            'is_active' => $jenis->is_active,
        ];
    }
}
