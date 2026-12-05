<?php

namespace App\Services;

use App\Models\JenisKegiatan;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class JenisKegiatanService
{
    public function __construct(private AuditService $auditService) {}

    /**
     * @return Collection<int, JenisKegiatan>
     */
    public function kegiatanHariIni(Carbon $tanggal): Collection
    {
        $dayOfWeek = $tanggal->copy()->timezone('Asia/Jakarta')->dayOfWeek;

        return JenisKegiatan::query()
            ->where('is_active', true)
            ->orderBy('jam_mulai')
            ->orderBy('id')
            ->get()
            ->filter(fn (JenisKegiatan $kind): bool => in_array(
                $dayOfWeek,
                array_map('intval', $kind->hari ?? []),
                true,
            ))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return JenisKegiatan::query()
            ->when(isset($filters['aktif']), fn ($query) => $query->where('is_active', $filters['aktif']))
            ->when(isset($filters['kategori']), fn ($query) => $query->where('kategori', $filters['kategori']))
            ->orderBy('nama')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id): JenisKegiatan
    {
        return JenisKegiatan::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ip, ?string $userAgent): JenisKegiatan
    {
        return DB::transaction(function () use ($attributes, $actor, $ip, $userAgent): JenisKegiatan {
            $attributes['hari'] = array_map('intval', $attributes['hari']);
            $kind = JenisKegiatan::query()->create($attributes);

            $this->auditService->log(
                (int) $actor->id,
                'create',
                'jenis_kegiatan',
                $kind->id,
                null,
                $this->snapshot($kind),
                $ip,
                $userAgent,
            );

            return $kind;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        JenisKegiatan $kind,
        array $attributes,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): JenisKegiatan {
        return DB::transaction(function () use ($kind, $attributes, $actor, $ip, $userAgent): JenisKegiatan {
            $kind = JenisKegiatan::query()->whereKey($kind->id)->firstOrFail();
            $before = $this->snapshot($kind);

            if (array_key_exists('hari', $attributes)) {
                $attributes['hari'] = array_map('intval', $attributes['hari']);
            }

            $kind->fill($attributes)->save();

            $this->auditService->log(
                (int) $actor->id,
                'update',
                'jenis_kegiatan',
                $kind->id,
                $before,
                $this->snapshot($kind),
                $ip,
                $userAgent,
            );

            return $kind->refresh();
        });
    }

    public function delete(JenisKegiatan $kind, User $actor, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($kind, $actor, $ip, $userAgent): bool {
            $kind = JenisKegiatan::query()->whereKey($kind->id)->firstOrFail();
            $before = $this->snapshot($kind);
            $hasHistory = $kind->aktivitas()->exists();

            if ($hasHistory) {
                $kind->forceFill(['is_active' => false])->save();
                $after = $this->snapshot($kind->refresh());
            } else {
                $kind->delete();
                $after = null;
            }

            $this->auditService->log(
                (int) $actor->id,
                'delete',
                'jenis_kegiatan',
                $kind->id,
                $before,
                $after,
                $ip,
                $userAgent,
            );

            return $hasHistory;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(JenisKegiatan $kind): array
    {
        return [
            'id' => $kind->id,
            'nama' => $kind->nama,
            'kategori' => $kind->kategori->value,
            'hari' => $kind->hari,
            'jam_mulai' => substr((string) $kind->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $kind->jam_selesai, 0, 5),
            'wajib' => $kind->wajib,
            'is_active' => $kind->is_active,
            'kode_sistem' => $kind->kode_sistem,
        ];
    }
}
