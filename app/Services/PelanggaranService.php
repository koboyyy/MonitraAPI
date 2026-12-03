<?php

namespace App\Services;

use App\Enums\KategoriPelanggaran;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Models\JenisPelanggaran;
use App\Models\Pelanggaran;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PelanggaranService
{
    public function __construct(
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
        private NotifyService $notifyService,
    ) {}

    /**
     * @return list<array{label: string, nilai: int}>
     */
    public function rekapKategoriPeriode(Carbon $dari, Carbon $sampai, ?User $user = null): array
    {
        $query = Pelanggaran::query()
            ->join('santris', 'santris.id', '=', 'pelanggaran.santri_id')
            ->join('jenis_pelanggaran', 'jenis_pelanggaran.id', '=', 'pelanggaran.jenis_pelanggaran_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereBetween('pelanggaran.tanggal', [
                $dari->toDateString(),
                $sampai->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ]);

        if ($user !== null) {
            $query->whereIn(
                'pelanggaran.santri_id',
                $this->santriAccessService->santriScope($user)->select('santris.id'),
            );
        }

        $counts = $query->groupBy('jenis_pelanggaran.kategori')
            ->select('jenis_pelanggaran.kategori')
            ->selectRaw('COUNT(*) as total')
            ->pluck('total', 'jenis_pelanggaran.kategori');

        $series = [];
        foreach (KategoriPelanggaran::cases() as $kategori) {
            $series[] = [
                'label' => $kategori->value,
                'nilai' => (int) ($counts->get($kategori->value) ?? 0),
            ];
        }

        return $series;
    }

    /**
     * @return Collection<int, Pelanggaran>
     */
    public function terbaru(int $limit, ?User $user = null): Collection
    {
        $query = Pelanggaran::query()
            ->whereHas('santri', fn (Builder $q) => $q->where('status', StatusSantri::Aktif->value))
            ->with([
                'santri:id,nis,nama',
                'jenisPelanggaran:id,nama,kategori,poin',
            ]);

        if ($user !== null) {
            $query->whereIn(
                'santri_id',
                $this->santriAccessService->santriScope($user)->select('santris.id'),
            );
        }

        return $query->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'santri_id', 'jenis_pelanggaran_id', 'tanggal', 'poin']);
    }

    /**
     * @return array<int, array{ringan: int, sedang: int, berat: int, total_pelanggaran: int}>
     */
    public function rekapPerSantriPeriode(
        Carbon $dari,
        Carbon $sampai,
        User $user,
        ?int $kelasId = null,
        ?KategoriPelanggaran $kategori = null,
    ): array {
        $rows = Pelanggaran::query()
            ->join('jenis_pelanggaran', 'jenis_pelanggaran.id', '=', 'pelanggaran.jenis_pelanggaran_id')
            ->whereIn('pelanggaran.santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->when($kelasId !== null, fn (Builder $query) => $query->whereIn(
                'pelanggaran.santri_id',
                Santri::query()->where('kelas_id', $kelasId)->select('id'),
            ))
            ->when($kategori !== null, fn (Builder $query) => $query->where('jenis_pelanggaran.kategori', $kategori->value))
            ->whereDate('pelanggaran.tanggal', '>=', $dari->toDateString())
            ->whereDate('pelanggaran.tanggal', '<=', $sampai->toDateString())
            ->groupBy('pelanggaran.santri_id', 'jenis_pelanggaran.kategori')
            ->select('pelanggaran.santri_id', 'jenis_pelanggaran.kategori')
            ->selectRaw('COUNT(*) as total')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $santriId = (int) $row->santri_id;
            if (! isset($result[$santriId])) {
                $result[$santriId] = [
                    KategoriPelanggaran::Ringan->value => 0,
                    KategoriPelanggaran::Sedang->value => 0,
                    KategoriPelanggaran::Berat->value => 0,
                    'total_pelanggaran' => 0,
                ];
            }

            $kat = (string) $row->getRawOriginal('kategori');
            $count = (int) $row->total;
            if (array_key_exists($kat, $result[$santriId])) {
                $result[$santriId][$kat] += $count;
            }
            $result[$santriId]['total_pelanggaran'] += $count;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Pelanggaran::query()
            ->with($this->relations())
            ->whereIn('santri_id', $this->santriAccessService->santriScope($actor)->select('santris.id'));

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
        $query = Pelanggaran::query()
            ->with(['jenisPelanggaran:id,nama,kategori,poin'])
            ->where('santri_id', $santri->id);

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $actor): Pelanggaran
    {
        return Pelanggaran::query()
            ->with($this->relations())
            ->whereIn('santri_id', $this->santriAccessService->santriScope($actor)->select('santris.id'))
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ip, ?string $userAgent): Pelanggaran
    {
        $santriId = (int) $attributes['santri_id'];

        if (! $this->santriAccessService->santriScope($actor)->whereKey($santriId)->exists()) {
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }

        $santri = Santri::query()->findOrFail($santriId);
        if ($santri->status !== StatusSantri::Aktif) {
            throw ValidationException::withMessages([
                'santri_id' => 'Pelanggaran hanya dapat dicatat untuk santri aktif.',
            ]);
        }

        $jenis = JenisPelanggaran::query()->findOrFail((int) $attributes['jenis_pelanggaran_id']);
        if (! $jenis->is_active) {
            throw ValidationException::withMessages([
                'jenis_pelanggaran_id' => 'Jenis pelanggaran tidak aktif.',
            ]);
        }

        $tanggal = Carbon::createFromFormat('Y-m-d', (string) $attributes['tanggal'], 'Asia/Jakarta');
        if ($tanggal === null || $tanggal->toDateString() > now('Asia/Jakarta')->toDateString()) {
            throw ValidationException::withMessages([
                'tanggal' => 'Tanggal pelanggaran tidak boleh di masa depan.',
            ]);
        }

        return DB::transaction(function () use ($attributes, $actor, $jenis, $ip, $userAgent): Pelanggaran {
            $record = Pelanggaran::query()->create([
                'santri_id' => (int) $attributes['santri_id'],
                'jenis_pelanggaran_id' => $jenis->id,
                'tanggal' => $attributes['tanggal'],
                'deskripsi' => trim((string) $attributes['deskripsi']),
                'poin' => $jenis->poin,
                'dicatat_oleh' => $actor->id,
            ]);

            $this->auditService->log(
                $actor->id,
                'create',
                'pelanggaran',
                $record->id,
                null,
                $this->snapshot($record),
                $ip,
                $userAgent,
            );

            $recordId = (int) $record->id;
            $santriId = (int) $record->santri_id;
            $jenisNama = $jenis->nama;
            $kategoriValue = $jenis->kategori->value;
            $formattedDate = $record->tanggal->format('d/m/Y');

            DB::afterCommit(function () use ($recordId, $santriId, $jenisNama, $kategoriValue, $formattedDate): void {
                try {
                    $this->notifyService->notify(
                        $santriId,
                        TipeNotifikasi::PelanggaranBaru,
                        "Pelanggaran baru: {$jenisNama}",
                        "Santri tercatat melakukan pelanggaran {$jenisNama} (kategori {$kategoriValue}) pada {$formattedDate}.",
                        'pelanggaran',
                        $recordId,
                    );
                } catch (Throwable $exception) {
                    Log::warning('Gagal mengirim notifikasi pelanggaran baru.', [
                        'pelanggaran_id' => $recordId,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });

            return $record->load($this->relations());
        });
    }

    /**
     * When jenis_pelanggaran_id changes, points are re-copied from the new active master type;
     * otherwise historical points remain unchanged.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Pelanggaran $pelanggaran,
        array $attributes,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Pelanggaran {
        return DB::transaction(function () use ($pelanggaran, $attributes, $actor, $ip, $userAgent): Pelanggaran {
            $before = $this->snapshot($pelanggaran);
            $jenisChanged = isset($attributes['jenis_pelanggaran_id'])
                && (int) $attributes['jenis_pelanggaran_id'] !== (int) $pelanggaran->jenis_pelanggaran_id;

            if ($jenisChanged) {
                $jenis = JenisPelanggaran::query()->findOrFail((int) $attributes['jenis_pelanggaran_id']);
                if (! $jenis->is_active) {
                    throw ValidationException::withMessages([
                        'jenis_pelanggaran_id' => 'Jenis pelanggaran tidak aktif.',
                    ]);
                }
                $attributes['poin'] = $jenis->poin;
            } else {
                unset($attributes['poin']);
            }

            if (isset($attributes['tanggal']) && (string) $attributes['tanggal'] > now('Asia/Jakarta')->toDateString()) {
                throw ValidationException::withMessages([
                    'tanggal' => 'Tanggal pelanggaran tidak boleh di masa depan.',
                ]);
            }

            if (isset($attributes['deskripsi'])) {
                $attributes['deskripsi'] = trim((string) $attributes['deskripsi']);
            }

            $pelanggaran->update($attributes);
            $pelanggaran->refresh();

            $this->auditService->log(
                $actor->id,
                'update',
                'pelanggaran',
                $pelanggaran->id,
                $before,
                $this->snapshot($pelanggaran),
                $ip,
                $userAgent,
            );

            return $pelanggaran->load($this->relations());
        });
    }

    public function delete(Pelanggaran $pelanggaran, User $actor, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($pelanggaran, $actor, $ip, $userAgent): void {
            if ($pelanggaran->pembinaans()->exists()) {
                throw new ConflictException('Pelanggaran tidak dapat dihapus karena sudah memiliki pembinaan.');
            }

            $before = $this->snapshot($pelanggaran);
            $pelanggaranId = $pelanggaran->id;
            $pelanggaran->delete();

            $this->auditService->log(
                $actor->id,
                'delete',
                'pelanggaran',
                $pelanggaranId,
                $before,
                null,
                $ip,
                $userAgent,
            );
        });
    }

    /**
     * @param  Builder<Pelanggaran>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Pelanggaran>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['santri_id'])) {
            $query->where('santri_id', (int) $filters['santri_id']);
        }

        if (isset($filters['kelas_id'])) {
            $query->whereHas('santri', fn (Builder $q) => $q->where('kelas_id', (int) $filters['kelas_id']));
        }

        if (isset($filters['kategori'])) {
            $query->whereHas('jenisPelanggaran', fn (Builder $q) => $q->where('kategori', $filters['kategori']));
        }

        if (isset($filters['dari'])) {
            $query->whereDate('tanggal', '>=', $filters['dari']);
        }

        if (isset($filters['sampai'])) {
            $query->whereDate('tanggal', '<=', $filters['sampai']);
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'santri:id,nama,nis,kelas_id,asrama_id',
            'santri.kelas:id,nama',
            'jenisPelanggaran:id,nama,kategori,poin',
            'pencatat:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pelanggaran $pelanggaran): array
    {
        return [
            'id' => $pelanggaran->id,
            'santri_id' => $pelanggaran->santri_id,
            'jenis_pelanggaran_id' => $pelanggaran->jenis_pelanggaran_id,
            'tanggal' => $pelanggaran->tanggal?->toDateString(),
            'deskripsi' => $pelanggaran->deskripsi,
            'poin' => $pelanggaran->poin,
            'dicatat_oleh' => $pelanggaran->dicatat_oleh,
        ];
    }
}
