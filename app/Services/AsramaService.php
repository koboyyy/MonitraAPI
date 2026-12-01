<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\Asrama;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AsramaService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Asrama::query()->with('musyrif:id,nama');

        if (isset($filters['q'])) {
            $query->where('nama', 'like', '%'.$filters['q'].'%');
        }

        return $query->orderBy('nama')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): Asrama
    {
        return Asrama::query()->with('musyrif:id,nama')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): Asrama
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): Asrama {
            $asrama = Asrama::query()->create($attributes);

            $this->auditService->log(
                $actorId,
                'create',
                'asrama',
                $asrama->id,
                null,
                $this->snapshot($asrama),
                $ip,
                $userAgent,
            );

            return $asrama->load('musyrif:id,nama');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Asrama $asrama,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Asrama {
        return DB::transaction(function () use ($asrama, $attributes, $actorId, $ip, $userAgent): Asrama {
            $before = $this->snapshot($asrama);
            $asrama->fill($attributes)->save();

            $this->auditService->log(
                $actorId,
                'update',
                'asrama',
                $asrama->id,
                $before,
                $this->snapshot($asrama),
                $ip,
                $userAgent,
            );

            return $asrama->refresh()->load('musyrif:id,nama');
        });
    }

    public function delete(Asrama $asrama, int $actorId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($asrama, $actorId, $ip, $userAgent): void {
            if ($asrama->santris()->exists() || $asrama->musyrif_id !== null) {
                throw new ConflictException(__('api.data_induk.asrama_has_santri'));
            }

            $this->auditService->log(
                $actorId,
                'delete',
                'asrama',
                $asrama->id,
                $this->snapshot($asrama),
                null,
                $ip,
                $userAgent,
            );

            $asrama->delete();
        });
    }

    /**
     * @return array{id: int, nama: string, kapasitas: int, musyrif_id: ?int}
     */
    private function snapshot(Asrama $asrama): array
    {
        return [
            'id' => $asrama->id,
            'nama' => $asrama->nama,
            'kapasitas' => $asrama->kapasitas,
            'musyrif_id' => $asrama->musyrif_id,
        ];
    }
}
