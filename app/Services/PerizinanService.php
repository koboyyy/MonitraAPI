<?php

namespace App\Services;

use App\Enums\RealisasiPerizinan;
use App\Enums\Role;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ApiValidationException;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use Throwable;

class PerizinanService
{
    /**
     * @var array<string, array<string, string|array<int, string>>>
     */
    private const TRANSITIONS = [
        'menunggu' => [
            'setujui' => 'disetujui',
            'tolak' => 'ditolak',
            'batalkan' => 'dibatalkan',
            'batal' => 'dibatalkan',
        ],
        'diajukan' => [
            'setujui' => 'disetujui',
            'tolak' => 'ditolak',
            'batal' => 'dibatalkan',
        ],
        'disetujui' => [
            'berangkat' => 'sedang_izin',
            'batal' => 'dibatalkan',
            'batalkan' => 'dibatalkan',
            'kembali' => ['kembali', 'terlambat_kembali'],
        ],
        'sedang_izin' => [
            'kembali' => ['kembali', 'terlambat_kembali'],
        ],
    ];

    public function __construct(
        private AuditService $auditService,
        private NotifyService $notifyService,
        private SantriAccessService $santriAccessService,
        private MaterialisasiKehadiranIzin $materialisasiKehadiranIzin,
    ) {}

    /**
     * @return array{menunggu_persetujuan: int, izin_aktif: int, terlambat_kembali: int}
     */
    public function ringkasanDashboard(Carbon $hariIni): array
    {
        $activeSantriIds = Santri::query()
            ->where('status', StatusSantri::Aktif)
            ->select('id');
        $menunggu = Perizinan::query()
            ->whereIn('santri_id', $activeSantriIds)
            ->whereIn('status', [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan])
            ->count();
        $izinAktif = Perizinan::query()
            ->whereIn('santri_id', $activeSantriIds)
            ->where(function (Builder $query): void {
                $query->where('status', StatusPerizinan::Disetujui)
                    ->orWhere('status', StatusPerizinan::SedangIzin);
            })
            ->count();
        $terlambat = Perizinan::query()
            ->whereIn('santri_id', $activeSantriIds)
            ->where(function (Builder $query) use ($hariIni): void {
                $query->where(function (Builder $new) use ($hariIni): void {
                    $new->where('status', StatusPerizinan::Disetujui)
                        ->where('realisasi', RealisasiPerizinan::SedangIzin)
                        ->where('selesai_pada', '<', $hariIni);
                })->orWhere(function (Builder $legacy) use ($hariIni): void {
                    $legacy->where('status', StatusPerizinan::SedangIzin)
                        ->where('tgl_rencana_kembali', '<', $hariIni->toDateString());
                });
            })
            ->count();

        return [
            'menunggu_persetujuan' => $menunggu,
            'izin_aktif' => $izinAktif,
            'terlambat_kembali' => $terlambat,
        ];
    }

