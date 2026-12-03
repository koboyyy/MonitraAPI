<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use Throwable;

class PerizinanService
{
    /**
     * @var array<string, array<string, string|array<int, string>>>
     */
    private const TRANSITIONS = [
        'diajukan' => [
            'setujui' => 'disetujui',
            'tolak' => 'ditolak',
            'batal' => 'dibatalkan',
        ],
        'disetujui' => [
            'berangkat' => 'sedang_izin',
            'batal' => 'dibatalkan',
        ],
        'sedang_izin' => [
            'kembali' => ['kembali', 'terlambat_kembali'],
        ],
    ];

    public function __construct(
        private AuditService $auditService,
        private NotifyService $notifyService,
        private SantriAccessService $santriAccessService,
    ) {}

    /**
     * @return array{menunggu_persetujuan: int, izin_aktif: int, terlambat_kembali: int}
     */
    public function ringkasanDashboard(Carbon $hariIni): array
    {
        $todayStr = $hariIni->toDateString();

        $row = Perizinan::query()
            ->join('santris', 'santris.id', '=', 'perizinan.santri_id')
            ->where('santris.status', StatusSantri::Aktif->value)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN perizinan.status = ? THEN 1 ELSE 0 END), 0) as menunggu_persetujuan, '.
                'COALESCE(SUM(CASE WHEN perizinan.status IN (?, ?) THEN 1 ELSE 0 END), 0) as izin_aktif, '.
                'COALESCE(SUM(CASE WHEN perizinan.status = ? AND perizinan.tgl_rencana_kembali < ? THEN 1 ELSE 0 END), 0) as terlambat_kembali',
                [
                    StatusPerizinan::Diajukan->value,
                    StatusPerizinan::Disetujui->value,
                    StatusPerizinan::SedangIzin->value,
                    StatusPerizinan::SedangIzin->value,
                    $todayStr,
                ],
            )
            ->first();

        return [
            'menunggu_persetujuan' => (int) ($row->menunggu_persetujuan ?? 0),
            'izin_aktif' => (int) ($row->izin_aktif ?? 0),
            'terlambat_kembali' => (int) ($row->terlambat_kembali ?? 0),
        ];
    }

    /**
     * @return array{berjalan: int, izin_aktif: int, terlambat_kembali: int, terbaru: array{status: ?string}}
     */
    public function ringkasanSantri(int $santriId): array
    {
        $counts = Perizinan::query()
            ->where('santri_id', $santriId)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) as berjalan, '.
                'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as terlambat_kembali',
                [
                    StatusPerizinan::Disetujui->value,
                    StatusPerizinan::SedangIzin->value,
                    StatusPerizinan::TerlambatKembali->value,
                ],
            )
            ->first();

        $latestStatus = Perizinan::query()
            ->where('santri_id', $santriId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('status');

        $berjalan = (int) ($counts->berjalan ?? 0);

        return [
            'berjalan' => $berjalan,
            'izin_aktif' => $berjalan,
            'terlambat_kembali' => (int) ($counts->terlambat_kembali ?? 0),
            'terbaru' => [
                'status' => $latestStatus instanceof StatusPerizinan
                    ? $latestStatus->value
                    : ($latestStatus !== null ? (string) $latestStatus : null),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Perizinan>
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = Perizinan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->with($this->relations());

        return $this->applyFilters($query, $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    private function dateBoundary(string $date, bool $endOfDay = false): string
    {
        $boundary = Carbon::parse($date);
        $boundary = $endOfDay ? $boundary->endOfDay() : $boundary->startOfDay();

        return $boundary->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Perizinan>
     */
    public function listActive(array $filters, User $user): LengthAwarePaginator
    {
        $query = Perizinan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->whereIn('status', [StatusPerizinan::Disetujui, StatusPerizinan::SedangIzin])
            ->with($this->relations());

        if (($filters['terlambat'] ?? false) === true || ($filters['terlambat'] ?? null) === '1') {
            $query->where('status', StatusPerizinan::SedangIzin)
                ->where('tgl_rencana_kembali', '<', $this->dateBoundary(now()->toDateString()));
        }

        return $this->applyFilters($query, $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function find(int $id, User $user): Perizinan
    {
        return Perizinan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'))
            ->with($this->relations())
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<Perizinan>
     */
    public function listForWali(Santri $santri, array $filters): LengthAwarePaginator
    {
        $query = Perizinan::query()
            ->where('santri_id', $santri->id)
            ->with($this->relations());

        return $this->applyFilters($query, $filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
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
    public function ajukan(array $attributes, User $actor, ?string $ip, ?string $userAgent): Perizinan
    {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan]);
        $santriId = (int) $attributes['santri_id'];

        if (! $this->santriAccessService->santriScope($actor)->whereKey($santriId)->exists()) {
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }

        $santri = Santri::query()->findOrFail($santriId);

        if ($santri->status !== StatusSantri::Aktif) {
            throw ValidationException::withMessages([
                'santri_id' => 'Perizinan hanya dapat diajukan untuk santri aktif.',
            ]);
        }

        $this->validateDates($attributes['tgl_mulai'], $attributes['tgl_rencana_kembali']);

        if (trim((string) ($attributes['alasan'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($attributes, $actor, $ip, $userAgent, $santriId): Perizinan {
            $this->assertNoOverlap(
                $santriId,
                (string) $attributes['tgl_mulai'],
                (string) $attributes['tgl_rencana_kembali'],
            );

            $permit = Perizinan::query()->create([
                'santri_id' => $santriId,
                'jenis' => $attributes['jenis'],
                'alasan' => trim((string) $attributes['alasan']),
                'tgl_mulai' => $attributes['tgl_mulai'],
                'tgl_rencana_kembali' => $attributes['tgl_rencana_kembali'],
                'status' => StatusPerizinan::Diajukan,
                'diajukan_oleh' => $actor->id,
            ]);
            $this->auditService->log(
                (int) $actor->id,
                'create',
                'perizinan',
                $permit->id,
                null,
                $this->snapshot($permit),
                $ip,
                $userAgent,
            );
            $this->notify($permit, TipeNotifikasi::PerizinanDiajukan);

            return $permit->load($this->relations());
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function ubah(
        int $id,
        array $attributes,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan]);
        $permit = $this->find($id, $actor);
        $attributes = array_intersect_key($attributes, array_flip([
            'jenis',
            'alasan',
            'tgl_mulai',
            'tgl_rencana_kembali',
        ]));

        if ($attributes === []) {
            throw ValidationException::withMessages([
                'perizinan' => 'Minimal satu data perizinan harus diubah.',
            ]);
        }

        if (array_key_exists('alasan', $attributes)) {
            $attributes['alasan'] = trim((string) $attributes['alasan']);

            if ($attributes['alasan'] === '') {
                throw ValidationException::withMessages([
                    'alasan' => 'Alasan wajib diisi.',
                ]);
            }
        }

        return DB::transaction(function () use ($permit, $attributes, $actor, $ip, $userAgent): Perizinan {
            $permit = Perizinan::query()->whereKey($permit->id)->firstOrFail();

            if ($permit->status !== StatusPerizinan::Diajukan) {
                throw new ConflictException('Perizinan hanya dapat diubah saat berstatus diajukan.');
            }

            $merged = [
                'tgl_mulai' => $attributes['tgl_mulai'] ?? $permit->tgl_mulai->toDateString(),
                'tgl_rencana_kembali' => $attributes['tgl_rencana_kembali'] ?? $permit->tgl_rencana_kembali->toDateString(),
            ];
            $this->validateDates($merged['tgl_mulai'], $merged['tgl_rencana_kembali']);
            $this->assertNoOverlap(
                (int) $permit->santri_id,
                $merged['tgl_mulai'],
                $merged['tgl_rencana_kembali'],
                (int) $permit->id,
            );

            $before = $this->snapshot($permit);
            $permit->fill($attributes)->save();
            $this->auditService->log(
                (int) $actor->id,
                'update',
                'perizinan',
                $permit->id,
                $before,
                $this->snapshot($permit->refresh()),
                $ip,
                $userAgent,
            );

            return $permit->load($this->relations());
        });
    }

    public function setujui(
        int $id,
        User $actor,
        ?string $catatanKeputusan,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $this->authorizeRole($actor, [Role::KepalaPengasuhan, Role::Pimpinan]);

        return $this->transition(
            $this->find($id, $actor),
            'setujui',
            $actor,
            [
                'disetujui_oleh' => $actor->id,
                'catatan_keputusan' => $catatanKeputusan,
            ],
            'approve',
            TipeNotifikasi::PerizinanDisetujui,
            $ip,
            $userAgent,
        );
    }

    public function tolak(
        int $id,
        string $catatanKeputusan,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $this->authorizeRole($actor, [Role::KepalaPengasuhan, Role::Pimpinan]);

        if (trim($catatanKeputusan) === '') {
            throw ValidationException::withMessages([
                'catatan_keputusan' => 'Catatan keputusan wajib diisi saat menolak perizinan.',
            ]);
        }

        return $this->transition(
            $this->find($id, $actor),
            'tolak',
            $actor,
            ['catatan_keputusan' => trim($catatanKeputusan)],
            'reject',
            TipeNotifikasi::PerizinanDitolak,
            $ip,
            $userAgent,
        );
    }

    public function berangkat(int $id, User $actor, ?string $ip, ?string $userAgent): Perizinan
    {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan]);

        return $this->transition(
            $this->find($id, $actor),
            'berangkat',
            $actor,
            ['tgl_berangkat_aktual' => now()],
            'berangkat',
            TipeNotifikasi::PerizinanBerangkat,
            $ip,
            $userAgent,
        );
    }

    /**
     * @return array{perizinan: Perizinan, terlambat_hari: int}
     */
    public function kembali(
        int $id,
        string $tglKembaliAktual,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): array {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan]);
        $permit = $this->find($id, $actor);
        $actual = Carbon::parse($tglKembaliAktual);
        $lateDays = $this->hitungTerlambatHari($permit->tgl_rencana_kembali, $actual);
        $isLate = $lateDays > 0;
        $targetStatus = $isLate ? StatusPerizinan::TerlambatKembali : StatusPerizinan::Kembali;

        $updated = $this->transition(
            $permit,
            'kembali',
            $actor,
            [
                'tgl_kembali_aktual' => $actual,
                'status' => $targetStatus,
            ],
            'kembali',
            $isLate ? TipeNotifikasi::PerizinanTerlambatKembali : TipeNotifikasi::PerizinanKembali,
            $ip,
            $userAgent,
        );
        $updated->setAttribute('terlambat_hari', $lateDays);

        return [
            'perizinan' => $updated,
            'terlambat_hari' => $lateDays,
        ];
    }

    public function batal(int $id, User $actor, ?string $ip, ?string $userAgent): Perizinan
    {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan]);

        return $this->transition(
            $this->find($id, $actor),
            'batal',
            $actor,
            [],
            'cancel',
            TipeNotifikasi::PerizinanDibatalkan,
            $ip,
            $userAgent,
        );
    }

    /**
     * @param  array<int, int>  $santriIds
     * @return Collection<int, Perizinan>
     */
    public function izinAktifPadaTanggal(array $santriIds, Carbon $tanggal): Collection
    {
        if ($santriIds === []) {
            return new Collection;
        }

        $date = $tanggal->toDateString();

        return Perizinan::query()
            ->whereIn('santri_id', $santriIds)
            ->where('status', StatusPerizinan::SedangIzin)
            ->where('tgl_mulai', '<=', $this->dateBoundary($date, true))
            ->where('tgl_rencana_kembali', '>=', $this->dateBoundary($date))
            ->with($this->relations())
            ->get()
            ->keyBy('santri_id');
    }

    public function hitungTerlambatHari(mixed $tglRencanaKembali, mixed $tglKembaliAktual): int
    {
        if ($tglRencanaKembali === null || $tglKembaliAktual === null) {
            return 0;
        }

        $planned = Carbon::parse($tglRencanaKembali)->startOfDay();
        $actual = Carbon::parse($tglKembaliAktual)->startOfDay();

        return $actual->greaterThan($planned) ? (int) $planned->diffInDays($actual) : 0;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function rekapLaporan(array $filters, User $user): LazyCollection
    {
        return $this->queryLaporan($filters, $user)
            ->with(['santri:id,nis,nama,kelas_id'])
            ->orderBy('tgl_mulai')
            ->orderBy('id')
            ->lazy(500)
            ->map(fn (Perizinan $permit): array => [
                'nis' => $permit->santri?->nis ?? '-',
                'nama' => $permit->santri?->nama ?? '-',
                'jenis' => $permit->jenis->value,
                'tgl_mulai' => $permit->tgl_mulai?->toDateString(),
                'tgl_rencana_kembali' => $permit->tgl_rencana_kembali?->toDateString(),
                'tgl_kembali_aktual' => $permit->tgl_kembali_aktual?->toDateString(),
                'status' => $permit->status->value,
                'terlambat_hari' => $this->hitungTerlambatHari(
                    $permit->tgl_rencana_kembali,
                    $permit->tgl_kembali_aktual,
                ),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function rekapTotalLaporan(array $filters, User $user): array
    {
        $totals = [];
        foreach (StatusPerizinan::cases() as $status) {
            $totals[$status->value] = 0;
        }
        $totals['jumlah_izin'] = 0;
        $totals['total_terlambat_hari'] = 0;

        $this->queryLaporan($filters, $user)
            ->select(['id', 'status', 'tgl_rencana_kembali', 'tgl_kembali_aktual'])
            ->chunkById(500, function (Collection $permits) use (&$totals): void {
                foreach ($permits as $permit) {
                    $statusKey = $permit->status->value;
                    if (array_key_exists($statusKey, $totals)) {
                        $totals[$statusKey]++;
                    }
                    $totals['jumlah_izin']++;
                    $totals['total_terlambat_hari'] += $this->hitungTerlambatHari(
                        $permit->tgl_rencana_kembali,
                        $permit->tgl_kembali_aktual,
                    );
                }
            });

        return $totals;
    }

    /**
     * @return array<string, int>
     */
    public function rekapSantriPeriode(int $santriId, Carbon $dari, Carbon $sampai): array
    {
        $totals = [];
        foreach (StatusPerizinan::cases() as $status) {
            $totals[$status->value] = 0;
        }
        $totals['jumlah_izin'] = 0;
        $totals['total_terlambat_hari'] = 0;

        $permits = Perizinan::query()
            ->where('santri_id', $santriId)
            ->whereDate('tgl_mulai', '>=', $dari->toDateString())
            ->whereDate('tgl_mulai', '<=', $sampai->toDateString())
            ->get(['id', 'status', 'tgl_rencana_kembali', 'tgl_kembali_aktual']);

        foreach ($permits as $permit) {
            $totals[$permit->status->value]++;
            $totals['jumlah_izin']++;
            $totals['total_terlambat_hari'] += $this->hitungTerlambatHari(
                $permit->tgl_rencana_kembali,
                $permit->tgl_kembali_aktual,
            );
        }

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Perizinan>
     */
    private function queryLaporan(array $filters, User $user): Builder
    {
        $query = Perizinan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'));

        return $query
            ->when(isset($filters['santri_id']), fn (Builder $builder) => $builder->where('santri_id', (int) $filters['santri_id']))
            ->when(isset($filters['kelas_id']), fn (Builder $builder) => $builder->whereHas(
                'santri',
                fn (Builder $santriQuery) => $santriQuery->where('kelas_id', (int) $filters['kelas_id']),
            ))
            ->when(isset($filters['jenis']), fn (Builder $builder) => $builder->where('jenis', $filters['jenis']))
            ->when(isset($filters['status']), fn (Builder $builder) => $builder->where('status', $filters['status']))
            ->when(isset($filters['dari']), fn (Builder $builder) => $builder->whereDate('tgl_mulai', '>=', $filters['dari']))
            ->when(isset($filters['sampai']), fn (Builder $builder) => $builder->whereDate('tgl_mulai', '<=', $filters['sampai']));
    }

    /**
     * @param  Builder<Perizinan>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Perizinan>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['santri_id']), fn (Builder $builder) => $builder->where('santri_id', $filters['santri_id']))
            ->when(isset($filters['kelas_id']), fn (Builder $builder) => $builder->whereHas(
                'santri',
                fn (Builder $santriQuery) => $santriQuery->where('kelas_id', $filters['kelas_id']),
            ))
            ->when(isset($filters['jenis']), fn (Builder $builder) => $builder->where('jenis', $filters['jenis']))
            ->when(isset($filters['status']), fn (Builder $builder) => $builder->where('status', $filters['status']))
            ->when(isset($filters['dari']), fn (Builder $builder) => $builder->where(
                'tgl_rencana_kembali',
                '>=',
                $this->dateBoundary($filters['dari']),
            ))
            ->when(isset($filters['sampai']), fn (Builder $builder) => $builder->where(
                'tgl_mulai',
                '<=',
                $this->dateBoundary($filters['sampai'], true),
            ));
    }

    private function assertNoOverlap(int $santriId, string $start, string $end, ?int $exceptId = null): void
    {
        $overlapExists = Perizinan::query()
            ->where('santri_id', $santriId)
            ->whereIn('status', [
                StatusPerizinan::Diajukan,
                StatusPerizinan::Disetujui,
                StatusPerizinan::SedangIzin,
            ])
            ->where('tgl_mulai', '<=', $this->dateBoundary($end, true))
            ->where('tgl_rencana_kembali', '>=', $this->dateBoundary($start))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($overlapExists) {
            throw new ConflictException('Rentang tanggal bertumpang tindih dengan perizinan aktif santri.');
        }
    }

    private function validateDates(string $start, string $end): void
    {
        if (Carbon::parse($end)->lessThan(Carbon::parse($start))) {
            throw ValidationException::withMessages([
                'tgl_rencana_kembali' => 'Tanggal rencana kembali harus sama atau setelah tanggal mulai.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(
        Perizinan $permit,
        string $action,
        User $actor,
        array $attributes,
        string $auditAction,
        TipeNotifikasi $notificationType,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        return DB::transaction(function () use (
            $permit,
            $action,
            $actor,
            $attributes,
            $auditAction,
            $notificationType,
            $ip,
            $userAgent,
        ): Perizinan {
            $permit = Perizinan::query()->whereKey($permit->id)->firstOrFail();
            $currentStatus = $permit->status->value;
            $target = self::TRANSITIONS[$currentStatus][$action] ?? null;

            if ($target === null) {
                throw new ConflictException('Transisi status perizinan tidak valid.');
            }

            if ($action === 'setujui'
                && $actor->role === Role::KepalaPengasuhan
                && Carbon::parse($permit->tgl_mulai)->diffInDays(Carbon::parse($permit->tgl_rencana_kembali)) >= 3) {
                throw new AuthorizationException('Izin dengan durasi minimal 3 hari hanya dapat disetujui pimpinan.');
            }

            $before = $this->snapshot($permit);
            $attributes['status'] ??= is_array($target)
                ? StatusPerizinan::from($target[0])
                : StatusPerizinan::from($target);
            $permit->fill($attributes)->save();
            $this->auditService->log(
                (int) $actor->id,
                $auditAction,
                'perizinan',
                $permit->id,
                $before,
                $this->snapshot($permit->refresh()),
                $ip,
                $userAgent,
            );
            $this->notify($permit, $notificationType);

            return $permit->load($this->relations());
        });
    }

    private function authorizeRole(User $user, array $allowedRoles): void
    {
        if (! in_array($user->role, $allowedRoles, true)) {
            throw new AuthorizationException(__('api.errors.forbidden'));
        }
    }

    private function notify(Perizinan $permit, TipeNotifikasi $type): void
    {
        [$title, $body] = match ($type) {
            TipeNotifikasi::PerizinanDiajukan => ['Izin diajukan', 'Permohonan izin santri menunggu keputusan.'],
            TipeNotifikasi::PerizinanDisetujui => ['Izin disetujui', 'Permohonan izin santri telah disetujui.'],
            TipeNotifikasi::PerizinanDitolak => ['Izin ditolak', 'Permohonan izin santri tidak disetujui.'],
            TipeNotifikasi::PerizinanBerangkat => ['Santri berangkat izin', 'Santri telah dicatat berangkat izin.'],
            TipeNotifikasi::PerizinanKembali => ['Santri telah kembali', 'Santri telah dicatat kembali tepat waktu.'],
            TipeNotifikasi::PerizinanTerlambatKembali => ['Santri terlambat kembali', 'Santri telah dicatat kembali setelah batas waktu.'],
            TipeNotifikasi::PerizinanDibatalkan => ['Izin dibatalkan', 'Permohonan izin santri telah dibatalkan.'],
            default => throw new \LogicException('Tipe notifikasi bukan bagian dari perizinan.'),
        };

        try {
            $this->notifyService->notify(
                (int) $permit->santri_id,
                $type,
                $title,
                $body,
                'perizinan',
                (int) $permit->id,
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal mengirim notifikasi perubahan perizinan.', [
                'perizinan_id' => $permit->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'santri:id,nis,nama,kelas_id,wali_id',
            'santri.kelas:id,nama',
            'diajukanOleh:id,name',
            'disetujuiOleh:id,name',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Perizinan $permit): array
    {
        return [
            'id' => $permit->id,
            'santri_id' => $permit->santri_id,
            'jenis' => $permit->jenis->value,
            'alasan' => $permit->alasan,
            'tgl_mulai' => $permit->tgl_mulai?->toDateString(),
            'tgl_rencana_kembali' => $permit->tgl_rencana_kembali?->toDateString(),
            'tgl_berangkat_aktual' => $permit->tgl_berangkat_aktual?->toIso8601String(),
            'tgl_kembali_aktual' => $permit->tgl_kembali_aktual?->toIso8601String(),
            'status' => $permit->status->value,
            'diajukan_oleh' => $permit->diajukan_oleh,
            'disetujui_oleh' => $permit->disetujui_oleh,
            'catatan_keputusan' => $permit->catatan_keputusan,
        ];
    }
}
