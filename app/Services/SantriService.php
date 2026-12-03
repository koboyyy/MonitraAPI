<?php

namespace App\Services;

use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SantriService
{
    public function __construct(
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
        private TagihanService $tagihanService,
        private UangSakuService $uangSakuService,
        private KehadiranService $kehadiranService,
        private PoinService $poinService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = $this->santriAccessService->santriScope($user)
            ->with(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp']);

        return $this->applyFilters($query, $filters)
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForWali(array $filters, User $user): LengthAwarePaginator
    {
        $query = Santri::query()
            ->whereHas('wali', fn (Builder $waliQuery) => $waliQuery->where('user_id', $user->id))
            ->with(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp']);

        return $this->applyFilters($query, $filters)
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $user): Santri
    {
        return $this->santriAccessService->santriScope($user)
            ->with(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp'])
            ->findOrFail($id);
    }

    public function findForWali(int $id): Santri
    {
        return Santri::query()
            ->with(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp'])
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorId, ?string $ip, ?string $userAgent): Santri
    {
        return DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): Santri {
            $santri = Santri::query()->create($attributes);

            $this->auditService->log(
                $actorId,
                'create',
                'santri',
                $santri->id,
                null,
                $this->snapshot($santri),
                $ip,
                $userAgent,
            );

            return $santri->load(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Santri $santri,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Santri {
        return DB::transaction(function () use ($santri, $attributes, $actorId, $ip, $userAgent): Santri {
            $before = $this->snapshot($santri);
            $santri->fill($attributes)->save();

            $this->auditService->log(
                $actorId,
                'update',
                'santri',
                $santri->id,
                $before,
                $this->snapshot($santri),
                $ip,
                $userAgent,
            );

            return $santri->refresh()->load(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp']);
        });
    }

    public function archive(Santri $santri, int $actorId, ?string $ip, ?string $userAgent): Santri
    {
        return DB::transaction(function () use ($santri, $actorId, $ip, $userAgent): Santri {
            $before = $this->snapshot($santri);
            $santri->forceFill(['status' => StatusSantri::Keluar])->save();

            $this->auditService->log(
                $actorId,
                'delete',
                'santri',
                $santri->id,
                $before,
                $this->snapshot($santri),
                $ip,
                $userAgent,
            );

            return $santri->refresh()->load(['kelas:id,nama,tingkat', 'asrama:id,nama', 'wali:id,nama,no_hp']);
        });
    }

    /**
     * @return array{profil: Santri, ringkasan: array<string, mixed>}
     */
    public function summary(Santri $santri): array
    {
        $keuangan = $this->tagihanService->ringkasanKeuangan((int) $santri->id);
        $keuangan['saldo_uang_saku'] = $this->uangSakuService->hitungSaldo((int) $santri->id);
        $kehadiran = $this->kehadiranService->ringkasanSantri($santri);
        $kehadiran['persentase'] = $kehadiran['persen_hadir'];
        $poin = $this->poinService->ringkasanSantri((int) $santri->id);

        return [
            'profil' => $santri,
            'ringkasan' => [
                'kehadiran' => $kehadiran,
                'pelanggaran' => [
                    'jumlah' => $poin['jumlah_pelanggaran'],
                    'jumlah_pelanggaran' => $poin['jumlah_pelanggaran'],
                    'total_poin' => $poin['total_poin'],
                    'perlu_pembinaan' => $poin['perlu_pembinaan'],
                ],
                'perizinan' => [
                    'berjalan' => Perizinan::query()
                        ->where('santri_id', $santri->id)
                        ->whereIn('status', [StatusPerizinan::Disetujui, StatusPerizinan::SedangIzin])
                        ->count(),
                    'terlambat_kembali' => Perizinan::query()
                        ->where('santri_id', $santri->id)
                        ->where('status', StatusPerizinan::TerlambatKembali)
                        ->count(),
                    'terbaru' => [
                        'status' => Perizinan::query()
                            ->where('santri_id', $santri->id)
                            ->orderByDesc('created_at')
                            ->orderByDesc('id')
                            ->value('status'),
                    ],
                ],
                'keuangan' => $keuangan,
            ],
        ];
    }

    /**
     * @param  Builder<Santri>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Santri>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['q'])) {
            $query->where(function (Builder $searchQuery) use ($filters): void {
                $searchQuery->where('nama', 'like', '%'.$filters['q'].'%')
                    ->orWhere('nis', 'like', '%'.$filters['q'].'%');
            });
        }

        foreach (['kelas_id', 'asrama_id', 'status'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        $sort = (string) ($filters['sort'] ?? '-id');
        $descending = str_starts_with($sort, '-');
        $column = $descending ? substr($sort, 1) : $sort;
        $columns = ['id', 'nis', 'nama', 'tgl_masuk', 'status', 'created_at'];
        $column = in_array($column, $columns, true) ? $column : 'id';

        return $query->orderBy($column, $descending ? 'desc' : 'asc')->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Santri $santri): array
    {
        return [
            'id' => $santri->id,
            'nis' => $santri->nis,
            'nama' => $santri->nama,
            'jenis_kelamin' => $santri->jenis_kelamin?->value,
            'tempat_lahir' => $santri->tempat_lahir,
            'tgl_lahir' => $santri->tgl_lahir?->toDateString(),
            'alamat' => $santri->alamat,
            'kelas_id' => $santri->kelas_id,
            'asrama_id' => $santri->asrama_id,
            'wali_id' => $santri->wali_id,
            'tgl_masuk' => $santri->tgl_masuk?->toDateString(),
            'status' => $santri->status?->value,
            'foto_path' => $santri->foto_path,
        ];
    }
}
