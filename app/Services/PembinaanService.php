<?php

namespace App\Services;

use App\Enums\StatusPembinaan;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PembinaanService
{
    public function __construct(
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
        private NotifyService $notifyService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Pembinaan::query()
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
        $query = Pembinaan::query()
            ->with(['pelanggaran:id,tanggal,jenis_pelanggaran_id,poin', 'pelanggaran.jenisPelanggaran:id,nama,kategori'])
            ->where('santri_id', $santri->id);

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $actor): Pembinaan
    {
        return Pembinaan::query()
            ->with($this->relations())
            ->whereIn('santri_id', $this->santriAccessService->santriScope($actor)->select('santris.id'))
            ->findOrFail($id);
    }

    /**
     * @return array<int, array{jumlah_pembinaan: int, status_terakhir_pembinaan: ?string}>
     */
    public function rekapPerSantriPeriode(
        Carbon $dari,
        Carbon $sampai,
        User $user,
        ?int $kelasId = null,
        ?int $santriId = null,
    ): array {
        $rows = Pembinaan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->when($santriId !== null, fn (Builder $query) => $query->where('santri_id', $santriId))
            ->when($kelasId !== null, fn (Builder $query) => $query->whereIn(
                'santri_id',
                Santri::query()->where('kelas_id', $kelasId)->select('id'),
            ))
            ->whereDate('tanggal', '>=', $dari->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['id', 'santri_id', 'status']);

        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row->santri_id;
            if (! isset($result[$id])) {
                $result[$id] = [
                    'jumlah_pembinaan' => 0,
                    'status_terakhir_pembinaan' => $row->status->value,
                ];
            }
            $result[$id]['jumlah_pembinaan']++;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor, ?string $ip, ?string $userAgent): Pembinaan
    {
        $santriId = (int) $attributes['santri_id'];

        if (! $this->santriAccessService->santriScope($actor)->whereKey($santriId)->exists()) {
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }

        Santri::query()->findOrFail($santriId);

        if (isset($attributes['pelanggaran_id']) && $attributes['pelanggaran_id'] !== null) {
            $pelanggaran = Pelanggaran::query()->findOrFail((int) $attributes['pelanggaran_id']);
            if ((int) $pelanggaran->santri_id !== $santriId) {
                throw ValidationException::withMessages([
                    'pelanggaran_id' => 'Pelanggaran tidak dimiliki oleh santri yang dipilih.',
                ]);
            }
        }

        return DB::transaction(function () use ($attributes, $actor, $santriId, $ip, $userAgent): Pembinaan {
            $record = Pembinaan::query()->create([
                'santri_id' => $santriId,
                'pelanggaran_id' => $attributes['pelanggaran_id'] ?? null,
                'jenis' => $attributes['jenis'],
                'tanggal' => $attributes['tanggal'],
                'catatan' => isset($attributes['catatan']) ? trim((string) $attributes['catatan']) : null,
                'petugas_id' => $actor->id,
                'status' => $attributes['status'] ?? StatusPembinaan::Direncanakan->value,
            ]);

            $this->auditService->log(
                $actor->id,
                'create',
                'pembinaan',
                $record->id,
                null,
                $this->snapshot($record),
                $ip,
                $userAgent,
            );

            $recordId = (int) $record->id;
            $jenisLabel = $record->jenis->value;
            $formattedDate = $record->tanggal->format('d/m/Y');

            DB::afterCommit(function () use ($recordId, $santriId, $jenisLabel, $formattedDate): void {
                try {
                    // Never expose internal counseling notes (`catatan`) or staff identity in wali notifications.
                    $this->notifyService->notify(
                        $santriId,
                        TipeNotifikasi::PembinaanBaru,
                        'Pembinaan baru',
                        "Tindak lanjut pembinaan ({$jenisLabel}) tercatat pada {$formattedDate}.",
                        'pembinaan',
                        $recordId,
                    );
                } catch (Throwable $exception) {
                    Log::warning('Gagal mengirim notifikasi pembinaan baru.', [
                        'pembinaan_id' => $recordId,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });

            return $record->load($this->relations());
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Pembinaan $pembinaan,
        array $attributes,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Pembinaan {
        return DB::transaction(function () use ($pembinaan, $attributes, $actor, $ip, $userAgent): Pembinaan {
            $before = $this->snapshot($pembinaan);

            if (isset($attributes['status'])
                && $attributes['status'] === StatusPembinaan::Direncanakan->value
                && $pembinaan->status === StatusPembinaan::Selesai) {
                throw new ConflictException('Pembinaan selesai tidak dapat dikembalikan menjadi direncanakan.');
            }

            if (isset($attributes['pelanggaran_id']) && $attributes['pelanggaran_id'] !== null) {
                $pelanggaran = Pelanggaran::query()->findOrFail((int) $attributes['pelanggaran_id']);
                if ((int) $pelanggaran->santri_id !== (int) $pembinaan->santri_id) {
                    throw ValidationException::withMessages([
                        'pelanggaran_id' => 'Pelanggaran tidak dimiliki oleh santri yang dipilih.',
                    ]);
                }
            }

            if (array_key_exists('catatan', $attributes) && $attributes['catatan'] !== null) {
                $attributes['catatan'] = trim((string) $attributes['catatan']);
            }

            $pembinaan->update($attributes);
            $pembinaan->refresh();

            $this->auditService->log(
                $actor->id,
                'update',
                'pembinaan',
                $pembinaan->id,
                $before,
                $this->snapshot($pembinaan),
                $ip,
                $userAgent,
            );

            return $pembinaan->load($this->relations());
        });
    }

    public function delete(Pembinaan $pembinaan, User $actor, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($pembinaan, $actor, $ip, $userAgent): void {
            $before = $this->snapshot($pembinaan);
            $pembinaanId = $pembinaan->id;
            $pembinaan->delete();

            $this->auditService->log(
                $actor->id,
                'delete',
                'pembinaan',
                $pembinaanId,
                $before,
                null,
                $ip,
                $userAgent,
            );
        });
    }

    /**
     * @param  Builder<Pembinaan>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Pembinaan>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['santri_id'])) {
            $query->where('santri_id', (int) $filters['santri_id']);
        }

        if (isset($filters['kelas_id'])) {
            $query->whereHas('santri', fn (Builder $q) => $q->where('kelas_id', (int) $filters['kelas_id']));
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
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
            'pelanggaran:id,tanggal,jenis_pelanggaran_id,poin',
            'pelanggaran.jenisPelanggaran:id,nama,kategori',
            'petugas:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pembinaan $pembinaan): array
    {
        return [
            'id' => $pembinaan->id,
            'santri_id' => $pembinaan->santri_id,
            'pelanggaran_id' => $pembinaan->pelanggaran_id,
            'jenis' => $pembinaan->jenis->value,
            'tanggal' => $pembinaan->tanggal?->toDateString(),
            'catatan' => $pembinaan->catatan,
            'petugas_id' => $pembinaan->petugas_id,
            'status' => $pembinaan->status->value,
        ];
    }
}
