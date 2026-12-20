<?php

namespace App\Services;

use App\Enums\StatusSantri;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\LencanaSantri;
use App\Models\Santri;
use App\Models\StreakSantri;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class StreakSantriService
{
    public function __construct(
        private StreakCalculator $calculator,
        private AuditService $auditService,
        private SantriAccessService $santriAccessService,
    ) {}

    /**
     * @return array<int, array{
     *     santri_id: int,
     *     streak_sekarang: int,
     *     streak_terpanjang: int,
     *     status: string,
     *     lencana: array<int, array{ambang: int, diraih_pada: ?string}>
     * }>
     */
    public function ringkasanUntukPengurus(User $user): array
    {
        $santris = $this->santriAccessService->santriScope($user)
            ->where('status', StatusSantri::Aktif)
            ->orderBy('id')
            ->get(['id', 'tgl_masuk']);

        if ($santris->isEmpty()) {
            return [];
        }

        $kind = JenisKegiatan::query()
            ->where('kode_sistem', 'subuh_berjamaah')
            ->where('is_active', true)
            ->first();

        if ($kind === null) {
            return $santris->map(fn (Santri $santri): array => [
                'santri_id' => (int) $santri->id,
                'streak_sekarang' => 0,
                'streak_terpanjang' => 0,
                'status' => 'belum_dikonfigurasi',
                'lencana' => [],
            ])->all();
        }

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $lookback = (int) config('streak.lookback_hari', 800);
        $awal = $today->copy()->subDays(max(0, $lookback - 1));
        $santriIds = $santris->modelKeys();
        $attendanceBySantri = Kehadiran::query()
            ->whereIn('santri_id', $santriIds)
            ->where('jenis_kegiatan_id', $kind->id)
            ->whereDate('tanggal', '>=', $awal->toDateString())
            ->whereDate('tanggal', '<=', $today->toDateString())
            ->get(['santri_id', 'tanggal', 'status'])
            ->groupBy('santri_id');
        $existingStreaks = StreakSantri::query()->whereIn('santri_id', $santriIds)->get()->keyBy('santri_id');
        $badgesBySantri = LencanaSantri::query()
            ->whereIn('santri_id', $santriIds)
            ->orderBy('ambang')
            ->get(['santri_id', 'ambang', 'diraih_pada'])
            ->groupBy('santri_id');

        return $santris->map(function (Santri $santri) use (
            $attendanceBySantri,
            $badgesBySantri,
            $existingStreaks,
            $kind,
            $awal,
            $today,
        ): array {
            $fromSantri = $awal->copy()->max(Carbon::parse((string) $santri->tgl_masuk, 'Asia/Jakarta')->startOfDay());
            $attendance = [];

            foreach ($attendanceBySantri->get($santri->id, []) as $record) {
                $attendance[$record->tanggal->toDateString()] = $record->status->value;
            }

            $result = $this->calculator::hitung(
                array_map('intval', $kind->hari ?? []),
                $attendance,
                $santri->tgl_masuk,
                $fromSantri,
                $today,
            );
            $existing = $existingStreaks->get($santri->id);
            $streakCount = (int) $result['streak_sekarang'];
            $earnedBadges = $badgesBySantri->get($santri->id, collect())->keyBy('ambang');
            $badges = collect([7, 14, 30, 60, 100])
                ->filter(fn (int $threshold): bool => $streakCount >= $threshold || $earnedBadges->has($threshold))
                ->map(fn (int $threshold): array => [
                    'ambang' => $threshold,
                    'diraih_pada' => $earnedBadges->get($threshold)?->diraih_pada?->toDateString()
                        ?? ($result['tanggal_ambang'][$threshold] ?? null),
                ])
                ->values()
                ->all();

            return [
                'santri_id' => (int) $santri->id,
                'streak_sekarang' => $streakCount,
                'streak_terpanjang' => max(
                    (int) ($existing?->streak_terpanjang ?? 0),
                    (int) $result['streak_terpanjang'],
                ),
                'status' => $result['status'],
                'lencana' => $badges,
            ];
        })->all();
    }

    public function hitungUlang(int $santriId): void
    {
        $this->hitungUlangBanyak([$santriId]);
    }

    /**
     * @param  array<int, int>|Collection<int, Santri>  $santriIds
     */
    public function hitungUlangBanyak(array|Collection $santriIds): void
    {
        $ids = $santriIds instanceof Collection
            ? $santriIds->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_map('intval', $santriIds);
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return;
        }

        $kind = JenisKegiatan::query()
            ->where('kode_sistem', 'subuh_berjamaah')
            ->where('is_active', true)
            ->first();
        $santris = Santri::query()->whereIn('id', $ids)->get();
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($kind === null) {
            foreach ($santris as $santri) {
                $before = StreakSantri::query()->where('santri_id', $santri->id)->first();
                $streak = StreakSantri::query()->updateOrCreate(
                    ['santri_id' => $santri->id],
                    [
                        'streak_sekarang' => 0,
                        'streak_terpanjang' => (int) ($before?->streak_terpanjang ?? 0),
                        'tanggal_mulai_streak' => null,
                        'terakhir_terpenuhi' => null,
                        'status' => 'belum_dikonfigurasi',
                        'dihitung_sampai' => $today,
                    ],
                );
                $this->auditService->log(
                    null,
                    'update',
                    'streak_santri',
                    $streak->id,
                    $before === null ? null : $before->only([
                        'streak_sekarang',
                        'streak_terpanjang',
                        'tanggal_mulai_streak',
                        'terakhir_terpenuhi',
                        'status',
                        'dihitung_sampai',
                    ]),
                    $streak->only([
                        'streak_sekarang',
                        'streak_terpanjang',
                        'tanggal_mulai_streak',
                        'terakhir_terpenuhi',
                        'status',
                        'dihitung_sampai',
                    ]),
                    null,
                    null,
                );
            }

            return;
        }

        $lookback = (int) config('streak.lookback_hari', 800);
        $awal = $today->copy()->subDays(max(0, $lookback - 1));
        $attendance = Kehadiran::query()
            ->whereIn('santri_id', $ids)
            ->where('jenis_kegiatan_id', $kind->id)
            ->whereDate('tanggal', '>=', $awal->toDateString())
            ->whereDate('tanggal', '<=', $today->toDateString())
            ->get(['santri_id', 'tanggal', 'status']);
        $bySantri = $attendance->groupBy('santri_id');
        $existingStreak = StreakSantri::query()->whereIn('santri_id', $ids)->get()->keyBy('santri_id');

        foreach ($santris as $santri) {
            $fromSantri = $awal->copy()->max(Carbon::parse((string) $santri->tgl_masuk, 'Asia/Jakarta')->startOfDay());
            $kehadiran = [];
            foreach ($bySantri->get($santri->id, []) as $record) {
                $kehadiran[$record->tanggal->toDateString()] = $record->status->value;
            }

            $hasil = $this->calculator::hitung(
                array_map('intval', $kind->hari ?? []),
                $kehadiran,
                $santri->tgl_masuk,
                $fromSantri,
                $today,
            );

            $existing = $existingStreak->get($santri->id);
            $terpanjang = max((int) ($existing?->streak_terpanjang ?? 0), (int) $hasil['streak_terpanjang']);

            $before = $existing;
            $streak = StreakSantri::query()->updateOrCreate(
                ['santri_id' => $santri->id],
                [
                    'streak_sekarang' => $hasil['streak_sekarang'],
                    'streak_terpanjang' => $terpanjang,
                    'tanggal_mulai_streak' => $hasil['tanggal_mulai_streak'],
                    'terakhir_terpenuhi' => $hasil['terakhir_terpenuhi'],
                    'status' => $hasil['status'],
                    'dihitung_sampai' => $today,
                ],
            );
            $this->auditService->log(
                null,
                'update',
                'streak_santri',
                $streak->id,
                $before === null ? null : $before->only([
                    'streak_sekarang',
                    'streak_terpanjang',
                    'tanggal_mulai_streak',
                    'terakhir_terpenuhi',
                    'status',
                    'dihitung_sampai',
                ]),
                $streak->only([
                    'streak_sekarang',
                    'streak_terpanjang',
                    'tanggal_mulai_streak',
                    'terakhir_terpenuhi',
                    'status',
                    'dihitung_sampai',
                ]),
                null,
                null,
            );

            foreach ($hasil['tanggal_ambang'] as $ambang => $tanggal) {
                $lencana = LencanaSantri::query()->firstOrCreate(
                    ['santri_id' => $santri->id, 'ambang' => (int) $ambang],
                    ['diraih_pada' => $tanggal],
                );
                if ($lencana->wasRecentlyCreated) {
                    $this->auditService->log(
                        null,
                        'create',
                        'lencana_santri',
                        $lencana->id,
                        null,
                        $lencana->only(['santri_id', 'ambang', 'diraih_pada']),
                        null,
                        null,
                    );
                }
            }
        }
    }

    public function untukSantri(int $santriId, ?string $bulan = null): array
    {
        $santri = Santri::query()->findOrFail($santriId);
        $kind = JenisKegiatan::query()
            ->where('kode_sistem', 'subuh_berjamaah')
            ->where('is_active', true)
            ->first();
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($kind === null) {
            $month = $this->bulan($bulan, $today);

            return [
                'streak_sekarang' => 0,
                'streak_terpanjang' => 0,
                'status' => 'belum_dikonfigurasi',
                'tanggal_mulai_streak' => null,
                'keterangan' => __('streak.belum_dikonfigurasi'),
                'pesan' => __('streak.belum_dikonfigurasi'),
                'kalender' => [
                    'bulan' => $month,
                    'hari' => [],
                ],
                'lencana' => $this->lencana($santriId, 0),
                'lencana_berikutnya' => $this->lencanaBerikutnya(0),
            ];
        }

        $month = $this->bulan($bulan, $today);
        $monthStart = Carbon::createFromFormat('Y-m', $month, 'Asia/Jakarta')->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $calculateEnd = $monthEnd->lt($today) ? $monthEnd : $today;
        $lookback = (int) config('streak.lookback_hari', 800);
        $calculateStart = $calculateEnd->copy()->subDays($lookback - 1)->max(Carbon::parse((string) $santri->tgl_masuk, 'Asia/Jakarta')->startOfDay());

        $attendance = Kehadiran::query()
            ->where('santri_id', $santriId)
            ->where('jenis_kegiatan_id', $kind->id)
            ->whereDate('tanggal', '>=', $calculateStart->toDateString())
            ->whereDate('tanggal', '<=', $calculateEnd->toDateString())
            ->get(['tanggal', 'status']);
        $kehadiran = [];
        foreach ($attendance as $record) {
            $kehadiran[$record->tanggal->toDateString()] = $record->status->value;
        }

        $hasil = $this->calculator::hitung(
            array_map('intval', $kind->hari ?? []),
            $kehadiran,
            $santri->tgl_masuk,
            $calculateStart,
            $calculateEnd,
        );
        $lencana = $this->lencana($santriId, (int) $hasil['streak_sekarang']);

        $calendar = collect($hasil['kalender'])
            ->filter(fn (array $day): bool => str_starts_with($day['tanggal'], $month))
            ->values()
            ->all();

        $state = StreakSantri::query()->where('santri_id', $santriId)->first();
        $terpanjang = max((int) ($state?->streak_terpanjang ?? 0), (int) $hasil['streak_terpanjang']);
        $status = $hasil['status'];

        return [
            'streak_sekarang' => (int) $hasil['streak_sekarang'],
            'streak_terpanjang' => $terpanjang,
            'status' => $status,
            'tanggal_mulai_streak' => $hasil['tanggal_mulai_streak'],
            'keterangan' => $this->keterangan($status),
            'pesan' => __('streak.'.$status, [], 'id'),
            'kalender' => [
                'bulan' => $month,
                'hari' => $calendar,
            ],
            'lencana' => $lencana,
            'lencana_berikutnya' => $this->lencanaBerikutnya((int) $hasil['streak_sekarang']),
        ];
    }

    public function ringkasan(int $santriId): array
    {
        $result = $this->untukSantri($santriId, Carbon::now('Asia/Jakarta')->format('Y-m'));

        return [
            'streak_sekarang' => $result['streak_sekarang'],
            'streak_terpanjang' => $result['streak_terpanjang'],
            'status' => $result['status'],
            'tanggal_mulai_streak' => $result['tanggal_mulai_streak'],
            'keterangan' => $result['keterangan'],
            'pesan' => $result['pesan'],
        ];
    }

    private function bulan(?string $bulan, Carbon $today): string
    {
        if ($bulan !== null) {
            return $bulan;
        }

        return $today->format('Y-m');
    }

    private function keterangan(string $status): string
    {
        return match ($status) {
            'belum_dikonfigurasi' => 'Kegiatan subuh berjamaah belum dikonfigurasi.',
            'belum_mulai' => 'Belum ada streak subuh berjamaah yang dimulai.',
            'aktif' => 'Streak subuh berjamaah sedang berjalan.',
            'beku' => 'Streak subuh berjamaah sedang dibekukan.',
            'putus' => 'Streak subuh berjamaah terputus.',
            default => 'Status streak belum tersedia.',
        };
    }

    private function lencana(int $santriId, int $streakSekarang): array
    {
        $earned = LencanaSantri::query()
            ->where('santri_id', $santriId)
            ->get(['ambang', 'diraih_pada'])
            ->keyBy('ambang');
        $names = (array) config('streak.lencana', []);
        $result = [];

        foreach ([7, 14, 30, 60, 100] as $ambang) {
            $record = $earned->get($ambang);
            $result[] = [
                'ambang' => $ambang,
                'nama' => (string) ($names[$ambang] ?? 'Lencana '.$ambang.' Hari'),
                'terbuka' => $record !== null || $streakSekarang >= $ambang,
                'diraih_pada' => $record?->diraih_pada?->toDateString(),
                'syarat' => 'Capai streak '.$ambang.' hari subuh berjamaah.',
            ];
        }

        return $result;
    }

    private function lencanaBerikutnya(int $streakSekarang): array
    {
        foreach ([7, 14, 30, 60, 100] as $ambang) {
            if ($streakSekarang < $ambang) {
                return [
                    'ambang' => $ambang,
                    'sisa_hari' => $ambang - $streakSekarang,
                ];
            }
        }

        return [
            'ambang' => null,
            'sisa_hari' => 0,
        ];
    }
}
