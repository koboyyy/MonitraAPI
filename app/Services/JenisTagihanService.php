<?php

namespace App\Services;

use App\Models\JenisTagihan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class JenisTagihanService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return JenisTagihan::query()
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $query->where('nama', 'like', '%'.$filters['q'].'%');
            })
            ->when(isset($filters['is_active']), fn (Builder $query) => $query->where('is_active', $filters['is_active']))
            ->orderBy('nama')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): JenisTagihan
    {
        return JenisTagihan::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): JenisTagihan
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): JenisTagihan {
            $jenisTagihan = JenisTagihan::query()->create($attributes);

            $this->auditService->log(
                $actorId,
                'create',
                'jenis_tagihan',
                $jenisTagihan->id,
                null,
                $this->snapshot($jenisTagihan),
                $ip,
                $userAgent,
            );

            return $jenisTagihan;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        JenisTagihan $jenisTagihan,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): JenisTagihan {
        return DB::transaction(function () use ($jenisTagihan, $attributes, $actorId, $ip, $userAgent): JenisTagihan {
            $before = $this->snapshot($jenisTagihan);
            $jenisTagihan->fill($attributes)->save();

            $this->auditService->log(
                $actorId,
                'update',
                'jenis_tagihan',
                $jenisTagihan->id,
                $before,
                $this->snapshot($jenisTagihan),
                $ip,
                $userAgent,
            );

            return $jenisTagihan->refresh();
        });
    }

    public function deactivate(
        JenisTagihan $jenisTagihan,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): JenisTagihan {
        return DB::transaction(function () use ($jenisTagihan, $actorId, $ip, $userAgent): JenisTagihan {
            $before = $this->snapshot($jenisTagihan);

            if (! $jenisTagihan->is_active) {
                return $jenisTagihan->refresh();
            }

            $jenisTagihan->forceFill(['is_active' => false])->save();
            $this->auditService->log(
                $actorId,
                'update',
                'jenis_tagihan',
                $jenisTagihan->id,
                $before,
                $this->snapshot($jenisTagihan),
                $ip,
                $userAgent,
            );

            return $jenisTagihan->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(JenisTagihan $jenisTagihan): array
    {
        return [
            'id' => $jenisTagihan->id,
            'nama' => $jenisTagihan->nama,
            'nominal_default' => $jenisTagihan->nominal_default,
            'periodik' => $jenisTagihan->periodik,
            'is_active' => $jenisTagihan->is_active,
        ];
    }
}
