<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\Kelas;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class KelasService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Kelas::query();

        if (isset($filters['q'])) {
            $query->where('nama', 'like', '%'.$filters['q'].'%');
        }

        return $query->orderBy('nama')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): Kelas
    {
        return Kelas::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): Kelas
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): Kelas {
            $kelas = Kelas::query()->create($attributes);

            $this->auditService->log(
                $actorId,
                'create',
                'kelas',
                $kelas->id,
                null,
                $this->snapshot($kelas),
                $ip,
                $userAgent,
            );

            return $kelas;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Kelas $kelas,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Kelas {
        return DB::transaction(function () use ($kelas, $attributes, $actorId, $ip, $userAgent): Kelas {
            $before = $this->snapshot($kelas);
            $kelas->fill($attributes)->save();

            $this->auditService->log(
                $actorId,
                'update',
                'kelas',
                $kelas->id,
                $before,
                $this->snapshot($kelas),
                $ip,
                $userAgent,
            );

            return $kelas->refresh();
        });
    }

    public function delete(Kelas $kelas, int $actorId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($kelas, $actorId, $ip, $userAgent): void {
            if ($kelas->santris()->exists() || $kelas->ustadzs()->exists()) {
                throw new ConflictException(__('api.data_induk.kelas_has_santri'));
            }

            $this->auditService->log(
                $actorId,
                'delete',
                'kelas',
                $kelas->id,
                $this->snapshot($kelas),
                null,
                $ip,
                $userAgent,
            );

            $kelas->delete();
        });
    }

    /**
     * @return array{id: int, nama: string, tingkat: string}
     */
    private function snapshot(Kelas $kelas): array
    {
        return [
            'id' => $kelas->id,
            'nama' => $kelas->nama,
            'tingkat' => $kelas->tingkat,
        ];
    }
}
