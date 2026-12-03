<?php

namespace App\Services;

use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Enums\TipeUangSaku;
use App\Exceptions\ConflictException;
use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class UangSakuService
{
    public function __construct(
        private AuditService $auditService,
        private NotifyService $notifyService,
    ) {}

    public function hitungSaldo(int $santriId): int
    {
        return UangSakuTransaksi::query()
            ->where('santri_id', $santriId)
            ->where('is_void', false)
            ->orderBy('id')
            ->get(['tipe', 'jumlah'])
            ->reduce(
                static fn (int $saldo, UangSakuTransaksi $transaksi): int => $transaksi->tipe === TipeUangSaku::Setor
                    ? $saldo + $transaksi->jumlah
                    : $saldo - $transaksi->jumlah,
                0,
            );
    }

    public function totalSaldoSantriAktif(): int
    {
        $row = UangSakuTransaksi::query()
            ->join('santris', 'santris.id', '=', 'uang_saku_transaksi.santri_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->where('uang_saku_transaksi.is_void', false)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN uang_saku_transaksi.tipe = ? THEN uang_saku_transaksi.jumlah ELSE 0 END), 0) as total_setor, '.
                'COALESCE(SUM(CASE WHEN uang_saku_transaksi.tipe = ? THEN uang_saku_transaksi.jumlah ELSE 0 END), 0) as total_tarik',
                [TipeUangSaku::Setor->value, TipeUangSaku::Tarik->value],
            )
            ->first();

        return (int) ($row->total_setor ?? 0) - (int) ($row->total_tarik ?? 0);
    }

    public function catat(
        int $santriId,
        TipeUangSaku $tipe,
        int $jumlah,
        string $tanggal,
        ?string $keterangan,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): UangSakuTransaksi {
        $transaksi = $this->transactionWithContentionRetries(function () use ($santriId, $tipe, $jumlah, $tanggal, $keterangan, $actorId, $ip, $userAgent): UangSakuTransaksi {
            $santri = Santri::query()->findOrFail($santriId);

            if ($jumlah <= 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah uang saku harus berupa bilangan bulat lebih dari nol.',
                ]);
            }

            $saldo = $this->hitungSaldo($santriId);

            if ($tipe === TipeUangSaku::Tarik && $jumlah > $saldo) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah penarikan melebihi saldo uang saku.',
                ]);
            }

            if ($santri->status !== StatusSantri::Aktif
                && ($tipe !== TipeUangSaku::Tarik || $jumlah !== $saldo)) {
                throw ValidationException::withMessages([
                    'santri_id' => 'Transaksi hanya diperbolehkan untuk santri aktif, kecuali penarikan yang mengosongkan saldo.',
                ]);
            }

            $saldoSetelah = $tipe === TipeUangSaku::Setor
                ? $saldo + $jumlah
                : $saldo - $jumlah;
            $transaksi = UangSakuTransaksi::query()->create([
                'santri_id' => $santriId,
                'tipe' => $tipe,
                'jumlah' => $jumlah,
                'saldo_setelah' => $saldoSetelah,
                'tanggal' => $tanggal,
                'keterangan' => $keterangan,
                'dicatat_oleh' => $actorId,
                'is_void' => false,
            ]);

            $this->auditService->log(
                $actorId,
                'create',
                'uang_saku_transaksi',
                $transaksi->id,
                null,
                $this->snapshot($transaksi),
                $ip,
                $userAgent,
            );

            return $transaksi->load(['santri:id,nis,nama', 'pencatat:id,name']);
        });

        $this->notifySafely(
            (int) $transaksi->santri_id,
            ucfirst($transaksi->tipe->value).' uang saku',
            $this->notificationBody($transaksi, 'saldo akhir'),
            (int) $transaksi->id,
        );

        return $transaksi;
    }

    public function find(int $id): UangSakuTransaksi
    {
        return UangSakuTransaksi::query()
            ->with(['santri:id,nis,nama', 'pencatat:id,name', 'petugasVoid:id,name'])
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{transaksi: LengthAwarePaginator, saldo_terkini: int, total_setor: int, total_tarik: int}
     */
    public function listForSantri(int $santriId, array $filters): array
    {
        $query = $this->applyFilters(
            UangSakuTransaksi::query()->where('santri_id', $santriId),
            $filters,
        );
        $totals = (clone $query)
            ->where('is_void', false)
            ->get(['tipe', 'jumlah']);
        $transaksi = (clone $query)
            ->with(['santri:id,nis,nama', 'pencatat:id,name', 'petugasVoid:id,name'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));

        return [
            'transaksi' => $transaksi,
            'saldo_terkini' => $this->hitungSaldo($santriId),
            'total_setor' => (int) $totals
                ->where('tipe', TipeUangSaku::Setor)
                ->sum('jumlah'),
            'total_tarik' => (int) $totals
                ->where('tipe', TipeUangSaku::Tarik)
                ->sum('jumlah'),
        ];
    }

    public function updateKeterangan(
        UangSakuTransaksi $transaksi,
        ?string $keterangan,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): UangSakuTransaksi {
        return DB::transaction(function () use ($transaksi, $keterangan, $actorId, $ip, $userAgent): UangSakuTransaksi {
            $transaksi = UangSakuTransaksi::query()->whereKey($transaksi->id)->firstOrFail();
            $before = $this->snapshot($transaksi);
            $transaksi->forceFill(['keterangan' => $keterangan])->save();
            $this->auditService->log(
                $actorId,
                'update',
                'uang_saku_transaksi',
                $transaksi->id,
                $before,
                $this->snapshot($transaksi),
                $ip,
                $userAgent,
            );

            return $transaksi->fresh()->load(['santri:id,nis,nama', 'pencatat:id,name', 'petugasVoid:id,name']);
        });
    }

    public function void(
        UangSakuTransaksi $transaksi,
        string $reason,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): UangSakuTransaksi {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        $result = $this->transactionWithContentionRetries(function () use ($transaksi, $reason, $actorId, $ip, $userAgent): array {
            $transaksi = UangSakuTransaksi::query()->whereKey($transaksi->id)->firstOrFail();

            if ($transaksi->is_void) {
                throw new ConflictException('Transaksi uang saku sudah dibatalkan.');
            }

            $before = $this->snapshot($transaksi);
            $transaksi->forceFill([
                'is_void' => true,
                'void_reason' => trim($reason),
                'void_by' => $actorId,
                'void_at' => now(),
            ])->save();
            $voidAudit = $this->auditService->log(
                $actorId,
                'void',
                'uang_saku_transaksi',
                $transaksi->id,
                $before,
                $this->snapshot($transaksi),
                $ip,
                $userAgent,
            );

            $saldo = 0;
            $laterTransactions = UangSakuTransaksi::query()
                ->where('santri_id', $transaksi->santri_id)
                ->where('is_void', false)
                ->orderBy('id')
                ->get();

            foreach ($laterTransactions as $laterTransaction) {
                $beforeRecalculation = $this->snapshot($laterTransaction);
                $saldo = $laterTransaction->tipe === TipeUangSaku::Setor
                    ? $saldo + $laterTransaction->jumlah
                    : $saldo - $laterTransaction->jumlah;

                if ($saldo < 0) {
                    throw new ConflictException('Pembatalan transaksi akan membuat saldo menjadi negatif.');
                }

                if ($laterTransaction->saldo_setelah !== $saldo) {
                    $laterTransaction->forceFill(['saldo_setelah' => $saldo])->save();
                    $this->auditService->log(
                        $actorId,
                        'update',
                        'uang_saku_transaksi',
                        $laterTransaction->id,
                        $beforeRecalculation,
                        $this->snapshot($laterTransaction),
                        $ip,
                        $userAgent,
                    );
                }
            }

            $saldo = $this->hitungSaldo((int) $transaksi->santri_id);
            $updated = $transaksi->fresh()->load([
                'santri:id,nis,nama',
                'pencatat:id,name',
                'petugasVoid:id,name',
            ]);

            return [
                'transaksi' => $updated,
                'audit_id' => (int) $voidAudit->id,
                'saldo' => $saldo,
            ];
        });

        $this->notifySafely(
            (int) $result['transaksi']->santri_id,
            'Pembatalan transaksi uang saku',
            $this->notificationBody($result['transaksi'], 'saldo akhir', (int) $result['saldo']),
            (int) $result['audit_id'],
        );

        return $result['transaksi'];
    }

    /**
     * @param  Builder<UangSakuTransaksi>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<UangSakuTransaksi>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (isset($filters['dari'])) {
            $query->whereDate('tanggal', '>=', $filters['dari']);
        }

        if (isset($filters['sampai'])) {
            $query->whereDate('tanggal', '<=', $filters['sampai']);
        }

        if (isset($filters['tipe'])) {
            $query->where('tipe', $filters['tipe']);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(UangSakuTransaksi $transaksi): array
    {
        return [
            'id' => $transaksi->id,
            'santri_id' => $transaksi->santri_id,
            'tipe' => $transaksi->tipe->value,
            'jumlah' => $transaksi->jumlah,
            'saldo_setelah' => $transaksi->saldo_setelah,
            'tanggal' => $transaksi->tanggal?->toDateString(),
            'keterangan' => $transaksi->keterangan,
            'is_void' => $transaksi->is_void,
            'void_reason' => $transaksi->void_reason,
            'void_by' => $transaksi->void_by,
            'void_at' => $transaksi->void_at?->toIso8601String(),
        ];
    }

    private function notificationBody(
        UangSakuTransaksi $transaksi,
        string $balanceLabel,
        ?int $saldo = null,
    ): string {
        $saldo ??= $transaksi->saldo_setelah;

        return ucfirst($transaksi->tipe->value)
            .' Rp '.number_format($transaksi->jumlah, 0, ',', '.')
            .' untuk '.$transaksi->santri->nama
            .'; '.$balanceLabel.' Rp '.number_format($saldo, 0, ',', '.').'.';
    }

    private function notifySafely(
        int $santriId,
        string $judul,
        string $isi,
        int $refId,
    ): void {
        try {
            $this->notifyService->notify(
                $santriId,
                TipeNotifikasi::UangSakuTransaksi,
                $judul,
                $isi,
                'uang_saku_transaksi',
                $refId,
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim notifikasi uang saku ke wali.', [
                'santri_id' => $santriId,
                'ref_type' => 'uang_saku_transaksi',
                'ref_id' => $refId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function transactionWithContentionRetries(Closure $operation): mixed
    {
        $detector = new ConcurrencyErrorDetector;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                return DB::transaction($operation);
            } catch (Throwable $exception) {
                if (! $detector->causedByConcurrencyError($exception) || $attempt === 5) {
                    throw $exception;
                }

                usleep(10_000 * $attempt);
            }
        }

        throw new ConflictException('Transaksi uang saku gagal setelah beberapa percobaan.');
    }
}
