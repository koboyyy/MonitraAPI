<?php

namespace App\Services;

use App\Enums\MetodePembayaran;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PembayaranService
{
    public function __construct(
        private AuditService $auditService,
        private TagihanService $tagihanService,
        private NotifyService $notifyService,
    ) {}

    public function totalPenerimaanPeriode(Carbon $dari, Carbon $sampai): int
    {
        return (int) Pembayaran::query()
            ->join('tagihan', 'tagihan.id', '=', 'pembayaran.tagihan_id')
            ->join('santris', 'santris.id', '=', 'tagihan.santri_id')
            ->where('pembayaran.is_void', false)
            ->where('tagihan.status', '!=', StatusTagihan::Dibatalkan->value)
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereBetween('pembayaran.tgl_bayar', [
                $dari->toDateString(),
                $sampai->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->sum('pembayaran.jumlah');
    }

    /**
     * @return list<array{bulan: string, total: int}>
     */
    public function penerimaanPerBulan(Carbon $sampaiBulan, int $jumlahBulan = 6): array
    {
        $endMonth = $sampaiBulan->copy()->timezone('Asia/Jakarta')->endOfMonth();
        $startMonth = $sampaiBulan->copy()->timezone('Asia/Jakarta')->startOfMonth()->subMonths(max(0, $jumlahBulan - 1));

        $rows = Pembayaran::query()
            ->join('tagihan', 'tagihan.id', '=', 'pembayaran.tagihan_id')
            ->join('santris', 'santris.id', '=', 'tagihan.santri_id')
            ->where('pembayaran.is_void', false)
            ->where('tagihan.status', '!=', StatusTagihan::Dibatalkan->value)
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereBetween('pembayaran.tgl_bayar', [
                $startMonth->toDateString(),
                $endMonth->format('Y-m-d H:i:s'),
            ])
            ->groupBy('pembayaran.tgl_bayar')
            ->select('pembayaran.tgl_bayar')
            ->selectRaw('COALESCE(SUM(pembayaran.jumlah), 0) as total')
            ->get();

        $buckets = [];
        $cursor = $startMonth->copy();
        for ($i = 0; $i < $jumlahBulan; $i++) {
            $buckets[$cursor->format('Y-m')] = 0;
            $cursor->addMonth();
        }

        foreach ($rows as $row) {
            $monthKey = substr((string) $row->getRawOriginal('tgl_bayar'), 0, 7);
            if (array_key_exists($monthKey, $buckets)) {
                $buckets[$monthKey] += (int) $row->total;
            }
        }

        $series = [];
        foreach ($buckets as $bulan => $total) {
            $series[] = [
                'bulan' => $bulan,
                'total' => $total,
            ];
        }

        return $series;
    }

    /**
     * @return array{
     *     baris: list<array{periode_label: string, jumlah_transaksi: int, total: int}>,
     *     total: array{
     *         total: int,
     *         jumlah_transaksi: int,
     *         per_metode: array<string, int>,
     *         per_jenis_tagihan: list<array{jenis_tagihan_id: int, nama: string, total: int}>,
     *     },
     * }
     */
    public function rekapPenerimaan(
        Carbon $dari,
        Carbon $sampai,
        string $kelompok = 'harian',
        ?int $jenisTagihanId = null,
        ?MetodePembayaran $metode = null,
    ): array {
        $zona = (string) config('pesantren.laporan.zona', 'Asia/Jakarta');

        $query = Pembayaran::query()
            ->join('tagihan', 'tagihan.id', '=', 'pembayaran.tagihan_id')
            ->join('jenis_tagihan', 'jenis_tagihan.id', '=', 'tagihan.jenis_tagihan_id')
            ->where('pembayaran.is_void', false)
            ->where('tagihan.status', '!=', StatusTagihan::Dibatalkan->value)
            ->whereBetween('pembayaran.tgl_bayar', [
                $dari->toDateString(),
                $sampai->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->when($jenisTagihanId !== null, fn (Builder $builder) => $builder->where('tagihan.jenis_tagihan_id', $jenisTagihanId))
            ->when($metode !== null, fn (Builder $builder) => $builder->where('pembayaran.metode', $metode->value))
            ->select([
                'pembayaran.id',
                'pembayaran.tgl_bayar',
                'pembayaran.jumlah',
                'pembayaran.metode',
                'tagihan.jenis_tagihan_id',
                'jenis_tagihan.nama as jenis_tagihan_nama',
            ]);

        $buckets = [];
        $totalSemua = 0;
        $jumlahTransaksi = 0;
        $perMetode = [];
        foreach (MetodePembayaran::cases() as $case) {
            $perMetode[$case->value] = 0;
        }
        $perJenis = [];

        $query->orderBy('pembayaran.id')->chunkById(500, function (Collection $rows) use (
            $kelompok,
            $zona,
            &$buckets,
            &$totalSemua,
            &$jumlahTransaksi,
            &$perMetode,
            &$perJenis,
        ): void {
            foreach ($rows as $row) {
                $rawDate = substr((string) $row->getRawOriginal('tgl_bayar'), 0, 10);
                $carbonDate = Carbon::createFromFormat('Y-m-d', $rawDate, $zona);
                $bucketKey = $kelompok === 'bulanan'
                    ? $carbonDate->format('Y-m')
                    : $carbonDate->toDateString();

                if (! isset($buckets[$bucketKey])) {
                    $buckets[$bucketKey] = [
                        'periode_label' => $bucketKey,
                        'jumlah_transaksi' => 0,
                        'total' => 0,
                    ];
                }

                $jumlah = (int) $row->jumlah;
                $buckets[$bucketKey]['jumlah_transaksi']++;
                $buckets[$bucketKey]['total'] += $jumlah;

                $totalSemua += $jumlah;
                $jumlahTransaksi++;

                $metodeKey = $row->metode instanceof MetodePembayaran
                    ? $row->metode->value
                    : (string) $row->metode;
                $perMetode[$metodeKey] = ($perMetode[$metodeKey] ?? 0) + $jumlah;

                $jenisId = (int) $row->jenis_tagihan_id;
                if (! isset($perJenis[$jenisId])) {
                    $perJenis[$jenisId] = [
                        'jenis_tagihan_id' => $jenisId,
                        'nama' => (string) $row->jenis_tagihan_nama,
                        'total' => 0,
                    ];
                }
                $perJenis[$jenisId]['total'] += $jumlah;
            }
        }, 'pembayaran.id', 'id');

        ksort($buckets);
        usort($perJenis, fn (array $a, array $b): int => $a['jenis_tagihan_id'] <=> $b['jenis_tagihan_id']);

        return [
            'baris' => array_values($buckets),
            'total' => [
                'total' => $totalSemua,
                'jumlah_transaksi' => $jumlahTransaksi,
                'per_metode' => $perMetode,
                'per_jenis_tagihan' => array_values($perJenis),
            ],
        ];
    }

    /**
     * @param  array{tgl_bayar: string, jumlah: int, metode: string}  $attributes
     */
    public function create(
        Tagihan $tagihan,
        array $attributes,
        int $actorId,
        ?string $buktiPath,
        ?string $ip,
        ?string $userAgent,
    ): Pembayaran {
        $pembayaran = DB::transaction(function () use ($tagihan, $attributes, $actorId, $buktiPath, $ip, $userAgent): Pembayaran {
            $currentTagihan = Tagihan::query()->whereKey($tagihan->id)->firstOrFail();

            if ($currentTagihan->status->value === 'dibatalkan') {
                throw new ConflictException('Pembayaran tidak dapat dicatat untuk tagihan yang dibatalkan.');
            }

            $jumlah = (int) $attributes['jumlah'];

            if ($jumlah <= 0) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah pembayaran harus lebih dari nol.',
                ]);
            }

            $sisa = TagihanService::sisaTagihan(
                (int) $currentTagihan->nominal,
                $this->tagihanService->totalPembayaranNonVoid($currentTagihan),
            );

            if ($jumlah > $sisa) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah pembayaran melebihi sisa tagihan.',
                ]);
            }

            $paymentAttributes = [
                'tagihan_id' => $currentTagihan->id,
                'tgl_bayar' => $attributes['tgl_bayar'],
                'jumlah' => $jumlah,
                'metode' => MetodePembayaran::from($attributes['metode']),
                'bukti_path' => $buktiPath,
                'dicatat_oleh' => $actorId,
                'is_void' => false,
            ];
            $pembayaran = null;

            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $paymentAttributes['no_kuitansi'] = $this->nextReceiptNumber($attributes['tgl_bayar']);

                try {
                    $pembayaran = Pembayaran::query()->create($paymentAttributes);
                    break;
                } catch (QueryException $exception) {
                    if (! $this->isReceiptUniqueViolation($exception)) {
                        throw $exception;
                    }

                    if ($attempt === 5) {
                        throw new ConflictException('Nomor kuitansi gagal dibuat setelah beberapa percobaan.');
                    }
                }
            }

            if (! $pembayaran instanceof Pembayaran) {
                throw new ConflictException('Nomor kuitansi gagal dibuat.');
            }

            $this->auditService->log(
                $actorId,
                'create',
                'pembayaran',
                $pembayaran->id,
                null,
                $this->paymentSnapshot($pembayaran),
                $ip,
                $userAgent,
            );
            $this->tagihanService->recalculateStatus($currentTagihan, $actorId, $ip, $userAgent);

            return $pembayaran->load([
                'tagihan.santri:id,nis,nama',
                'tagihan.jenisTagihan',
                'pencatat:id,name',
            ]);
        }, attempts: 3);

        $santri = $pembayaran->tagihan->santri;
        $this->notifySafely(
            (int) $pembayaran->tagihan->santri_id,
            TipeNotifikasi::PembayaranDiterima,
            'Pembayaran diterima',
            'Pembayaran Rp '.number_format((int) $pembayaran->jumlah, 0, ',', '.')." untuk {$santri->nama} telah dicatat.",
            'pembayaran',
            (int) $pembayaran->id,
        );

        return $pembayaran;
    }

    public function find(int $id): Pembayaran
    {
        return Pembayaran::query()
            ->with([
                'tagihan.santri:id,nis,nama,kelas_id,wali_id',
                'tagihan.jenisTagihan',
                'pencatat:id,name',
                'petugasVoid:id,name',
            ])
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForSantri(int $santriId, array $filters): LengthAwarePaginator
    {
        return Pembayaran::query()
            ->whereHas('tagihan', fn ($query) => $query->where('santri_id', $santriId))
            ->with(['tagihan.santri:id,nis,nama', 'tagihan.jenisTagihan', 'pencatat:id,name', 'petugasVoid:id,name'])
            ->orderByDesc('tgl_bayar')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function findForSantri(int $pembayaranId, int $santriId): Pembayaran
    {
        return Pembayaran::query()
            ->whereHas('tagihan', fn ($query) => $query->where('santri_id', $santriId))
            ->with(['tagihan.santri:id,nis,nama', 'tagihan.jenisTagihan', 'pencatat:id,name', 'petugasVoid:id,name'])
            ->findOrFail($pembayaranId);
    }

    public function void(
        Pembayaran $pembayaran,
        string $reason,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Pembayaran {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan void wajib diisi.',
            ]);
        }

        $updated = DB::transaction(function () use ($pembayaran, $reason, $actorId, $ip, $userAgent): Pembayaran {
            $pembayaran = Pembayaran::query()->whereKey($pembayaran->id)->firstOrFail();

            if ($pembayaran->is_void) {
                throw new ConflictException('Pembayaran sudah di-void.');
            }

            $before = $this->paymentSnapshot($pembayaran);
            $pembayaran->forceFill([
                'is_void' => true,
                'void_reason' => trim($reason),
                'void_by' => $actorId,
                'void_at' => now(),
            ])->save();
            $this->auditService->log(
                $actorId,
                'void',
                'pembayaran',
                $pembayaran->id,
                $before,
                $this->paymentSnapshot($pembayaran),
                $ip,
                $userAgent,
            );
            $this->tagihanService->recalculateStatus(
                $pembayaran->tagihan,
                $actorId,
                $ip,
                $userAgent,
            );

            return $pembayaran->fresh()->load([
                'tagihan.santri:id,nis,nama',
                'tagihan.jenisTagihan',
                'pencatat:id,name',
                'petugasVoid:id,name',
            ]);
        });

        $this->notifySafely(
            (int) $updated->tagihan->santri_id,
            TipeNotifikasi::PembayaranVoid,
            'Pembayaran dibatalkan',
            "Pembayaran {$updated->no_kuitansi} telah di-void.",
            'pembayaran',
            (int) $updated->id,
        );

        return $updated;
    }

    private function nextReceiptNumber(string $paymentDate): string
    {
        $yearMonth = Carbon::parse($paymentDate)->format('Ym');
        $lastReceipt = Pembayaran::query()
            ->where('no_kuitansi', 'like', "KW/{$yearMonth}/%")
            ->orderByDesc('no_kuitansi')
            ->value('no_kuitansi');
        $lastSequence = is_string($lastReceipt) ? (int) substr($lastReceipt, -4) : 0;

        return sprintf('KW/%s/%04d', $yearMonth, $lastSequence + 1);
    }

    private function isReceiptUniqueViolation(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'no_kuitansi');
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentSnapshot(Pembayaran $pembayaran): array
    {
        return [
            'id' => $pembayaran->id,
            'tagihan_id' => $pembayaran->tagihan_id,
            'no_kuitansi' => $pembayaran->no_kuitansi,
            'tgl_bayar' => $pembayaran->tgl_bayar?->toDateString(),
            'jumlah' => $pembayaran->jumlah,
            'metode' => $pembayaran->metode?->value,
            'is_void' => $pembayaran->is_void,
            'void_reason' => $pembayaran->void_reason,
            'void_by' => $pembayaran->void_by,
            'void_at' => $pembayaran->void_at?->toIso8601String(),
        ];
    }

    private function notifySafely(
        int $santriId,
        TipeNotifikasi $tipe,
        string $judul,
        string $isi,
        string $refType,
        int $refId,
    ): void {
        try {
            $this->notifyService->notify($santriId, $tipe, $judul, $isi, $refType, $refId);
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim notifikasi ke wali setelah mutasi pembayaran.', [
                'santri_id' => $santriId,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
