<?php

namespace App\Services;

use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Events\KehadiranSubuhDiubah;
use App\Exceptions\ConflictException;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class KehadiranService
{
    public function __construct(
        private AuditService $auditService,
        private NotifyService $notifyService,
        private PerizinanService $perizinanService,
        private SantriAccessService $santriAccessService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function form(int $jenisKegiatanId, Carbon $tanggal, array $filters, User $user): array
    {
        $this->activeKind($jenisKegiatanId);
        $this->assertNotFutureDate($tanggal);

        $santris = $this->santriAccessService->santriScope($user)
            ->where('status', StatusSantri::Aktif)
            ->when(isset($filters['kelas_id']), fn (Builder $query) => $query->where('kelas_id', $filters['kelas_id']))
            ->when(isset($filters['asrama_id']), fn (Builder $query) => $query->where('asrama_id', $filters['asrama_id']))
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nis', 'nama', 'kelas_id', 'asrama_id']);
        $santriIds = $santris->modelKeys();
        $attendanceBySantri = Kehadiran::query()
            ->whereIn('santri_id', $santriIds)
            ->where('jenis_kegiatan_id', $jenisKegiatanId)
            ->where('tanggal', $tanggal)
            ->get()
            ->keyBy('santri_id');
        $permitsBySantri = $this->perizinanService->izinDisetujuiPada(
            $santriIds,
            $tanggal,
        );

        return $santris->map(function (Santri $santri) use ($attendanceBySantri, $permitsBySantri): array {
            /** @var Kehadiran|null $attendance */
            $attendance = $attendanceBySantri->get($santri->id);
            $permitIsActive = $permitsBySantri->has($santri->id);

            return [
                'id' => $attendance?->id,
                'santri_id' => $santri->id,
                'nis' => $santri->nis,
                'nama' => $santri->nama,
                'kelas_id' => $santri->kelas_id,
                'asrama_id' => $santri->asrama_id,
                'status' => $attendance?->status->value
                    ?? ($permitIsActive ? StatusKehadiran::Izin->value : StatusKehadiran::Hadir->value),
                'menit_terlambat' => $attendance?->menit_terlambat ?? 0,
                'catatan' => $attendance?->catatan,
                'otomatis_izin' => $attendance === null && $permitIsActive,
                'terkunci' => $attendance?->perizinan_id !== null,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function store(array $attributes, User $actor, ?string $ip, ?string $userAgent): Kehadiran
    {
        $date = Carbon::createFromFormat('Y-m-d', $attributes['tanggal'])->startOfDay();
        $this->assertNotFutureDate($date);
        $kind = $this->activeKind((int) $attributes['jenis_kegiatan_id']);
        $this->assertSantriInScope((int) $attributes['santri_id'], $actor);
        $attributes = $this->normalizeAttendance($attributes);

        return $this->retryUniqueConflict(fn (): Kehadiran => DB::transaction(
            fn (): Kehadiran => $this->persistOne($attributes, $kind, $actor, $ip, $userAgent),
        ));
    }

    /**
     * @param  array{jenis_kegiatan_id: int, tanggal: string, items: array<int, array<string, mixed>>}  $attributes
     * @return Collection<int, Kehadiran>
     */
    public function storeBulk(array $attributes, User $actor, ?string $ip, ?string $userAgent): Collection
    {
        $date = Carbon::createFromFormat('Y-m-d', $attributes['tanggal'])->startOfDay();
        $this->assertNotFutureDate($date);
        $kind = $this->activeKind((int) $attributes['jenis_kegiatan_id']);
        $items = $attributes['items'];
        $requestedSantriIds = collect($items)
            ->pluck('santri_id')
            ->map(fn (int|string $id): int => (int) $id)
            ->unique()
            ->values();
        $allowedSantriIds = $this->santriAccessService->santriScope($actor)
            ->whereIn('id', $requestedSantriIds)
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();
        $errors = [];
        $normalizedItems = [];

        foreach ($items as $index => $item) {
            if (! in_array((int) $item['santri_id'], $allowedSantriIds, true)) {
                $errors["items.{$index}.santri_id"] = 'Santri berada di luar cakupan ustadz.';
            }

            try {
                $normalizedItems[$index] = $this->normalizeAttendance([
                    'santri_id' => (int) $item['santri_id'],
                    'jenis_kegiatan_id' => (int) $kind->id,
                    'tanggal' => $date->toDateString(),
                    'status' => $item['status'],
                    'menit_terlambat' => $item['menit_terlambat'] ?? 0,
                    'catatan' => $item['catatan'] ?? null,
                ]);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $errors["items.{$index}.{$field}"] = $messages[0];
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->retryUniqueConflict(fn (): Collection => DB::transaction(
            function () use ($normalizedItems, $kind, $actor, $ip, $userAgent): Collection {
                $attendances = new Collection;

                foreach ($normalizedItems as $item) {
                    $attendances->push($this->persistOne($item, $kind, $actor, $ip, $userAgent));
                }

                return $attendances;
            },
        ));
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
    ): Kehadiran {
        $existing = $this->find($id, $actor);
        $kind = $this->activeKind((int) $existing->jenis_kegiatan_id);
        $values = [
            'santri_id' => (int) $existing->santri_id,
            'jenis_kegiatan_id' => (int) $existing->jenis_kegiatan_id,
            'tanggal' => $existing->tanggal->toDateString(),
            'status' => $attributes['status'] ?? $existing->status->value,
            'menit_terlambat' => $attributes['menit_terlambat'] ?? $existing->menit_terlambat,
            'catatan' => array_key_exists('catatan', $attributes) ? $attributes['catatan'] : $existing->catatan,
        ];
        $values = $this->normalizeAttendance($values);

        return $this->retryUniqueConflict(fn (): Kehadiran => DB::transaction(
            fn (): Kehadiran => $this->persistOne($values, $kind, $actor, $ip, $userAgent),
        ));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Kehadiran>
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = Kehadiran::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->with($this->relations());

        return $this->applyAttendanceFilters($query, $filters)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $user): Kehadiran
    {
        return Kehadiran::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->with($this->relations())
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function rekap(array $filters, User $user): array
    {
        $santris = $this->filteredSantriQuery($user, $filters)
            ->orderBy('nama')
            ->orderBy('id')
            ->get(['id', 'nis', 'nama', 'kelas_id', 'asrama_id']);
        $summaryBySantri = $this->attendanceSummaryBySantri(
            $santris->modelKeys(),
            $filters['dari'] ?? null,
            $filters['sampai'] ?? null,
            isset($filters['jenis_kegiatan_id']) ? (int) $filters['jenis_kegiatan_id'] : null,
        );

        return $santris->map(fn (Santri $santri): array => [
            'santri_id' => $santri->id,
            'nis' => $santri->nis,
            'nama' => $santri->nama,
            'kelas_id' => $santri->kelas_id,
            'asrama_id' => $santri->asrama_id,
            ...$this->summaryValues($summaryBySantri->get($santri->id, [])),
        ])->all();
    }

    /**
     * @return array{ringkasan: array<string, int|float|null>, harian: array<int, array<string, mixed>>}
     */
    public function rekapBulananWali(int $santriId, string $bulan, User $user): array
    {
        if (! $this->santriAccessService->waliOwnsSantri($user, $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        $santri = Santri::query()->findOrFail($santriId);
        $month = Carbon::createFromFormat('Y-m', $bulan);
        $from = $month->copy()->startOfMonth()->toDateString();
        $until = $month->copy()->endOfMonth()->toDateString();
        $summaryBySantri = $this->attendanceSummaryBySantri([$santriId], $from, $until);
        $attendances = Kehadiran::query()
            ->where('santri_id', $santriId)
            ->whereBetween('tanggal', [
                Carbon::parse($from)->startOfDay(),
                Carbon::parse($until)->endOfDay(),
            ])
            ->with('jenisKegiatan:id,nama')
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        return [
            'ringkasan' => $this->summaryValues($summaryBySantri->get($santriId, [])),
            'harian' => $attendances->map(fn (Kehadiran $attendance): array => [
                'tanggal' => $attendance->tanggal->toDateString(),
                'jenis_kegiatan_id' => $attendance->jenis_kegiatan_id,
                'kegiatan' => $attendance->jenisKegiatan->nama,
                'status' => $attendance->status->value,
                'menit_terlambat' => $attendance->menit_terlambat,
                'catatan' => $attendance->catatan,
            ])->all(),
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    public function ringkasanSantri(Santri $santri): array
    {
        $today = Carbon::now('Asia/Jakarta');

        return $this->ringkasanSantriPeriode(
            $santri,
            $today->copy()->subDays(29),
            $today,
        );
    }

    /**
     * @return array<string, int|float|null>
     */
    public function ringkasanSantriPeriode(Santri $santri, Carbon $dari, Carbon $sampai): array
    {
        $summaryBySantri = $this->attendanceSummaryBySantri(
            [(int) $santri->id],
            $dari->toDateString(),
            $sampai->toDateString(),
        );

        return $this->summaryValues($summaryBySantri->get($santri->id, []));
    }

    public function persenHadirRentang(Carbon $dari, Carbon $sampai, ?User $user = null): ?float
    {
        $query = Kehadiran::query()
            ->join('santris', 'santris.id', '=', 'kehadiran.santri_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereBetween('kehadiran.tanggal', [
                $dari->toDateString(),
                $sampai->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ]);

        if ($user !== null) {
            $query->whereIn(
                'kehadiran.santri_id',
                $this->santriAccessService->santriScope($user)->select('santris.id'),
            );
        }

        $aggregate = $query->selectRaw(
            'COUNT(*) as total_sesi, '.
            'COALESCE(SUM(CASE WHEN kehadiran.status IN (?, ?) THEN 1 ELSE 0 END), 0) as hadir_dan_terlambat',
            [StatusKehadiran::Hadir->value, StatusKehadiran::Terlambat->value],
        )->first();

        $total = (int) ($aggregate?->total_sesi ?? 0);
        $hadirDanTerlambat = (int) ($aggregate?->hadir_dan_terlambat ?? 0);

        return $this->calculatePercentHadir($hadirDanTerlambat, 0, $total);
    }

    /**
     * @return list<array{tanggal: string, persen_hadir: ?float}>
     */
    public function trenKehadiranHarian(Carbon $dari, Carbon $sampai, ?User $user = null): array
    {
        $query = Kehadiran::query()
            ->join('santris', 'santris.id', '=', 'kehadiran.santri_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereBetween('kehadiran.tanggal', [
                $dari->toDateString(),
                $sampai->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ]);

        if ($user !== null) {
            $query->whereIn(
                'kehadiran.santri_id',
                $this->santriAccessService->santriScope($user)->select('santris.id'),
            );
        }

        $rows = $query->select('kehadiran.tanggal', 'kehadiran.status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('kehadiran.tanggal', 'kehadiran.status')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $dateKey = substr((string) $row->getRawOriginal('tanggal'), 0, 10);
            $status = $row->status instanceof StatusKehadiran ? $row->status->value : (string) $row->status;
            $count = (int) $row->total;

            if (! isset($buckets[$dateKey])) {
                $buckets[$dateKey] = ['hadir' => 0, 'terlambat' => 0, 'total' => 0];
            }

            if ($status === StatusKehadiran::Hadir->value) {
                $buckets[$dateKey]['hadir'] += $count;
            } elseif ($status === StatusKehadiran::Terlambat->value) {
                $buckets[$dateKey]['terlambat'] += $count;
            }

            $buckets[$dateKey]['total'] += $count;
        }

        $series = [];
        $cursor = $dari->copy()->startOfDay();
        $end = $sampai->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $dateKey = $cursor->toDateString();
            $day = $buckets[$dateKey] ?? null;

            $series[] = [
                'tanggal' => $dateKey,
                'persen_hadir' => $day === null
                    ? null
                    : $this->calculatePercentHadir($day['hadir'], $day['terlambat'], $day['total']),
            ];

            $cursor->addDay();
        }

        return $series;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, JenisKegiatan>  $kegiatanHariIni
     * @return list<array{jenis_kegiatan_id: int, nama: string, total_santri: int, sudah_diisi: int, belum_diisi: int}>
     */
    public function kehadiranBelumDiisi(
        User $user,
        Carbon $tanggal,
        \Illuminate\Support\Collection $kegiatanHariIni,
    ): array {
        if ($kegiatanHariIni->isEmpty()) {
            return [];
        }

        $scopedSantri = $this->santriAccessService->santriScope($user)
            ->where('status', StatusSantri::Aktif->value);
        $totalSantri = (clone $scopedSantri)->count();

        if ($totalSantri === 0) {
            return $kegiatanHariIni->map(fn (JenisKegiatan $kegiatan): array => [
                'jenis_kegiatan_id' => (int) $kegiatan->id,
                'nama' => $kegiatan->nama,
                'total_santri' => 0,
                'sudah_diisi' => 0,
                'belum_diisi' => 0,
            ])->values()->all();
        }

        $recordedCounts = Kehadiran::query()
            ->whereIn('jenis_kegiatan_id', $kegiatanHariIni->pluck('id')->all())
            ->whereIn('santri_id', $scopedSantri->select('santris.id'))
            ->whereBetween('tanggal', [
                $tanggal->toDateString(),
                $tanggal->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->groupBy('jenis_kegiatan_id')
            ->selectRaw('jenis_kegiatan_id, COUNT(DISTINCT santri_id) as sudah_diisi')
            ->pluck('sudah_diisi', 'jenis_kegiatan_id');

        return $kegiatanHariIni->map(function (JenisKegiatan $kegiatan) use ($recordedCounts, $totalSantri): array {
            $sudahDiisi = (int) ($recordedCounts->get($kegiatan->id) ?? 0);

            return [
                'jenis_kegiatan_id' => (int) $kegiatan->id,
                'nama' => $kegiatan->nama,
                'total_santri' => $totalSantri,
                'sudah_diisi' => $sudahDiisi,
                'belum_diisi' => max(0, $totalSantri - $sudahDiisi),
            ];
        })->values()->all();
    }

    /**
     * @return list<array{id: int, nama: string, jumlah_alpa: int}>
     */
    public function santriAlpaBerulang(
        User $user,
        Carbon $hariIni,
        int $minAlpa,
        int $jumlahHari,
        int $limit,
    ): array {
        $dari = $hariIni->copy()->subDays(max(0, $jumlahHari - 1));

        return Kehadiran::query()
            ->join('santris', 'santris.id', '=', 'kehadiran.santri_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->whereIn(
                'kehadiran.santri_id',
                $this->santriAccessService->santriScope($user)->select('santris.id'),
            )
            ->where('kehadiran.status', StatusKehadiran::Alpa->value)
            ->whereBetween('kehadiran.tanggal', [
                $dari->toDateString(),
                $hariIni->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->groupBy('santris.id', 'santris.nama')
            ->havingRaw('COUNT(*) >= ?', [$minAlpa])
            ->orderByDesc('jumlah_alpa')
            ->orderBy('santris.nama')
            ->limit($limit)
            ->select('santris.id', 'santris.nama')
            ->selectRaw('COUNT(*) as jumlah_alpa')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'nama' => $row->nama,
                'jumlah_alpa' => (int) $row->jumlah_alpa,
            ])
            ->values()
            ->all();
    }

    public function calculatePercentHadir(int $hadir, int $terlambat, int $totalSesi): ?float
    {
        if ($totalSesi === 0) {
            return null;
        }

        return round((($hadir + $terlambat) / $totalSesi) * 100, 1);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persistOne(
        array $attributes,
        JenisKegiatan $kind,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Kehadiran {
        $key = [
            'santri_id' => (int) $attributes['santri_id'],
            'jenis_kegiatan_id' => (int) $kind->id,
            'tanggal' => Carbon::parse($attributes['tanggal'])->startOfDay(),
        ];
        $existing = Kehadiran::query()->where($key)->first();
        if ($existing !== null
            && $existing->perizinan_id !== null
            && $existing->status->value !== (string) $attributes['status']->value) {
            throw new ConflictException(
                'Kehadiran terkunci karena berasal dari perizinan.',
                'KEHADIRAN_TERKUNCI_IZIN',
            );
        }
        if ($existing !== null
            && $existing->perizinan_id !== null
            && $existing->status->value === (string) $attributes['status']->value) {
            return $existing->load($this->relations());
        }
        $before = $existing === null ? null : $this->snapshot($existing);
        $previousStatus = $existing?->status->value;
        $attendance = Kehadiran::query()->updateOrCreate($key, [
            'status' => $attributes['status'],
            'menit_terlambat' => $attributes['menit_terlambat'],
            'catatan' => $attributes['catatan'],
            'dicatat_oleh' => $actor->id,
        ]);
        $this->auditService->log(
            (int) $actor->id,
            $attendance->wasRecentlyCreated ? 'create' : 'update',
            'kehadiran',
            $attendance->id,
            $before,
            $this->snapshot($attendance->refresh()),
            $ip,
            $userAgent,
        );

        if ($kind->wajib
            && $attendance->status === StatusKehadiran::Alpa
            && ($attendance->wasRecentlyCreated || $previousStatus !== StatusKehadiran::Alpa->value)) {
            $this->scheduleAlpaNotification($attendance, $kind);
        }

        if ($kind->kode_sistem === 'subuh_berjamaah') {
            DB::afterCommit(function () use ($attendance): void {
                event(new KehadiranSubuhDiubah((int) $attendance->santri_id));
            });
        }

        return $attendance->load($this->relations());
    }

    private function scheduleAlpaNotification(Kehadiran $attendance, JenisKegiatan $kind): void
    {
        $notification = [
            'santri_id' => (int) $attendance->santri_id,
            'judul' => 'Santri alpa pada '.$kind->nama,
            'isi' => 'Santri tercatat alpa pada kegiatan '.$kind->nama.' tanggal '.$attendance->tanggal->format('d/m/Y').'.',
            'ref_id' => (int) $attendance->id,
        ];

        DB::afterCommit(function () use ($notification): void {
            try {
                $this->notifyService->notify(
                    $notification['santri_id'],
                    TipeNotifikasi::KehadiranAlpa,
                    $notification['judul'],
                    $notification['isi'],
                    'kehadiran',
                    $notification['ref_id'],
                );
            } catch (Throwable $exception) {
                Log::warning('Gagal mengirim notifikasi kehadiran alpa.', [
                    'kehadiran_id' => $notification['ref_id'],
                    'exception' => $exception->getMessage(),
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeAttendance(array $attributes): array
    {
        $status = $attributes['status'] instanceof StatusKehadiran
            ? $attributes['status']
            : StatusKehadiran::tryFrom((string) $attributes['status']);

        if ($status === null) {
            throw ValidationException::withMessages(['status' => 'Status kehadiran tidak valid.']);
        }

        $minutesLate = (int) ($attributes['menit_terlambat'] ?? 0);

        if ($status === StatusKehadiran::Terlambat && $minutesLate <= 0) {
            throw ValidationException::withMessages([
                'menit_terlambat' => 'Menit terlambat wajib lebih dari 0 untuk status terlambat.',
            ]);
        }

        return [
            ...$attributes,
            'status' => $status,
            'menit_terlambat' => $status === StatusKehadiran::Terlambat ? $minutesLate : 0,
            'catatan' => $attributes['catatan'] ?? null,
        ];
    }

    private function activeKind(int $id): JenisKegiatan
    {
        $kind = JenisKegiatan::query()->find($id);

        if ($kind === null || ! $kind->is_active) {
            throw ValidationException::withMessages([
                'jenis_kegiatan_id' => 'Jenis kegiatan tidak ditemukan atau tidak aktif.',
            ]);
        }

        return $kind;
    }

    private function assertNotFutureDate(Carbon $date): void
    {
        if ($date->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages([
                'tanggal' => 'Tanggal kehadiran tidak boleh di masa depan.',
            ]);
        }
    }

    private function assertSantriInScope(int $santriId, User $actor): void
    {
        if (! $this->santriAccessService->santriScope($actor)->whereKey($santriId)->exists()) {
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }
    }

    /**
     * @param  array<int, int|string>  $santriIds
     * @return \Illuminate\Support\Collection<int, array<string, int>>
     */
    private function attendanceSummaryBySantri(
        array $santriIds,
        ?string $from = null,
        ?string $until = null,
        ?int $jenisKegiatanId = null,
    ): \Illuminate\Support\Collection {
        if ($santriIds === []) {
            return collect();
        }

        $rows = Kehadiran::query()
            ->select('santri_id', 'status')
            ->selectRaw('COUNT(*) as total, SUM(menit_terlambat) as total_menit_terlambat')
            ->whereIn('santri_id', $santriIds)
            ->when($from !== null, fn (Builder $query) => $query->where('tanggal', '>=', Carbon::parse($from)->startOfDay()))
            ->when($until !== null, fn (Builder $query) => $query->where('tanggal', '<=', Carbon::parse($until)->endOfDay()))
            ->when($jenisKegiatanId !== null, fn (Builder $query) => $query->where('jenis_kegiatan_id', $jenisKegiatanId))
            ->groupBy('santri_id', 'status')
            ->get();

        return $rows->groupBy('santri_id')->map(function (Collection $statusRows): array {
            $summary = [
                'hadir' => 0,
                'terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alpa' => 0,
                'total_sesi_dicatat' => 0,
                'total_menit_terlambat' => 0,
            ];

            foreach ($statusRows as $row) {
                $status = $row->status instanceof StatusKehadiran ? $row->status->value : (string) $row->status;

                if (array_key_exists($status, $summary)) {
                    $summary[$status] = (int) $row->total;
                }

                $summary['total_sesi_dicatat'] += (int) $row->total;
                $summary['total_menit_terlambat'] += (int) $row->total_menit_terlambat;
            }

            return $summary;
        });
    }

    /**
     * @param  array<string, int>  $summary
     * @return array<string, int|float|null>
     */
    private function summaryValues(array $summary): array
    {
        $hadir = $summary['hadir'] ?? 0;
        $terlambat = $summary['terlambat'] ?? 0;
        $total = $summary['total_sesi_dicatat'] ?? 0;

        return [
            'hadir' => $hadir,
            'terlambat' => $terlambat,
            'izin' => $summary['izin'] ?? 0,
            'sakit' => $summary['sakit'] ?? 0,
            'alpa' => $summary['alpa'] ?? 0,
            'total_sesi_dicatat' => $total,
            'total_menit_terlambat' => $summary['total_menit_terlambat'] ?? 0,
            'persen_hadir' => $this->calculatePercentHadir($hadir, $terlambat, $total),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Santri>
     */
    private function filteredSantriQuery(User $user, array $filters): Builder
    {
        return $this->santriAccessService->santriScope($user)
            ->when(isset($filters['santri_id']), fn (Builder $query) => $query->whereKey($filters['santri_id']))
            ->when(isset($filters['kelas_id']), fn (Builder $query) => $query->where('kelas_id', $filters['kelas_id']))
            ->when(isset($filters['asrama_id']), fn (Builder $query) => $query->where('asrama_id', $filters['asrama_id']));
    }

    /**
     * @param  Builder<Kehadiran>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Kehadiran>
     */
    private function applyAttendanceFilters(Builder $query, array $filters): Builder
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
            ->when(isset($filters['status']), fn (Builder $builder) => $builder->where('status', $filters['status']))
            ->when(isset($filters['dari']), fn (Builder $builder) => $builder->where(
                'tanggal',
                '>=',
                Carbon::parse($filters['dari'])->startOfDay(),
            ))
            ->when(isset($filters['sampai']), fn (Builder $builder) => $builder->where(
                'tanggal',
                '<=',
                Carbon::parse($filters['sampai'])->endOfDay(),
            ));
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'santri:id,nis,nama,kelas_id,asrama_id',
            'jenisKegiatan:id,nama,kategori,wajib',
            'pencatat:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Kehadiran $attendance): array
    {
        return [
            'id' => $attendance->id,
            'santri_id' => $attendance->santri_id,
            'jenis_kegiatan_id' => $attendance->jenis_kegiatan_id,
            'tanggal' => $attendance->tanggal->toDateString(),
            'status' => $attendance->status->value,
            'menit_terlambat' => $attendance->menit_terlambat,
            'catatan' => $attendance->catatan,
            'dicatat_oleh' => $attendance->dicatat_oleh,
        ];
    }

    /**
     * Retry short unique-key races without hiding other database failures.
     *
     * @template TValue
     *
     * @param  callable(): TValue  $operation
     * @return TValue
     */
    private function retryUniqueConflict(callable $operation): mixed
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return $operation();
            } catch (QueryException $exception) {
                if (! $this->isUniqueConflict($exception) || $attempt === 3) {
                    throw $exception;
                }

                usleep($attempt * 1000);
            }
        }

        throw new \LogicException('Operasi kehadiran tidak berhasil setelah percobaan ulang.');
    }

    private function isUniqueConflict(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return in_array((string) $exception->getCode(), ['23000', '23505'], true)
            && (str_contains($message, 'unique') || str_contains($message, 'duplicate'));
    }
}
