<?php

namespace App\Services;

use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Models\JenisTagihan;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use Throwable;

class TagihanService
{
    public function __construct(
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
        private NotifyService $notifyService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = Tagihan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('id'))
            ->with([
                'santri:id,nis,nama,kelas_id,wali_id',
                'santri.kelas:id,nama',
                'jenisTagihan',
                'pembayarans' => fn (HasMany $relation) => $relation->latest('tgl_bayar')->latest('id'),
            ])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah');

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tagihan.id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['tagihan.*'], 'page', (int) ($filters['page'] ?? 1));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForSantri(int $santriId, array $filters): LengthAwarePaginator
    {
        $query = Tagihan::query()
            ->where('santri_id', $santriId)
            ->with(['jenisTagihan', 'pembayarans' => fn (HasMany $relation) => $relation->latest('tgl_bayar')->latest('id')])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah');

        return $this->applyFilters($query, $filters)
            ->orderByDesc('tagihan.id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['tagihan.*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $user): Tagihan
    {
        return Tagihan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('id'))
            ->with(['santri:id,nis,nama,kelas_id,wali_id', 'santri.kelas:id,nama', 'jenisTagihan', 'pembayarans.pencatat'])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah')
            ->findOrFail($id);
    }

    public function findForSantri(int $tagihanId, int $santriId): Tagihan
    {
        return Tagihan::query()
            ->where('santri_id', $santriId)
            ->with(['santri:id,nis,nama,kelas_id,wali_id', 'jenisTagihan', 'pembayarans.pencatat'])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah')
            ->findOrFail($tagihanId);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Tagihan {
        $tagihan = DB::transaction(function () use ($attributes, $actorId, $ip, $userAgent): Tagihan {
            $santri = Santri::query()->findOrFail((int) $attributes['santri_id']);
            $jenisTagihan = JenisTagihan::query()->findOrFail((int) $attributes['jenis_tagihan_id']);
            $this->validateTagihanAttributes($attributes, $jenisTagihan);

            if ($jenisTagihan->periodik && Tagihan::query()
                ->where('santri_id', $santri->id)
                ->where('jenis_tagihan_id', $jenisTagihan->id)
                ->where('periode', $attributes['periode'])
                ->exists()) {
                throw new ConflictException('Tagihan periodik untuk santri dan periode tersebut sudah ada.');
            }

            $tagihan = Tagihan::query()->create([
                'santri_id' => $santri->id,
                'jenis_tagihan_id' => $jenisTagihan->id,
                'periode' => $attributes['periode'] ?? null,
                'nominal' => (int) ($attributes['nominal'] ?? $jenisTagihan->nominal_default),
                'jatuh_tempo' => $attributes['jatuh_tempo'],
                'status' => StatusTagihan::Belum,
                'keterangan' => $attributes['keterangan'] ?? null,
                'dibuat_oleh' => $actorId,
            ]);

            $this->auditService->log(
                $actorId,
                'create',
                'tagihan',
                $tagihan->id,
                null,
                $this->snapshot($tagihan),
                $ip,
                $userAgent,
            );

            return $tagihan->load(['santri:id,nis,nama,kelas_id,wali_id', 'jenisTagihan']);
        });

        $this->notifySafely(
            (int) $tagihan->santri_id,
            TipeNotifikasi::TagihanBaru,
            'Tagihan baru',
            "Tagihan {$tagihan->jenisTagihan->nama} untuk {$tagihan->santri->nama} telah dibuat.",
            'tagihan',
            (int) $tagihan->id,
        );

        return $tagihan;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{dibuat: int, dilewati: int, alasan_dilewati: list<array{santri_id: int, alasan: string}>}
     */
    public function createMassal(
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): array {
        $jenisTagihan = JenisTagihan::query()->findOrFail((int) $attributes['jenis_tagihan_id']);
        $this->validateTagihanAttributes($attributes, $jenisTagihan);

        $santriQuery = Santri::query()->where('status', 'aktif')->orderBy('id');

        if (isset($attributes['kelas_id'])) {
            $santriQuery->where('kelas_id', (int) $attributes['kelas_id']);
        }

        $dibuat = 0;
        $dilewati = [];

        $santriQuery->chunkById(50, function (Collection $santris) use (
            $attributes,
            $actorId,
            $ip,
            $userAgent,
            $jenisTagihan,
            &$dibuat,
            &$dilewati,
        ): void {
            $createdSantris = DB::transaction(function () use (
                $santris,
                $attributes,
                $actorId,
                $ip,
                $userAgent,
                $jenisTagihan,
                &$dibuat,
                &$dilewati,
            ): array {
                $created = [];

                foreach ($santris as $santri) {
                    if ($jenisTagihan->periodik && Tagihan::query()
                        ->where('santri_id', $santri->id)
                        ->where('jenis_tagihan_id', $jenisTagihan->id)
                        ->where('periode', $attributes['periode'])
                        ->exists()) {
                        $dilewati[] = [
                            'santri_id' => (int) $santri->id,
                            'alasan' => 'duplikat_periodik',
                        ];

                        continue;
                    }

                    try {
                        $tagihan = Tagihan::query()->create([
                            'santri_id' => $santri->id,
                            'jenis_tagihan_id' => $jenisTagihan->id,
                            'periode' => $attributes['periode'] ?? null,
                            'nominal' => (int) ($attributes['nominal'] ?? $jenisTagihan->nominal_default),
                            'jatuh_tempo' => $attributes['jatuh_tempo'],
                            'status' => StatusTagihan::Belum,
                            'keterangan' => $attributes['keterangan'] ?? null,
                            'dibuat_oleh' => $actorId,
                        ]);
                    } catch (QueryException $exception) {
                        if (! $jenisTagihan->periodik || ! $this->isPeriodicDuplicate($exception)) {
                            throw $exception;
                        }

                        $dilewati[] = [
                            'santri_id' => (int) $santri->id,
                            'alasan' => 'duplikat_periodik',
                        ];

                        continue;
                    }

                    $this->auditService->log(
                        $actorId,
                        'create',
                        'tagihan',
                        $tagihan->id,
                        null,
                        $this->snapshot($tagihan),
                        $ip,
                        $userAgent,
                    );
                    $created[] = (int) $santri->id;
                    $dibuat++;
                }

                return $created;
            });

            foreach ($createdSantris as $santriId) {
                $this->notifySafely(
                    $santriId,
                    TipeNotifikasi::TagihanBaru,
                    'Tagihan baru',
                    "Tagihan {$jenisTagihan->nama} periode ".($attributes['periode'] ?? 'nonperiodik').' telah dibuat.',
                    'tagihan',
                    (int) Tagihan::query()
                        ->where('santri_id', $santriId)
                        ->where('jenis_tagihan_id', $jenisTagihan->id)
                        ->when(isset($attributes['periode']), fn (Builder $builder) => $builder->where('periode', $attributes['periode']))
                        ->latest('id')
                        ->value('id'),
                );
            }
        });

        return [
            'dibuat' => $dibuat,
            'dilewati' => count($dilewati),
            'alasan_dilewati' => $dilewati,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(
        Tagihan $tagihan,
        array $attributes,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Tagihan {
        return DB::transaction(function () use ($tagihan, $attributes, $actorId, $ip, $userAgent): Tagihan {
            $tagihan = Tagihan::query()->whereKey($tagihan->id)->firstOrFail();

            if ($tagihan->status === StatusTagihan::Dibatalkan) {
                throw new ConflictException('Tagihan yang dibatalkan tidak dapat diubah.');
            }

            if (isset($attributes['nominal'])
                && (int) $attributes['nominal'] !== (int) $tagihan->jenisTagihan->nominal_default) {
                if (! isset($attributes['keterangan']) || trim((string) $attributes['keterangan']) === '') {
                    throw ValidationException::withMessages([
                        'keterangan' => 'Keterangan wajib diisi saat nominal tagihan diubah.',
                    ]);
                }
            }

            $before = $this->snapshot($tagihan);
            $tagihan->fill($attributes)->save();
            $this->recalculateStatus($tagihan, $actorId, $ip, $userAgent);
            $this->auditService->log(
                $actorId,
                'update',
                'tagihan',
                $tagihan->id,
                $before,
                $this->snapshot($tagihan->refresh()),
                $ip,
                $userAgent,
            );

            return $tagihan->load(['santri', 'jenisTagihan', 'pembayarans'])
                ->loadSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah');
        });
    }

    public function cancel(
        Tagihan $tagihan,
        string $reason,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Tagihan {
        return DB::transaction(function () use ($tagihan, $reason, $actorId, $ip, $userAgent): Tagihan {
            $tagihan = Tagihan::query()->whereKey($tagihan->id)->firstOrFail();

            if ($tagihan->status === StatusTagihan::Dibatalkan) {
                throw new ConflictException('Tagihan sudah dibatalkan.');
            }

            if ($tagihan->pembayarans()->where('is_void', false)->exists()) {
                throw new ConflictException('Tagihan dengan pembayaran aktif tidak dapat dibatalkan.');
            }

            $before = $this->snapshot($tagihan);
            $existingKeterangan = trim((string) $tagihan->keterangan);
            $tagihan->forceFill([
                'status' => StatusTagihan::Dibatalkan,
                'keterangan' => $existingKeterangan === ''
                    ? 'Pembatalan: '.trim($reason)
                    : $existingKeterangan."\nPembatalan: ".trim($reason),
            ])->save();
            $this->auditService->log(
                $actorId,
                'update',
                'tagihan',
                $tagihan->id,
                $before,
                $this->snapshot($tagihan),
                $ip,
                $userAgent,
            );

            return $tagihan->refresh()
                ->load(['santri', 'jenisTagihan', 'pembayarans'])
                ->loadSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah');
        });
    }

    public function recalculateStatus(
        Tagihan $tagihan,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): Tagihan {
        $tagihan = Tagihan::query()->whereKey($tagihan->id)->firstOrFail();

        if ($tagihan->status === StatusTagihan::Dibatalkan) {
            return $tagihan;
        }

        $totalNonVoid = $this->totalPembayaranNonVoid($tagihan);
        $newStatus = self::statusTurunan((int) $tagihan->nominal, $totalNonVoid);

        if ($tagihan->status !== $newStatus) {
            $before = $this->snapshot($tagihan);
            $tagihan->forceFill(['status' => $newStatus])->save();
            $this->auditService->log(
                $actorId,
                'update',
                'tagihan',
                $tagihan->id,
                $before,
                $this->snapshot($tagihan),
                $ip,
                $userAgent,
            );
        }

        return $tagihan;
    }

    public static function statusTurunan(int $nominal, int $totalPembayaranNonVoid): StatusTagihan
    {
        if ($totalPembayaranNonVoid <= 0) {
            return StatusTagihan::Belum;
        }

        if ($totalPembayaranNonVoid < $nominal) {
            return StatusTagihan::Sebagian;
        }

        return StatusTagihan::Lunas;
    }

    public static function sisaTagihan(int $nominal, int $totalPembayaranNonVoid): int
    {
        return max(0, $nominal - $totalPembayaranNonVoid);
    }

    public function totalPembayaranNonVoid(Tagihan $tagihan): int
    {
        return (int) $tagihan->pembayarans()->where('is_void', false)->sum('jumlah');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{tagihans: LengthAwarePaginator, total_sisa: int}
     */
    public function tunggakan(array $filters): array
    {
        $query = $this->tunggakanQuery($filters)
            ->with(['santri:id,nis,nama,kelas_id', 'santri.kelas:id,nama', 'jenisTagihan'])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah');

        $tagihans = (clone $query)
            ->orderBy('jatuh_tempo')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['tagihan.*'], 'page', (int) ($filters['page'] ?? 1));

        $totalSisa = 0;
        (clone $query)->chunkById(100, function (Collection $tagihans) use (&$totalSisa): void {
            foreach ($tagihans as $tagihan) {
                $totalSisa += self::sisaTagihan((int) $tagihan->nominal, (int) $tagihan->pembayaran_non_void_sum);
            }
        });

        return ['tagihans' => $tagihans, 'total_sisa' => $totalSisa];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total_tunggakan: int, jumlah_santri_menunggak: int}
     */
    public function ringkasanTunggakan(?Carbon $hariIni = null, array $filters = []): array
    {
        $today = ($hariIni ?? Carbon::today('Asia/Jakarta'))->toDateString();
        $paidSubquery = Pembayaran::query()
            ->where('is_void', false)
            ->select('tagihan_id')
            ->selectRaw('SUM(jumlah) as total_bayar')
            ->groupBy('tagihan_id');

        $row = Tagihan::query()
            ->join('santris', 'santris.id', '=', 'tagihan.santri_id')
            ->leftJoinSub($paidSubquery, 'paid', 'paid.tagihan_id', '=', 'tagihan.id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereIn('tagihan.status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
            ->where('tagihan.jatuh_tempo', '<', $today)
            ->when(isset($filters['kelas_id']), fn (Builder $query) => $query->where('santris.kelas_id', (int) $filters['kelas_id']))
            ->when(isset($filters['periode']), fn (Builder $query) => $query->where('tagihan.periode', $filters['periode']))
            ->when(isset($filters['jenis_tagihan_id']), fn (Builder $query) => $query->where('tagihan.jenis_tagihan_id', (int) $filters['jenis_tagihan_id']))
            ->selectRaw(
                'COUNT(DISTINCT tagihan.santri_id) as jumlah_santri_menunggak, '.
                'COALESCE(SUM(CASE WHEN tagihan.nominal > COALESCE(paid.total_bayar, 0) THEN tagihan.nominal - COALESCE(paid.total_bayar, 0) ELSE 0 END), 0) as total_tunggakan',
            )
            ->first();

        return [
            'total_tunggakan' => (int) ($row->total_tunggakan ?? 0),
            'jumlah_santri_menunggak' => (int) ($row->jumlah_santri_menunggak ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function daftarTunggakanLaporan(array $filters, Carbon $perTanggal): LazyCollection
    {
        $perDate = $perTanggal->copy()->startOfDay();

        return $this->tunggakanQuery($filters, $perTanggal, true)
            ->with(['santri:id,nis,nama,kelas_id', 'santri.kelas:id,nama', 'jenisTagihan:id,nama'])
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah')
            ->orderBy('jatuh_tempo')
            ->orderBy('id')
            ->lazy(500)
            ->map(function (Tagihan $tagihan) use ($perDate): array {
                $terbayar = (int) ($tagihan->pembayaran_non_void_sum ?? 0);
                $sisa = self::sisaTagihan((int) $tagihan->nominal, $terbayar);
                $jatuhTempo = $tagihan->jatuh_tempo?->copy()->startOfDay();
                $hariTerlambat = $jatuhTempo !== null && $perDate->greaterThan($jatuhTempo)
                    ? (int) $jatuhTempo->diffInDays($perDate)
                    : 0;

                return [
                    'nis' => $tagihan->santri?->nis ?? '-',
                    'nama' => $tagihan->santri?->nama ?? '-',
                    'kelas' => $tagihan->santri?->kelas?->nama ?? '-',
                    'jenis' => $tagihan->jenisTagihan?->nama ?? '-',
                    'periode' => $tagihan->periode ?? '-',
                    'jatuh_tempo' => $tagihan->jatuh_tempo?->toDateString(),
                    'nominal' => (int) $tagihan->nominal,
                    'sudah_dibayar' => $terbayar,
                    'sisa' => $sisa,
                    'hari_terlambat' => $hariTerlambat,
                ];
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function jumlahTunggakanLaporan(array $filters, Carbon $perTanggal): int
    {
        return $this->tunggakanQuery($filters, $perTanggal, true)->count();
    }

    /**
     * @return array{jumlah: int, total_sisa: int}
     */
    public function ringkasanJatuhTempo(Carbon $hariIni, int $hariKedepan): array
    {
        $batas = $hariIni->copy()->addDays($hariKedepan);
        $paidSubquery = Pembayaran::query()
            ->where('is_void', false)
            ->select('tagihan_id')
            ->selectRaw('SUM(jumlah) as total_bayar')
            ->groupBy('tagihan_id');

        $row = Tagihan::query()
            ->join('santris', 'santris.id', '=', 'tagihan.santri_id')
            ->leftJoinSub($paidSubquery, 'paid', 'paid.tagihan_id', '=', 'tagihan.id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereIn('tagihan.status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
            ->whereBetween('tagihan.jatuh_tempo', [
                $hariIni->toDateString(),
                $batas->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->selectRaw(
                'COUNT(*) as jumlah, '.
                'COALESCE(SUM(CASE WHEN tagihan.nominal > COALESCE(paid.total_bayar, 0) THEN tagihan.nominal - COALESCE(paid.total_bayar, 0) ELSE 0 END), 0) as total_sisa',
            )
            ->first();

        return [
            'jumlah' => (int) ($row->jumlah ?? 0),
            'total_sisa' => (int) ($row->total_sisa ?? 0),
        ];
    }

    /**
     * @return array{jumlah_tagihan: int, total_tagihan: int, total_terbayar: int, sisa_tagihan: int, total_tunggakan: int, jumlah_tunggakan: int}
     */
    public function ringkasanKeuangan(int $santriId): array
    {
        $tagihans = Tagihan::query()
            ->where('santri_id', $santriId)
            ->where('status', '!=', StatusTagihan::Dibatalkan->value)
            ->withSum(['pembayarans as pembayaran_non_void_sum' => fn (Builder $builder) => $builder->where('is_void', false)], 'jumlah')
            ->get();

        $openTagihans = $tagihans->filter(fn (Tagihan $tagihan): bool => in_array(
            $tagihan->status,
            [StatusTagihan::Belum, StatusTagihan::Sebagian],
            true,
        ));
        $totalTerbayar = 0;
        $sisaTagihan = 0;
        $totalTunggakan = 0;
        $jumlahTunggakan = 0;
        $hariIni = Carbon::today('Asia/Jakarta');

        foreach ($tagihans as $tagihan) {
            $terbayar = (int) $tagihan->pembayaran_non_void_sum;
            $sisa = self::sisaTagihan((int) $tagihan->nominal, $terbayar);
            $totalTerbayar += $terbayar;
            $sisaTagihan += $sisa;

            if ($tagihan->jatuh_tempo->lt($hariIni) && $tagihan->status !== StatusTagihan::Lunas) {
                $totalTunggakan += $sisa;
                $jumlahTunggakan++;
            }
        }

        return [
            'jumlah_tagihan' => $openTagihans->count(),
            'total_tagihan' => (int) $openTagihans->sum('nominal'),
            'total_terbayar' => $totalTerbayar,
            'sisa_tagihan' => $sisaTagihan,
            'total_tunggakan' => $totalTunggakan,
            'jumlah_tunggakan' => $jumlahTunggakan,
        ];
    }

    /**
     * @param  Builder<Tagihan>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Tagihan>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        foreach (['santri_id', 'jenis_tagihan_id', 'periode', 'status'] as $filter) {
            if (isset($filters[$filter])) {
                $value = $filters[$filter] instanceof \BackedEnum ? $filters[$filter]->value : $filters[$filter];
                $query->where($filter, $value);
            }
        }

        if (isset($filters['kelas_id'])) {
            $query->whereHas('santri', fn (Builder $builder) => $builder->where('kelas_id', $filters['kelas_id']));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Tagihan>
     */
    private function tunggakanQuery(array $filters, ?Carbon $perTanggal = null, bool $aktifOnly = false): Builder
    {
        $cutoff = ($perTanggal ?? Carbon::today())->toDateString();
        $query = Tagihan::query()
            ->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
            ->where('jatuh_tempo', '<', $cutoff);

        if ($aktifOnly) {
            $query->whereHas('santri', fn (Builder $builder) => $builder->where('status', StatusSantri::Aktif->value));
        }

        return $this->applyFilters($query, $filters);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function validateTagihanAttributes(array $attributes, JenisTagihan $jenisTagihan): void
    {
        if (! $jenisTagihan->is_active) {
            throw ValidationException::withMessages([
                'jenis_tagihan_id' => 'Jenis tagihan tidak aktif.',
            ]);
        }

        if ($jenisTagihan->periodik && empty($attributes['periode'])) {
            throw ValidationException::withMessages([
                'periode' => 'Periode wajib diisi untuk jenis tagihan periodik.',
            ]);
        }

        if (! $jenisTagihan->periodik && ! empty($attributes['periode'])) {
            throw ValidationException::withMessages([
                'periode' => 'Periode hanya dapat diisi untuk jenis tagihan periodik.',
            ]);
        }

        if (isset($attributes['nominal']) && (int) $attributes['nominal'] !== (int) $jenisTagihan->nominal_default
            && (! isset($attributes['keterangan']) || trim((string) $attributes['keterangan']) === '')) {
            throw ValidationException::withMessages([
                'keterangan' => 'Keterangan wajib diisi saat nominal tagihan berbeda dari nominal default.',
            ]);
        }
    }

    private function isPeriodicDuplicate(QueryException $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'tagihan_santri_id_jenis_tagihan_id_periode_unique')
            || (
                str_contains($message, 'santri_id')
                && str_contains($message, 'jenis_tagihan_id')
                && str_contains($message, 'periode')
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Tagihan $tagihan): array
    {
        return [
            'id' => $tagihan->id,
            'santri_id' => $tagihan->santri_id,
            'jenis_tagihan_id' => $tagihan->jenis_tagihan_id,
            'periode' => $tagihan->periode,
            'nominal' => $tagihan->nominal,
            'jatuh_tempo' => $tagihan->jatuh_tempo?->toDateString(),
            'status' => $tagihan->status?->value,
            'keterangan' => $tagihan->keterangan,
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
            Log::warning('Gagal mengirim notifikasi ke wali setelah mutasi tagihan.', [
                'santri_id' => $santriId,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
