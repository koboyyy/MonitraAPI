<?php

namespace App\Services;

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AktivitasService
{
    public function __construct(
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $santriScope = $this->santriAccessService->santriScope($user);
        $query = Aktivitas::query()
            ->whereIn('santri_id', $santriScope->select('santris.id'))
            ->with($this->relations());

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForWali(Santri $santri, array $filters): LengthAwarePaginator
    {
        $query = Aktivitas::query()
            ->where('santri_id', $santri->id)
            ->with($this->relations());

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $user): Aktivitas
    {
        $santriScope = $this->santriAccessService->santriScope($user);

        return Aktivitas::query()
            ->whereIn('santri_id', $santriScope->select('santris.id'))
            ->with($this->relations())
            ->findOrFail($id);
    }

    public function findForWali(int $santriId, User $user): Santri
    {
        if (! $this->santriAccessService->waliOwnsSantri($user, $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        return Santri::query()->findOrFail($santriId);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ip, ?string $userAgent): Aktivitas
    {
        if (! $this->santriAccessService->santriScope($actor)->whereKey($attributes['santri_id'])->exists()) {
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }

        return DB::transaction(function () use ($attributes, $actor, $ip, $userAgent): Aktivitas {
            $kind = $this->activeKind((int) $attributes['jenis_kegiatan_id']);
            $this->validateDetail($kind, $attributes['detail'] ?? null, array_key_exists('detail', $attributes));
            $activity = Aktivitas::query()->create([
                ...$attributes,
                'dicatat_oleh' => $actor->id,
            ]);

            $this->auditService->log(
                (int) $actor->id,
                'create',
                'aktivitas',
                $activity->id,
                null,
                $this->snapshot($activity),
                $ip,
                $userAgent,
            );

            return $activity->load($this->relations());
        });
    }

    /**
     * @param  array{jenis_kegiatan_id: int, tanggal: string, items: array<int, array<string, mixed>>}  $attributes
     * @return Collection<int, Aktivitas>
     */
    public function createBulk(array $attributes, User $actor, ?string $ip, ?string $userAgent): Collection
    {
        return DB::transaction(function () use ($attributes, $actor, $ip, $userAgent): Collection {
            $kind = $this->activeKind((int) $attributes['jenis_kegiatan_id']);
            $items = $attributes['items'];
            $santriIds = collect($items)->pluck('santri_id')->map(fn ($id): int => (int) $id)->unique();
            $allowedIds = $this->santriAccessService->santriScope($actor)
                ->whereIn('id', $santriIds)
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->all();
            $errors = [];

            foreach ($items as $index => $item) {
                if (! in_array((int) $item['santri_id'], $allowedIds, true)) {
                    $errors["items.{$index}.santri_id"] = 'Santri berada di luar cakupan ustadz.';
                }

                try {
                    $this->validateDetail($kind, $item['detail'] ?? null, array_key_exists('detail', $item));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        $errors["items.{$index}.{$field}"] = $messages[0];
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $activityIds = [];

            foreach ($items as $item) {
                $activity = Aktivitas::query()->create([
                    'santri_id' => $item['santri_id'],
                    'jenis_kegiatan_id' => $kind->id,
                    'tanggal' => $attributes['tanggal'],
                    'ringkasan' => $item['ringkasan'],
                    'detail' => $item['detail'] ?? null,
                    'dicatat_oleh' => $actor->id,
                ]);
                $this->auditService->log(
                    (int) $actor->id,
                    'create',
                    'aktivitas',
                    $activity->id,
                    null,
                    $this->snapshot($activity),
                    $ip,
                    $userAgent,
                );
                $activityIds[] = $activity->id;
            }

            return Aktivitas::query()
                ->whereKey($activityIds)
                ->with($this->relations())
                ->get();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        int $id,
        array $attributes,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Aktivitas {
        $activity = $this->find($id, $actor);
        $role = $actor->role;
        $withinCorrectionWindow = now()->startOfDay()->lessThanOrEqualTo($activity->tanggal->copy()->addDays(7));
        $isOriginalRecorder = $role === Role::Ustadz && (int) $activity->dicatat_oleh === (int) $actor->id;
        $isHead = $role === Role::KepalaPengasuhan;

        if ($role !== Role::Admin && (! $withinCorrectionWindow || (! $isOriginalRecorder && ! $isHead))) {
            throw new AuthorizationException('Aktivitas hanya dapat dikoreksi dalam 7 hari oleh pencatat atau kepala pengasuhan.');
        }

        return DB::transaction(function () use ($activity, $attributes, $actor, $ip, $userAgent): Aktivitas {
            $activity = Aktivitas::query()->whereKey($activity->id)->firstOrFail();
            $before = $this->snapshot($activity);

            if (array_key_exists('detail', $attributes)) {
                $this->validateDetail($activity->jenisKegiatan, $attributes['detail'], true);
            }

            $activity->fill($attributes)->save();
            $this->auditService->log(
                (int) $actor->id,
                'update',
                'aktivitas',
                $activity->id,
                $before,
                $this->snapshot($activity->refresh()),
                $ip,
                $userAgent,
            );

            return $activity->load($this->relations());
        });
    }

    public function delete(int $id, User $actor, ?string $ip, ?string $userAgent): void
    {
        $activity = $this->find($id, $actor);

        DB::transaction(function () use ($activity, $actor, $ip, $userAgent): void {
            $before = $this->snapshot($activity);
            $activity->delete();
            $this->auditService->log(
                (int) $actor->id,
                'delete',
                'aktivitas',
                $activity->id,
                $before,
                null,
                $ip,
                $userAgent,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     baris: list<array<string, mixed>>,
     *     total: array<string, int|float|null>,
     * }
     */
    public function rekapLaporan(array $filters, User $user): array
    {
        if (isset($filters['santri_id'])
            && ! $this->santriAccessService->santriScope($user)->whereKey((int) $filters['santri_id'])->exists()) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [(int) $filters['santri_id']]);
        }

        $dari = isset($filters['dari'])
            ? Carbon::parse((string) $filters['dari'])->toDateString()
            : null;
        $sampai = isset($filters['sampai'])
            ? Carbon::parse((string) $filters['sampai'])->toDateString()
            : null;

        $query = Aktivitas::query()
            ->join('jenis_kegiatan', 'jenis_kegiatan.id', '=', 'aktivitas.jenis_kegiatan_id')
            ->whereIn('aktivitas.santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->when(isset($filters['santri_id']), fn (Builder $builder) => $builder->where('aktivitas.santri_id', (int) $filters['santri_id']))
            ->when(isset($filters['kelas_id']), fn (Builder $builder) => $builder->whereIn(
                'aktivitas.santri_id',
                Santri::query()->where('kelas_id', (int) $filters['kelas_id'])->select('id'),
            ))
            ->when(isset($filters['kategori']), function (Builder $builder) use ($filters): void {
                $kategori = $filters['kategori'] instanceof KategoriKegiatan
                    ? $filters['kategori']->value
                    : (string) $filters['kategori'];
                $builder->where('jenis_kegiatan.kategori', $kategori);
            })
            ->when($dari !== null, fn (Builder $builder) => $builder->whereDate('aktivitas.tanggal', '>=', $dari))
            ->when($sampai !== null, fn (Builder $builder) => $builder->whereDate('aktivitas.tanggal', '<=', $sampai))
            ->select([
                'aktivitas.id',
                'aktivitas.santri_id',
                'aktivitas.detail',
                'jenis_kegiatan.kategori',
            ]);

        [$perSantri, $totals] = $this->aggregateAktivitasQuery($query);

        if ($perSantri === []) {
            return [
                'baris' => [],
                'total' => $this->finalizeAktivitasAggregate($totals),
            ];
        }

        $santris = Santri::query()
            ->with('kelas:id,nama')
            ->whereIn('id', array_keys($perSantri))
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nis', 'nama', 'kelas_id']);

        $baris = [];
        foreach ($santris as $santri) {
            $agg = $this->finalizeAktivitasAggregate($perSantri[(int) $santri->id]);
            $baris[] = [
                'santri_id' => (int) $santri->id,
                'nis' => $santri->nis,
                'nama' => $santri->nama,
                'kelas' => $santri->kelas?->nama ?? '-',
                ...$agg,
            ];
        }

        return [
            'baris' => $baris,
            'total' => $this->finalizeAktivitasAggregate($totals),
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    public function ringkasanSantriPeriode(int $santriId, Carbon $dari, Carbon $sampai): array
    {
        $query = Aktivitas::query()
            ->join('jenis_kegiatan', 'jenis_kegiatan.id', '=', 'aktivitas.jenis_kegiatan_id')
            ->where('aktivitas.santri_id', $santriId)
            ->whereDate('aktivitas.tanggal', '>=', $dari->toDateString())
            ->whereDate('aktivitas.tanggal', '<=', $sampai->toDateString())
            ->select([
                'aktivitas.id',
                'aktivitas.santri_id',
                'aktivitas.detail',
                'jenis_kegiatan.kategori',
            ]);

        [, $totals] = $this->aggregateAktivitasQuery($query);

        return $this->finalizeAktivitasAggregate($totals);
    }

    /**
     * @param  Builder<Aktivitas>  $query
     * @return array{0: array<int, array<string, int>>, 1: array<string, int>}
     */
    private function aggregateAktivitasQuery(Builder $query): array
    {
        $perSantri = [];
        $totals = $this->emptyAktivitasAggregate();

        $query->orderBy('aktivitas.id')->chunkById(500, function (Collection $rows) use (&$perSantri, &$totals): void {
            foreach ($rows as $row) {
                $santriId = (int) $row->santri_id;

                if (! isset($perSantri[$santriId])) {
                    $perSantri[$santriId] = $this->emptyAktivitasAggregate();
                }

                $kategori = (string) $row->getRawOriginal('kategori');

                if (array_key_exists($kategori, $perSantri[$santriId])) {
                    $perSantri[$santriId][$kategori]++;
                    $totals[$kategori]++;
                }

                $perSantri[$santriId]['total_aktivitas']++;
                $totals['total_aktivitas']++;

                if ($kategori === KategoriKegiatan::Tahfidz->value) {
                    $perSantri[$santriId]['jumlah_setoran_tahfidz']++;
                    $totals['jumlah_setoran_tahfidz']++;

                    $detail = is_array($row->detail) ? $row->detail : null;
                    if ($detail !== null && isset($detail['ayat_awal'], $detail['ayat_akhir'])) {
                        $ayat = max(0, (int) $detail['ayat_akhir'] - (int) $detail['ayat_awal'] + 1);
                        $perSantri[$santriId]['total_ayat'] += $ayat;
                        $totals['total_ayat'] += $ayat;
                    }

                    if ($detail !== null && array_key_exists('nilai', $detail) && $detail['nilai'] !== null) {
                        $nilai = (int) $detail['nilai'];
                        $perSantri[$santriId]['_sum_nilai'] += $nilai;
                        $perSantri[$santriId]['_count_nilai']++;
                        $totals['_sum_nilai'] += $nilai;
                        $totals['_count_nilai']++;
                    }
                }
            }
        }, 'aktivitas.id', 'id');

        return [$perSantri, $totals];
    }

    /**
     * @return array<string, int>
     */
    private function emptyAktivitasAggregate(): array
    {
        return [
            KategoriKegiatan::Ibadah->value => 0,
            KategoriKegiatan::Belajar->value => 0,
            KategoriKegiatan::Tahfidz->value => 0,
            KategoriKegiatan::Piket->value => 0,
            KategoriKegiatan::Ekskul->value => 0,
            KategoriKegiatan::Lainnya->value => 0,
            'total_aktivitas' => 0,
            'jumlah_setoran_tahfidz' => 0,
            'total_ayat' => 0,
            '_sum_nilai' => 0,
            '_count_nilai' => 0,
        ];
    }

    /**
     * @param  array<string, int>  $agg
     * @return array<string, int|float|null>
     */
    private function finalizeAktivitasAggregate(array $agg): array
    {
        $rata = $agg['_count_nilai'] > 0
            ? round($agg['_sum_nilai'] / $agg['_count_nilai'], 1)
            : null;

        return [
            KategoriKegiatan::Ibadah->value => $agg[KategoriKegiatan::Ibadah->value],
            KategoriKegiatan::Belajar->value => $agg[KategoriKegiatan::Belajar->value],
            KategoriKegiatan::Tahfidz->value => $agg[KategoriKegiatan::Tahfidz->value],
            KategoriKegiatan::Piket->value => $agg[KategoriKegiatan::Piket->value],
            KategoriKegiatan::Ekskul->value => $agg[KategoriKegiatan::Ekskul->value],
            KategoriKegiatan::Lainnya->value => $agg[KategoriKegiatan::Lainnya->value],
            'total_aktivitas' => $agg['total_aktivitas'],
            'jumlah_setoran_tahfidz' => $agg['jumlah_setoran_tahfidz'],
            'total_ayat' => $agg['total_ayat'],
            'rata_nilai_tahfidz' => $rata,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Aktivitas>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['santri_id']), fn (Builder $builder) => $builder->where('santri_id', $filters['santri_id']))
            ->when(isset($filters['kelas_id']), fn (Builder $builder) => $builder->whereHas(
                'santri',
                fn (Builder $santriQuery) => $santriQuery->where('kelas_id', $filters['kelas_id']),
            ))
            ->when(isset($filters['jenis_kegiatan_id']), fn (Builder $builder) => $builder->where(
                'jenis_kegiatan_id',
                $filters['jenis_kegiatan_id'],
            ))
            ->when(isset($filters['kategori']), fn (Builder $builder) => $builder->whereHas(
                'jenisKegiatan',
                fn (Builder $kindQuery) => $kindQuery->where('kategori', $filters['kategori']),
            ))
            ->when(isset($filters['dari']), fn (Builder $builder) => $builder->whereDate('tanggal', '>=', $filters['dari']))
            ->when(isset($filters['sampai']), fn (Builder $builder) => $builder->whereDate('tanggal', '<=', $filters['sampai']));
    }

    private function activeKind(int $id): JenisKegiatan
    {
        $kind = JenisKegiatan::query()->findOrFail($id);

        if (! $kind->is_active) {
            throw ValidationException::withMessages([
                'jenis_kegiatan_id' => 'Jenis kegiatan tidak aktif.',
            ]);
        }

        return $kind;
    }

    /**
     * @param  array<string, mixed>|null  $detail
     */
    private function validateDetail(JenisKegiatan $kind, ?array $detail, bool $isProvided): void
    {
        $isTahfidz = $kind->kategori === KategoriKegiatan::Tahfidz;

        if ($isTahfidz && (! $isProvided || $detail === null)) {
            throw ValidationException::withMessages([
                'detail' => 'Detail wajib diisi untuk kegiatan tahfidz.',
            ]);
        }

        if (! $isTahfidz && $isProvided && $detail !== null) {
            throw ValidationException::withMessages([
                'detail' => 'Detail hanya berlaku untuk kegiatan tahfidz.',
            ]);
        }

        if ($detail === null) {
            return;
        }

        $errors = [];

        if (! isset($detail['surah']) || ! is_int($detail['surah']) || $detail['surah'] < 1 || $detail['surah'] > 114) {
            $errors['detail.surah'] = 'Surah harus berupa integer antara 1 dan 114.';
        }

        if (! isset($detail['ayat_awal']) || ! is_int($detail['ayat_awal']) || $detail['ayat_awal'] < 1) {
            $errors['detail.ayat_awal'] = 'Ayat awal harus berupa integer minimal 1.';
        }

        if (! isset($detail['ayat_akhir']) || ! is_int($detail['ayat_akhir'])
            || (isset($detail['ayat_awal']) && $detail['ayat_akhir'] < $detail['ayat_awal'])) {
            $errors['detail.ayat_akhir'] = 'Ayat akhir harus lebih besar atau sama dengan ayat awal.';
        }

        if (array_key_exists('nilai', $detail)
            && (! is_int($detail['nilai']) || $detail['nilai'] < 0 || $detail['nilai'] > 100)) {
            $errors['detail.nilai'] = 'Nilai harus berupa integer antara 0 dan 100.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'santri:id,nis,nama',
            'jenisKegiatan:id,nama,kategori,is_active',
            'pencatat:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Aktivitas $activity): array
    {
        return [
            'id' => $activity->id,
            'santri_id' => $activity->santri_id,
            'jenis_kegiatan_id' => $activity->jenis_kegiatan_id,
            'tanggal' => $activity->tanggal?->toDateString(),
            'ringkasan' => $activity->ringkasan,
            'detail' => $activity->detail,
            'dicatat_oleh' => $activity->dicatat_oleh,
        ];
    }
}