    /**
     * @return array{berjalan: int, izin_aktif: int, terlambat_kembali: int, terbaru: array{status: ?string}}
     */
    public function ringkasanSantri(int $santriId): array
    {
        $berjalan = Perizinan::query()
            ->where('santri_id', $santriId)
            ->where(function (Builder $query): void {
                $query->where('status', StatusPerizinan::Disetujui)
                    ->orWhere('status', StatusPerizinan::SedangIzin);
            })
            ->count();
        $terlambat = Perizinan::query()
            ->where('santri_id', $santriId)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $new): void {
                    $new->where('status', StatusPerizinan::Disetujui)
                        ->where('realisasi', RealisasiPerizinan::TerlambatKembali);
                })->orWhere('status', StatusPerizinan::TerlambatKembali);
            })
            ->count();

        $latestStatus = Perizinan::query()
            ->where('santri_id', $santriId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('status');

        return [
            'berjalan' => $berjalan,
            'izin_aktif' => $berjalan,
            'terlambat_kembali' => $terlambat,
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
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function counts(array $filters, User $user): array
    {
        $query = Perizinan::query()
            ->whereIn('santri_id', $this->santriAccessService->santriScope($user)->select('santris.id'));
        $this->applyFilters($query, $filters);
        $counts = [];
        foreach (['menunggu', 'disetujui', 'ditolak', 'dibatalkan'] as $status) {
            $counts[$status] = (clone $query)->where('status', $status)->count();
        }

        return $counts;
    }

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
            ->where(function (Builder $query): void {
                $query->where('status', StatusPerizinan::Disetujui)
                    ->orWhere('status', StatusPerizinan::SedangIzin);
            })
            ->with($this->relations());

        if (($filters['terlambat'] ?? false) === true || ($filters['terlambat'] ?? null) === '1') {
            $query->where(function (Builder $query): void {
                $query->where(function (Builder $new): void {
                    $new->where('status', StatusPerizinan::Disetujui)
                        ->where('realisasi', RealisasiPerizinan::SedangIzin)
                        ->where('selesai_pada', '<', now());
                })->orWhere(function (Builder $legacy): void {
                    $legacy->where('status', StatusPerizinan::SedangIzin)
                        ->where('tgl_rencana_kembali', '<', now()->toDateString());
                });
            });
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
            ->where('status', '!=', StatusPerizinan::Dibatalkan)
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
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Ustadz, Role::Wali]);
        $santriId = (int) $attributes['santri_id'];

        if ($actor->role === Role::Wali) {
            if (! $this->santriAccessService->waliOwnsSantri($actor, $santriId)) {
                throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
            }
        } elseif (! $this->santriAccessService->santriScope($actor)->whereKey($santriId)->exists()) {
            if ($actor->role === Role::Ustadz) {
                throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
            }
            throw new AuthorizationException('Santri berada di luar cakupan pencatat.');
        }

        $santri = Santri::query()->findOrFail($santriId);

        if ($santri->status !== StatusSantri::Aktif) {
            throw ValidationException::withMessages([
                'santri_id' => 'Perizinan hanya dapat diajukan untuk santri aktif.',
            ]);
        }

        $normalized = $this->normalizeSubmissionDates($attributes);
        $this->validateDates($normalized['mulai_pada'], $normalized['selesai_pada']);

        $pendingCount = Perizinan::query()
            ->where('santri_id', $santriId)
            ->where('status', StatusPerizinan::Menunggu)
            ->count();
        $maksMenunggu = (int) config('perizinan.maks_menunggu_per_santri', 5);
        if ($pendingCount >= $maksMenunggu) {
            throw new ApiValidationException(
                'Maksimal 5 pengajuan perizinan menunggu per santri.',
                'BATAS_PENGAJUAN',
            );
        }

        if (trim((string) ($attributes['alasan'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($attributes, $normalized, $actor, $ip, $userAgent, $santriId): Perizinan {
            $this->assertNoOverlap(
                $santriId,
                $normalized['mulai_pada'],
                $normalized['selesai_pada'],
            );
            $lampiranPath = null;
            if (isset($attributes['lampiran'])) {
                $lampiranPath = Storage::disk('local')->putFile(
                    'perizinan/lampiran',
                    $attributes['lampiran'],
                );
            }

            $permit = Perizinan::query()->create([
                'santri_id' => $santriId,
                'jenis' => $attributes['jenis'],
                'alasan' => trim((string) $attributes['alasan']),
                'mulai_pada' => $normalized['mulai_pada'],
                'selesai_pada' => $normalized['selesai_pada'],
                'tgl_mulai' => Carbon::parse($normalized['mulai_pada'])->toDateString(),
                'tgl_rencana_kembali' => Carbon::parse($normalized['selesai_pada'])->toDateString(),
                'status' => StatusPerizinan::Menunggu,
                'realisasi' => null,
                'lampiran_path' => $lampiranPath,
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
            if ($actor->role !== Role::Wali) {
                DB::afterCommit(fn () => $this->notify($permit, TipeNotifikasi::PerizinanDiajukan));
            }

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
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Wali, Role::Ustadz]);
        $permit = $actor->role === Role::Wali
            ? $this->findForWaliById((int) Perizinan::query()->whereKey($id)->value('santri_id'), $id, $actor)
            : $this->find($id, $actor);
        $attributes = array_intersect_key($attributes, array_flip([
            'jenis',
            'alasan',
            'tgl_mulai',
            'tgl_rencana_kembali',
            'mulai_pada',
            'selesai_pada',
            'lampiran',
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

            if (! in_array($permit->status, [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan], true)) {
                throw new ConflictException(
                    'Perizinan hanya dapat diubah saat menunggu persetujuan.',
                    'IZIN_SUDAH_DIPROSES',
                );
            }

            $merged = [
                'mulai_pada' => $attributes['mulai_pada']
                    ?? $attributes['tgl_mulai']
                    ?? $permit->mulai_pada?->format('Y-m-d H:i:s')
                    ?? $permit->tgl_mulai?->toDateString().' 00:00:00',
                'selesai_pada' => $attributes['selesai_pada']
                    ?? $attributes['tgl_rencana_kembali']
                    ?? $permit->selesai_pada?->format('Y-m-d H:i:s')
                    ?? $permit->tgl_rencana_kembali?->toDateString().' 23:59:59',
            ];
            $normalized = $this->normalizeSubmissionDates($merged);
            $this->validateDates($normalized['mulai_pada'], $normalized['selesai_pada']);
            $this->assertNoOverlap(
                (int) $permit->santri_id,
                $normalized['mulai_pada'],
                $normalized['selesai_pada'],
                (int) $permit->id,
            );

            $before = $this->snapshot($permit);
            $lampiranPath = null;
            if (isset($attributes['lampiran'])) {
                $lampiranPath = Storage::disk('local')->putFile('perizinan/lampiran', $attributes['lampiran']);
                if ($permit->lampiran_path) {
                    Storage::disk('local')->delete($permit->lampiran_path);
                }
            }
            unset($attributes['lampiran']);
            $values = [
                ...$attributes,
                'mulai_pada' => $normalized['mulai_pada'],
                'selesai_pada' => $normalized['selesai_pada'],
                'tgl_mulai' => Carbon::parse($normalized['mulai_pada'])->toDateString(),
                'tgl_rencana_kembali' => Carbon::parse($normalized['selesai_pada'])->toDateString(),
                'lampiran_path' => $lampiranPath ?? $permit->lampiran_path,
            ];
            $affected = Perizinan::query()
                ->whereKey($permit->id)
                ->whereIn('status', [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan])
                ->update($values);
            if ($affected !== 1) {
                throw new ConflictException(
                    'Perizinan sudah diproses dan tidak dapat diubah.',
                    'IZIN_SUDAH_DIPROSES',
                );
            }
            $permit->refresh();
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
        $this->authorizeRole($actor, [Role::KepalaPengasuhan, Role::Ustadz]);
        $permit = $this->transition(
            $this->find($id, $actor),
            'setujui',
            $actor,
            [
                'disetujui_oleh' => $actor->id,
                'diputuskan_oleh' => $actor->id,
                'diputuskan_pada' => now(),
                'catatan_keputusan' => $catatanKeputusan,
                'realisasi' => RealisasiPerizinan::BelumBerangkat,
            ],
            'approve',
            TipeNotifikasi::PerizinanDisetujui,
            $ip,
            $userAgent,
        );
        $this->materialisasiKehadiranIzin->terapkan($permit);

        return $permit;
    }

    public function tolak(
        int $id,
        string $catatanKeputusan,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $this->authorizeRole($actor, [Role::KepalaPengasuhan, Role::Ustadz]);

        if (trim($catatanKeputusan) === '') {
            throw ValidationException::withMessages([
                'catatan_keputusan' => 'Catatan keputusan wajib diisi saat menolak perizinan.',
            ]);
        }

        return $this->transition(
            $this->find($id, $actor),
            'tolak',
            $actor,
            [
                'diputuskan_oleh' => $actor->id,
                'diputuskan_pada' => now(),
                'catatan_keputusan' => trim($catatanKeputusan),
            ],
            'reject',
            TipeNotifikasi::PerizinanDitolak,
            $ip,
            $userAgent,
        );
    }

    public function berangkat(int $id, User $actor, ?string $ip, ?string $userAgent): Perizinan
    {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Ustadz]);

        return $this->transition(
            $this->find($id, $actor),
            'berangkat',
            $actor,
            [
                'tgl_berangkat_aktual' => now(),
                'realisasi' => RealisasiPerizinan::SedangIzin,
                'status' => StatusPerizinan::Disetujui,
            ],
            'berangkat',
            TipeNotifikasi::PerizinanBerangkat,
            $ip,
            $userAgent,
        );
    }

    /**
     * @return array{perizinan: Perizinan, terlambat_hari: int, terlambat_menit: int}
     */
    public function kembali(
        int $id,
        string $tglKembaliAktual,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): array {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Ustadz]);
        $permit = $this->find($id, $actor);
        if (! in_array($permit->status, [StatusPerizinan::SedangIzin, StatusPerizinan::Disetujui], true)
            || ($permit->status === StatusPerizinan::Disetujui
                && $permit->realisasi !== RealisasiPerizinan::SedangIzin)) {
            throw new ConflictException(
                'Transisi status perizinan tidak valid.',
                'CONFLICT',
            );
        }
        $actual = Carbon::parse($tglKembaliAktual);
        $deadline = $permit->status === StatusPerizinan::SedangIzin
            ? Carbon::parse($permit->tgl_rencana_kembali)->endOfDay()
            : ($permit->selesai_pada ?? Carbon::parse($permit->tgl_rencana_kembali)->endOfDay());
        $tolerance = (int) config('perizinan.toleransi_menit', 0);
        $lateMinutes = $actual->greaterThan($deadline->copy()->addMinutes($tolerance))
            ? (int) $deadline->diffInMinutes($actual, false)
            : 0;
        $lateMinutes = max(0, $lateMinutes - $tolerance);
        $isLate = $lateMinutes > 0;
        $targetRealisasi = $isLate
            ? RealisasiPerizinan::TerlambatKembali
            : RealisasiPerizinan::Kembali;

        $updated = $this->transition(
            $permit,
            'kembali',
            $actor,
            [
                'tgl_kembali_aktual' => $actual,
                'realisasi' => $targetRealisasi,
                'status' => StatusPerizinan::Disetujui,
            ],
            'kembali',
            $isLate ? TipeNotifikasi::PerizinanTerlambatKembali : TipeNotifikasi::PerizinanKembali,
            $ip,
            $userAgent,
        );
        $updated->setAttribute('terlambat_menit', $lateMinutes);
        $updated->setAttribute('terlambat_hari', (int) floor($lateMinutes / 1440));

        return [
            'perizinan' => $updated,
            'terlambat_hari' => (int) floor($lateMinutes / 1440),
            'terlambat_menit' => $lateMinutes,
        ];
    }

    public function batal(int $id, User $actor, ?string $ip, ?string $userAgent): Perizinan
    {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Ustadz]);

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
    public function findForWaliById(int $santriId, int $perizinanId, User $wali): Perizinan
    {
        if (! $this->santriAccessService->waliOwnsSantri($wali, $santriId)) {
            throw (new ModelNotFoundException)->setModel(Santri::class, [$santriId]);
        }

        $permit = Perizinan::query()
            ->where('santri_id', $santriId)
            ->whereKey($perizinanId)
            ->where('status', '!=', StatusPerizinan::Dibatalkan)
            ->with($this->relations())
            ->first();

        if ($permit === null) {
            throw (new ModelNotFoundException)->setModel(Perizinan::class, [$perizinanId]);
        }

        return $permit;
    }

    public function ubahForWali(
        int $santriId,
        int $perizinanId,
        array $attributes,
        User $wali,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $permit = $this->findForWaliById($santriId, $perizinanId, $wali);

        if (! in_array($permit->status, [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan], true)) {
            throw new ConflictException(
                'Perizinan sudah diproses dan tidak dapat diubah.',
                'IZIN_SUDAH_DIPROSES',
            );
        }

        return $this->ubah($perizinanId, $attributes, $wali, $ip, $userAgent);
    }

    public function hapusForWali(
        int $santriId,
        int $perizinanId,
        User $wali,
        ?string $ip,
        ?string $userAgent,
    ): void {
        $permit = $this->findForWaliById($santriId, $perizinanId, $wali);

        if (! in_array($permit->status, [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan], true)) {
            throw new ConflictException(
                'Perizinan sudah diproses dan tidak dapat dibatalkan.',
                'IZIN_SUDAH_DIPROSES',
            );
        }

        DB::transaction(function () use ($permit, $wali, $ip, $userAgent): void {
            $before = $this->snapshot($permit);
            $affected = Perizinan::query()
                ->whereKey($permit->id)
                ->whereIn('status', [StatusPerizinan::Menunggu, StatusPerizinan::Diajukan])
                ->update([
                    'status' => StatusPerizinan::Dibatalkan,
                    'dibatalkan_oleh' => $wali->id,
                    'dibatalkan_pada' => now(),
                ]);

            if ($affected !== 1) {
                throw new ConflictException(
                    'Pengajuan perizinan sudah diproses.',
                    'PENGAJUAN_DIBATALKAN',
                );
            }

            $permit->refresh();
            $this->auditService->log(
                (int) $wali->id,
                'cancel',
                'perizinan',
                $permit->id,
                $before,
                $this->snapshot($permit),
                $ip,
                $userAgent,
            );
        });
    }

    public function batalkanDisetujui(
        int $id,
        string $alasan,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): Perizinan {
        $this->authorizeRole($actor, [Role::Admin, Role::KepalaPengasuhan, Role::Ustadz]);
        $permit = $this->find($id, $actor);

        if ($permit->status !== StatusPerizinan::Disetujui
            || $permit->realisasi !== RealisasiPerizinan::BelumBerangkat) {
            throw new ConflictException(
                'Perizinan disetujui hanya dapat dibatalkan sebelum berangkat.',
                'IZIN_TIDAK_DAPAT_DIBATALKAN',
            );
        }

        $updated = $this->transition(
            $permit,
            'batalkan',
            $actor,
            [
                'dibatalkan_oleh' => $actor->id,
                'dibatalkan_pada' => now(),
                'alasan_pembatalan' => trim($alasan),
            ],
            'cancel',
            TipeNotifikasi::PerizinanDibatalkan,
            $ip,
            $userAgent,
        );
        $deleted = $this->materialisasiKehadiranIzin->hapusUntukPerizinan($updated);
        $this->auditService->log(
            (int) $actor->id,
            'cancel_materialized',
            'perizinan',
            $updated->id,
            ['jumlah_kehadiran_dihapus' => 0],
            ['jumlah_kehadiran_dihapus' => $deleted],
            $ip,
            $userAgent,
        );

        return $updated;
    }

    public function lampiranForWali(int $santriId, int $perizinanId, User $wali): Perizinan
    {
        return $this->findForWaliById($santriId, $perizinanId, $wali);
    }

    public function lampiranForPengurus(int $id, User $actor): Perizinan
    {
        return $this->find($id, $actor);
    }

    public function izinAktifPadaTanggal(array $santriIds, Carbon $tanggal): Collection
    {
        return $this->izinDisetujuiPada($santriIds, $tanggal);
    }

    public function izinDisetujuiPada(array $santriIds, Carbon $tanggal): Collection
    {
        if ($santriIds === []) {
            return new Collection;
        }

        $dayStart = $tanggal->copy()->startOfDay();
        $dayEnd = $tanggal->copy()->endOfDay();

        $permits = Perizinan::query()
            ->whereIn('santri_id', $santriIds)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $new): void {
                    $new->where('status', StatusPerizinan::Disetujui)
                        ->where('realisasi', RealisasiPerizinan::SedangIzin);
                })->orWhere('status', StatusPerizinan::SedangIzin);
            })
            ->with($this->relations())
            ->get();

        return $permits
            ->filter(function (Perizinan $permit) use ($dayStart, $dayEnd): bool {
                $start = $permit->status === StatusPerizinan::SedangIzin
                    ? $permit->tgl_mulai?->copy()->startOfDay()
                    : ($permit->mulai_pada?->copy() ?? $permit->tgl_mulai?->copy()->startOfDay());
                $end = $permit->status === StatusPerizinan::SedangIzin
                    ? $permit->tgl_rencana_kembali?->copy()->endOfDay()
                    : ($permit->selesai_pada?->copy() ?? $permit->tgl_rencana_kembali?->copy()->endOfDay());

                if ($start === null || $end === null) {
                    return false;
                }

                return $start->lessThanOrEqualTo($dayEnd) && $end->greaterThanOrEqualTo($dayStart);
            })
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

    public function hitungTerlambatMenit(Perizinan $permit): int
    {
        if ($permit->tgl_kembali_aktual === null) {
            return 0;
        }

        $deadline = $permit->selesai_pada
            ?? Carbon::parse($permit->tgl_rencana_kembali)->endOfDay();
        $tolerance = (int) config('perizinan.toleransi_menit', 0);
        $actual = $permit->tgl_kembali_aktual;

        if (! $actual->greaterThan($deadline->copy()->addMinutes($tolerance))) {
            return 0;
        }

        $lateMinutes = (int) $deadline->diffInMinutes($actual, false);

        return max(0, $lateMinutes - $tolerance);
    }

    private function normalizeReportStatus(Perizinan $permit): string
    {
        return match ($permit->status) {
            StatusPerizinan::Diajukan => StatusPerizinan::Menunggu->value,
            StatusPerizinan::SedangIzin,
            StatusPerizinan::Kembali,
            StatusPerizinan::TerlambatKembali => StatusPerizinan::Disetujui->value,
            default => $permit->status->value,
        };
    }

    private function normalizeReportRealisasi(Perizinan $permit): ?string
    {
        if ($permit->realisasi !== null) {
            return $permit->realisasi->value;
        }

        return match ($permit->status) {
            StatusPerizinan::Disetujui => RealisasiPerizinan::BelumBerangkat->value,
            StatusPerizinan::SedangIzin => RealisasiPerizinan::SedangIzin->value,
            StatusPerizinan::Kembali => RealisasiPerizinan::Kembali->value,
            StatusPerizinan::TerlambatKembali => RealisasiPerizinan::TerlambatKembali->value,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LazyCollection<int, array<string, mixed>>
     */
    public function rekapLaporan(array $filters, User $user): LazyCollection
    {
        return $this->queryLaporan($filters, $user)
            ->with([
                'santri:id,nis,nama,kelas_id',
                'diajukanOleh:id,name',
            ])
            ->orderBy('tgl_mulai')
            ->orderBy('id')
            ->lazy(500)
            ->map(function (Perizinan $permit): array {
                $status = $this->normalizeReportStatus($permit);
                $realisasi = $this->normalizeReportRealisasi($permit);

                return [
                    'nis' => $permit->santri?->nis ?? '-',
                    'nama' => $permit->santri?->nama ?? '-',
                    'jenis' => $permit->jenis->value,
                    'mulai_pada' => $permit->mulai_pada?->toIso8601String()
                        ?? ($permit->tgl_mulai?->toDateString() === null ? null : $permit->tgl_mulai->toDateString().' 00:00:00'),
                    'selesai_pada' => $permit->selesai_pada?->toIso8601String()
                        ?? ($permit->tgl_rencana_kembali?->toDateString() === null ? null : $permit->tgl_rencana_kembali->toDateString().' 23:59:59'),
                    'diajukan_oleh' => $permit->diajukanOleh?->name ?? '-',
                    'status' => $status,
                    'realisasi' => $realisasi,
                    'terlambat_menit' => $this->hitungTerlambatMenit($permit),
                ];
            });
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
        foreach (RealisasiPerizinan::cases() as $realisasi) {
            $totals[$realisasi->value] = 0;
        }
        $totals['jumlah_izin'] = 0;
        $totals['total_terlambat_hari'] = 0;
        $totals['total_terlambat_menit'] = 0;

        $this->queryLaporan($filters, $user)
            ->select([
                'id',
                'status',
                'realisasi',
                'tgl_mulai',
                'tgl_rencana_kembali',
                'mulai_pada',
                'selesai_pada',
                'tgl_kembali_aktual',
            ])
            ->chunkById(500, function (Collection $permits) use (&$totals): void {
                foreach ($permits as $permit) {
                    $normalizedStatus = $this->normalizeReportStatus($permit);
                    if (array_key_exists($normalizedStatus, $totals)) {
                        $totals[$normalizedStatus]++;
                    }
                    $realisasiKey = $this->normalizeReportRealisasi($permit);
                    if ($realisasiKey !== null && array_key_exists($realisasiKey, $totals)) {
                        $totals[$realisasiKey]++;
                    }
                    $totals['jumlah_izin']++;
                    $totals['total_terlambat_hari'] += $this->hitungTerlambatHari(
                        $permit->tgl_rencana_kembali,
                        $permit->tgl_kembali_aktual,
                    );
                    $totals['total_terlambat_menit'] += $this->hitungTerlambatMenit($permit);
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
            ->when(isset($filters['status']), function (Builder $builder) use ($filters): void {
                $status = (string) $filters['status'];
                $mapped = match ($status) {
                    StatusPerizinan::Menunggu->value => [StatusPerizinan::Menunggu->value, StatusPerizinan::Diajukan->value],
                    StatusPerizinan::Disetujui->value => [
                        StatusPerizinan::Disetujui->value,
                        StatusPerizinan::SedangIzin->value,
                        StatusPerizinan::Kembali->value,
                        StatusPerizinan::TerlambatKembali->value,
                    ],
                    StatusPerizinan::Ditolak->value => [StatusPerizinan::Ditolak->value],
                    StatusPerizinan::Dibatalkan->value => [StatusPerizinan::Dibatalkan->value],
                    default => [$status],
                };
                $builder->whereIn('status', $mapped);
            })
            ->when(isset($filters['dari']), function (Builder $builder) use ($filters): void {
                $builder->where(function (Builder $range) use ($filters): void {
                    $range->whereNotNull('mulai_pada')
                        ->whereDate('mulai_pada', '>=', $filters['dari'])
                        ->orWhere(function (Builder $legacy) use ($filters): void {
                            $legacy->whereNull('mulai_pada')
                                ->whereDate('tgl_mulai', '>=', $filters['dari']);
                        });
                });
            })
            ->when(isset($filters['sampai']), function (Builder $builder) use ($filters): void {
                $builder->where(function (Builder $range) use ($filters): void {
                    $range->whereNotNull('mulai_pada')
                        ->whereDate('mulai_pada', '<=', $filters['sampai'])
                        ->orWhere(function (Builder $legacy) use ($filters): void {
                            $legacy->whereNull('mulai_pada')
                                ->whereDate('tgl_mulai', '<=', $filters['sampai']);
                        });
                });
            });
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

    private function normalizeSubmissionDates(array $attributes): array
    {
        $start = $attributes['mulai_pada'] ?? $attributes['tgl_mulai'] ?? null;
        $end = $attributes['selesai_pada'] ?? $attributes['tgl_rencana_kembali'] ?? null;

        if ($start === null || $end === null) {
            throw ValidationException::withMessages([
                'mulai_pada' => 'Waktu mulai dan selesai wajib diisi.',
            ]);
        }

        $startCarbon = Carbon::parse($start);
        $endCarbon = Carbon::parse($end);

        if (! array_key_exists('mulai_pada', $attributes)) {
            $startCarbon->startOfDay();
        }
        if (! array_key_exists('selesai_pada', $attributes)) {
            $endCarbon->endOfDay();
        }

        return [
            'mulai_pada' => $startCarbon->format('Y-m-d H:i:s'),
            'selesai_pada' => $endCarbon->format('Y-m-d H:i:s'),
        ];
    }

    private function assertNoOverlap(int $santriId, string $start, string $end, ?int $exceptId = null): void
    {
        $overlapExists = Perizinan::query()
            ->where('santri_id', $santriId)
            ->whereIn('status', [
                StatusPerizinan::Menunggu,
                StatusPerizinan::Diajukan,
                StatusPerizinan::Disetujui,
                StatusPerizinan::SedangIzin,
            ])
            ->where(function (Builder $query) use ($start, $end): void {
                $query->where(function (Builder $range) use ($start, $end): void {
                    $range->whereNotNull('mulai_pada')
                        ->where('mulai_pada', '<', $end)
                        ->where('selesai_pada', '>', $start);
                })->orWhere(function (Builder $range) use ($start, $end): void {
                    $range->where('tgl_mulai', '<=', Carbon::parse($end)->toDateString())
                        ->where('tgl_rencana_kembali', '>=', Carbon::parse($start)->toDateString());
                });
            })
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($overlapExists) {
            throw new ConflictException('Rentang tanggal bertumpang tindih dengan perizinan aktif santri.');
        }
    }

    private function validateDates(string $start, string $end): void
    {
        $startCarbon = Carbon::parse($start);
        $endCarbon = Carbon::parse($end);
        if ($endCarbon->lessThan($startCarbon)) {
            throw ValidationException::withMessages([
                'selesai_pada' => 'Waktu selesai harus sama atau setelah waktu mulai.',
                'tgl_rencana_kembali' => 'Tanggal rencana kembali harus sama atau setelah tanggal mulai.',
            ]);
        }
        $maksHari = (int) config('perizinan.maks_hari', 90);
        if ($startCarbon->diffInMinutes($endCarbon) > $maksHari * 24 * 60) {
            throw ValidationException::withMessages([
                'selesai_pada' => 'Durasi perizinan tidak boleh lebih dari 90 hari.',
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

            $before = $this->snapshot($permit);
            $attributes['status'] ??= is_array($target)
                ? StatusPerizinan::from($target[0])
                : StatusPerizinan::from($target);
            $affected = Perizinan::query()
                ->whereKey($permit->id)
                ->where('status', $currentStatus)
                ->update($attributes);
            if ($affected !== 1) {
                throw new ConflictException(
                    'Pengajuan perizinan telah dibatalkan atau diproses.',
                    'PENGAJUAN_DIBATALKAN',
                );
            }
            $permit = Perizinan::query()->whereKey($permit->id)->firstOrFail();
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
            DB::afterCommit(function () use ($permit, $notificationType): void {
                $this->notify($permit, $notificationType);
            });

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
