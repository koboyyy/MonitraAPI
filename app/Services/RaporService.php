<?php

namespace App\Services;

use App\Enums\PushStatus;
use App\Enums\StatusRaporMingguan;
use App\Enums\TipeNotifikasi;
use App\Exceptions\ConflictException;
use App\Jobs\SendNotifikasiPush;
use App\Models\Notifikasi;
use App\Models\RaporMingguan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RaporService
{
    public function __construct(
        private RaporScheduler $scheduler,
        private RaporSettingService $settingService,
        private RaporBuilder $builder,
        private SaranGenerator $saranGenerator,
        private AuditService $auditService,
        private NotifyService $notifyService,
    ) {}

    public function siapkanDraf(?Carbon $now = null): int
    {
        $now = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $jadwal = $this->scheduler->jadwalBerikutnya($now);
        if (! $this->scheduler->bolehSiapkan($jadwal, $now)) {
            return 0;
        }

        $periode = $this->scheduler->periodeUntukJadwal($jadwal);
        $created = 0;
        Santri::query()->where('status', 'aktif')->chunkById(100, function ($santris) use ($jadwal, $periode, &$created): void {
            foreach ($santris as $santri) {
                $rapor = RaporMingguan::query()->firstOrCreate(
                    ['santri_id' => $santri->id, 'periode_selesai' => $periode['periode_selesai']->toDateString()],
                    [
                        'periode_mulai' => $periode['periode_mulai']->toDateString(),
                        'dijadwalkan_pada' => $jadwal->toDateTimeString(),
                        'status' => StatusRaporMingguan::Draf,
                        'versi_skema' => 1,
                        'data' => null,
                    ],
                );
                if ($rapor->wasRecentlyCreated) {
                    $created++;
                    $this->auditService->log(null, 'create', 'rapor_mingguan', $rapor->id, null, $rapor->only([
                        'santri_id', 'periode_mulai', 'periode_selesai', 'dijadwalkan_pada', 'status',
                    ]), null, null);
                }
            }
        });

        return $created;
    }

    public function proses(?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');
        $prepared = $this->siapkanDraf($now);
        $sent = 0;
        $failed = 0;

        RaporMingguan::query()
            ->whereIn('status', [StatusRaporMingguan::Draf->value, StatusRaporMingguan::SiapKirim->value])
            ->orderBy('id')
            ->chunkById(100, function ($rapors) use ($now, &$sent, &$failed): void {
                foreach ($rapors as $rapor) {
                    $jadwal = $rapor->dijadwalkan_pada;
                    if (! $this->scheduler->dalamCatchUp($jadwal, $now)) {
                        continue;
                    }
                    try {
                        $this->kirim($rapor, null);
                        $sent++;
                    } catch (\Throwable) {
                        $failed++;
                    }
                }
            });

        $this->auditService->log(null, 'update', 'rapor_mingguan', null, null, [
            'aksi' => 'rapor:proses',
            'draf_disiapkan' => $prepared,
            'rapor_terkirim' => $sent,
            'rapor_gagal' => $failed,
        ], null, null);

        return ['draf_disiapkan' => $prepared, 'rapor_terkirim' => $sent, 'rapor_gagal' => $failed];
    }

    public function list(array $filters, User $user): array
    {
        $query = RaporMingguan::query()->with('santri:id,nama,nis,kelas_id')->whereHas('santri');
        $scope = app(SantriAccessService::class)->santriScope($user);
        $query->whereIn('santri_id', $scope->select('santris.id'));
        if (isset($filters['kelas_id'])) {
            $query->whereHas('santri', fn (Builder $q) => $q->where('kelas_id', (int) $filters['kelas_id']));
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['periode_selesai'])) {
            $query->whereDate('periode_selesai', $filters['periode_selesai']);
        }

        $rapors = $query->orderByDesc('periode_selesai')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
        $counts = RaporMingguan::query()
            ->whereIn('santri_id', $scope->select('santris.id'))
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->all();
        $jadwal = $this->scheduler->jadwalBerikutnya();

        return [
            'rapors' => $rapors,
            'meta' => [
                'jadwal_terbit' => $jadwal->toIso8601String(),
                'sisa_detik' => max(0, (int) Carbon::now('Asia/Jakarta')->diffInSeconds($jadwal, false)),
                'jumlah_per_status' => [
                    'draf' => (int) ($counts['draf'] ?? 0),
                    'siap_kirim' => (int) ($counts['siap_kirim'] ?? 0),
                    'terkirim' => (int) ($counts['terkirim'] ?? 0),
                ],
            ],
        ];
    }

    public function findForScope(int $id, User $user): RaporMingguan
    {
        $rapor = RaporMingguan::query()->with('santri')->findOrFail($id);
        $access = app(SantriAccessService::class);
        if (! $access->santriScope($user)->whereKey($rapor->santri_id)->exists()) {
            throw (new ModelNotFoundException)->setModel(RaporMingguan::class, [$id]);
        }

        return $rapor;
    }

    public function pratinjau(RaporMingguan $rapor): array
    {
        if ($rapor->data !== null) {
            return $rapor->data;
        }

        $santri = Santri::query()->with('kelas')->findOrFail($rapor->santri_id);
        $data = $this->builder->build(
            $santri,
            Carbon::parse((string) $rapor->periode_mulai, 'Asia/Jakarta')->startOfDay(),
            Carbon::parse((string) $rapor->periode_selesai, 'Asia/Jakarta')->startOfDay(),
        );
        $data['catatan_ustadz'] = $rapor->catatan_ustadz;
        $data['saran_tindak_lanjut'] = $this->saranGenerator->buat($data);

        return $data;
    }

    public function catatan(RaporMingguan $rapor, string $catatan, User $user): RaporMingguan
    {
        if ($rapor->status === StatusRaporMingguan::Terkirim) {
            throw new ConflictException('Rapor yang sudah terkirim tidak dapat diubah.', 'RAPOR_TERKUNCI');
        }
        $plain = trim(html_entity_decode(strip_tags($catatan), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $before = $rapor->only(['catatan_ustadz', 'status']);
        $rapor->update([
            'catatan_ustadz' => $plain === '' ? null : $plain,
            'catatan_oleh' => $user->id,
            'status' => StatusRaporMingguan::SiapKirim,
        ]);
        $this->auditService->log($user->id, 'update', 'rapor_mingguan', $rapor->id, $before, $rapor->only([
            'catatan_ustadz', 'catatan_oleh', 'status',
        ]), request()?->ip(), request()?->userAgent());

        return $rapor->refresh();
    }

    public function siap(RaporMingguan $rapor, User $user): RaporMingguan
    {
        if ($rapor->status === StatusRaporMingguan::Terkirim) {
            throw new ConflictException('Rapor yang sudah terkirim tidak dapat diubah.', 'RAPOR_TERKUNCI');
        }
        $rapor->update(['status' => StatusRaporMingguan::SiapKirim]);
        $this->auditService->log($user->id, 'update', 'rapor_mingguan', $rapor->id, null, ['status' => 'siap_kirim'], request()?->ip(), request()?->userAgent());

        return $rapor;
    }

    public function kirim(RaporMingguan $rapor, ?User $pengirim): RaporMingguan
    {
        if ($rapor->status === StatusRaporMingguan::Terkirim) {
            throw new ConflictException('Rapor sudah terkirim.', 'RAPOR_SUDAH_TERKIRIM');
        }

        return DB::transaction(function () use ($rapor, $pengirim): RaporMingguan {
            $rapor = RaporMingguan::query()->whereKey($rapor->id)->firstOrFail();
            $before = $rapor->only(['status', 'data', 'dikirim_pada', 'notifikasi_id']);
            $santri = Santri::query()->with('kelas')->findOrFail($rapor->santri_id);
            $data = $this->builder->build(
                $santri,
                Carbon::parse((string) $rapor->periode_mulai, 'Asia/Jakarta')->startOfDay(),
                Carbon::parse((string) $rapor->periode_selesai, 'Asia/Jakarta')->startOfDay(),
            );
            $data['catatan_ustadz'] = $rapor->catatan_ustadz;
            $data['saran_tindak_lanjut'] = $this->saranGenerator->buat($data);

            $rapor->data = $data;
            $rapor->versi_skema = 1;
            $rapor->status = StatusRaporMingguan::Terkirim;
            $rapor->dikirim_pada = Carbon::now('Asia/Jakarta');
            $rapor->dikirim_oleh = $pengirim?->id;
            $rapor->save();

            DB::afterCommit(function () use ($rapor): void {
                $this->notifyService->notify(
                    (int) $rapor->santri_id,
                    TipeNotifikasi::RaporMingguan,
                    'Rapor mingguan santri',
                    'Rapor mingguan telah tersedia.',
                    'rapor_mingguan',
                    (int) $rapor->id,
                );
                $santri = Santri::query()->with('wali.user')->find($rapor->santri_id);
                $waliUserId = $santri?->wali?->user?->id;
                if ($waliUserId !== null) {
                    $notifikasi = Notifikasi::query()
                        ->where('user_id', $waliUserId)
                        ->where('tipe', TipeNotifikasi::RaporMingguan)
                        ->where('ref_type', 'rapor_mingguan')
                        ->where('ref_id', $rapor->id)
                        ->first();
                    if ($notifikasi !== null) {
                        $rapor->update(['notifikasi_id' => $notifikasi->id]);
                    }
                }
            });

            $this->auditService->log(
                $pengirim?->id,
                'update',
                'rapor_mingguan',
                $rapor->id,
                $before,
                $rapor->only(['status', 'data', 'dikirim_pada', 'dikirim_oleh', 'notifikasi_id']),
                request()?->ip(),
                request()?->userAgent(),
            );

            return $rapor;
        });
    }

    public function kirimUlang(RaporMingguan $rapor, User $user): RaporMingguan
    {
        if ($rapor->status !== StatusRaporMingguan::Terkirim) {
            throw new ConflictException('Kirim ulang hanya untuk rapor yang sudah terkirim.', 'RAPOR_BELUM_TERKIRIM');
        }
        if ($rapor->notifikasi_id !== null) {
            $notifikasi = Notifikasi::query()->find($rapor->notifikasi_id);
            if ($notifikasi !== null) {
                $notifikasi->update(['push_status' => PushStatus::Pending]);
                DB::afterCommit(fn () => SendNotifikasiPush::dispatch($notifikasi->id)->afterCommit());
            }
        }
        $this->auditService->log($user->id, 'update', 'rapor_mingguan', $rapor->id, null, ['aksi' => 'kirim_ulang'], request()?->ip(), request()?->userAgent());

        return $rapor;
    }

    public function waliArsip(int $santriId, User $user): array
    {
        $rapors = RaporMingguan::query()
            ->where('santri_id', $santriId)
            ->where('status', StatusRaporMingguan::Terkirim)
            ->orderByDesc('periode_selesai')
            ->orderByDesc('id')
            ->paginate(20);

        return [
            'rapors' => $rapors,
            'rapor_berikutnya' => [
                'jadwal_terbit' => $this->scheduler->jadwalBerikutnya()->toIso8601String(),
            ],
        ];
    }

    public function waliFind(int $santriId, int $raporId): RaporMingguan
    {
        return RaporMingguan::query()
            ->where('santri_id', $santriId)
            ->where('status', StatusRaporMingguan::Terkirim)
            ->findOrFail($raporId);
    }
}
