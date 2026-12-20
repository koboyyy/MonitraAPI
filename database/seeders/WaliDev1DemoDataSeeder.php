<?php

namespace Database\Seeders;

use App\Contracts\SkorKarakterProvider;
use App\Enums\JenisKelamin;
use App\Enums\JenisPembinaan;
use App\Enums\JenisPerizinan;
use App\Enums\MetodePembayaran;
use App\Enums\RealisasiPerizinan;
use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPembinaan;
use App\Enums\StatusPerizinan;
use App\Enums\StatusRaporMingguan;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kehadiran;
use App\Models\Notifikasi;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Perizinan;
use App\Models\RaporMingguan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wali;
use App\Services\AuditService;
use App\Services\NotifyService;
use App\Services\PembayaranService;
use App\Services\RaporScheduler;
use App\Services\RaporService;
use App\Services\StreakSantriService;
use App\Services\TagihanService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

class WaliDev1DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $waliUser = User::query()
            ->where('email', 'wali.dev.1@example.test')
            ->where('role', Role::Wali)
            ->firstOrFail();
        $wali = Wali::query()->where('user_id', $waliUser->id)->firstOrFail();
        $santris = Santri::query()
            ->where('wali_id', $wali->id)
            ->whereIn('nis', ['DEV-2026-001', 'DEV-2026-002'])
            ->orderBy('nis')
            ->get();

        if ($santris->count() !== 2) {
            throw new RuntimeException('Data anak Wali Dev 1 tidak lengkap untuk seeder demo.');
        }

        $bendahara = User::query()->where('username', 'siti-aminah')->firstOrFail();
        $admin = User::query()->where('username', 'dev-admin')->firstOrFail();
        $ustadz = User::query()->where('username', 'muhammad-rizki')->firstOrFail();
        $jenisTagihans = JenisTagihan::query()
            ->whereIn('nama', ['SPP', 'Daftar Ulang', 'Seragam'])
            ->get()
            ->keyBy('nama');
        $jenisKegiatans = JenisKegiatan::query()
            ->whereIn('nama', [
                'Shalat Subuh Berjamaah',
                'Tahfidz Pagi',
                'Belajar Malam',
                'Piket Asrama',
                'Pramuka',
            ])
            ->orderBy('id')
            ->get()
            ->keyBy('nama');

        if ($jenisTagihans->count() !== 3 || $jenisKegiatans->count() !== 5) {
            throw new RuntimeException('Data master demo Wali Dev 1 belum lengkap.');
        }

        $jenisTagihan = $jenisTagihans->get('SPP');
        $tagihanService = app(TagihanService::class);
        $pembayaranService = app(PembayaranService::class);
        $auditService = app(AuditService::class);
        $notifyService = app(NotifyService::class);
        $scheduler = app(RaporScheduler::class);
        $today = Carbon::now('Asia/Jakarta');
        $jadwalBerikutnya = $scheduler->jadwalBerikutnya($today);
        $periodeRapor = $scheduler->periodeUntukJadwal($jadwalBerikutnya);
        $raporSaatIniSudahTerkirimTanpaPilar = RaporMingguan::query()
            ->whereIn('santri_id', $santris->modelKeys())
            ->where('periode_selesai', $periodeRapor['periode_selesai']->toDateString())
            ->where('status', StatusRaporMingguan::Terkirim)
            ->get()
            ->contains(fn (RaporMingguan $rapor): bool => ! isset($rapor->data['skor_karakter']['pilar']));

        if ($raporSaatIniSudahTerkirimTanpaPilar) {
            $jadwalBerikutnya->addWeek();
            $periodeRapor = $scheduler->periodeUntukJadwal($jadwalBerikutnya);
        }

        $periodeMulai = $periodeRapor['periode_mulai']->copy()->startOfDay();
        $periodeSelesai = $periodeRapor['periode_selesai']->copy()->startOfDay();
        $subuh = $jenisKegiatans->get('Shalat Subuh Berjamaah');
        $subuhSystemKind = JenisKegiatan::query()->where('kode_sistem', 'subuh_berjamaah')->first();

        if ($subuhSystemKind === null) {
            $before = $subuh->only(['kode_sistem']);
            $subuh->update(['kode_sistem' => 'subuh_berjamaah']);
            $auditService->log(
                null,
                'update',
                'jenis_kegiatan',
                (int) $subuh->id,
                $before,
                $subuh->only(['kode_sistem']),
                null,
                null,
            );
        } elseif ((int) $subuhSystemKind->id !== (int) $subuh->id) {
            throw new RuntimeException('Kode kegiatan subuh berjamaah digunakan oleh jenis kegiatan lain.');
        }

        $this->seedActivityAndAttendance(
            $santris,
            $jenisKegiatans,
            $ustadz,
            $today,
            $periodeMulai,
            $periodeSelesai,
        );
        $this->seedDisciplineData($santris, $ustadz, $admin, $periodeMulai);
        $this->seedPermits($santris, $waliUser, $admin, $today, $notifyService);

        app(StreakSantriService::class)->hitungUlangBanyak($santris);

        foreach ($santris as $santri) {
            $alpa = Kehadiran::query()
                ->where('santri_id', $santri->id)
                ->where('status', StatusKehadiran::Alpa)
                ->latest('tanggal')
                ->first();

            if ($alpa !== null) {
                $notifyService->notify(
                    (int) $santri->id,
                    TipeNotifikasi::KehadiranAlpa,
                    'Kehadiran tidak tercatat',
                    "Kehadiran {$santri->nama} tidak tercatat pada kegiatan wajib.",
                    'kehadiran',
                    (int) $alpa->id,
                );
            }

            $this->seedChildActivityNotifications($santri, $notifyService);
        }

        foreach ($santris as $santri) {
            foreach ([
                ['bulan' => $today->copy()->subMonthsNoOverflow(2), 'porsi_bayar' => 1],
                ['bulan' => $today->copy()->subMonthNoOverflow(), 'porsi_bayar' => 2],
                ['bulan' => $today->copy(), 'porsi_bayar' => 0],
            ] as $sample) {
                $bulan = $sample['bulan'];
                $periode = $bulan->format('Y-m');
                $tagihan = Tagihan::query()
                    ->where('santri_id', $santri->id)
                    ->where('jenis_tagihan_id', $jenisTagihan->id)
                    ->where('periode', $periode)
                    ->first();

                if ($tagihan === null) {
                    $tagihan = $tagihanService->create([
                        'santri_id' => (int) $santri->id,
                        'jenis_tagihan_id' => (int) $jenisTagihan->id,
                        'periode' => $periode,
                        'jatuh_tempo' => $bulan->copy()->endOfMonth()->toDateString(),
                        'keterangan' => "Tagihan SPP periode {$periode}.",
                    ], (int) $bendahara->id, null, null);
                }

                if ($sample['porsi_bayar'] > 0 && $tagihan->status !== StatusTagihan::Dibatalkan) {
                    $totalTerbayar = $tagihanService->totalPembayaranNonVoid($tagihan);
                    $targetTerbayar = $sample['porsi_bayar'] === 1
                        ? (int) $tagihan->nominal
                        : intdiv((int) $tagihan->nominal, 2);
                    $sisa = TagihanService::sisaTagihan((int) $tagihan->nominal, $totalTerbayar);
                    $jumlahBayar = min($sisa, max(0, $targetTerbayar - $totalTerbayar));

                    if ($jumlahBayar > 0) {
                        $pembayaranService->create($tagihan, [
                            'tgl_bayar' => $bulan->copy()->day(15)->toDateString(),
                            'jumlah' => $jumlahBayar,
                            'metode' => MetodePembayaran::Transfer->value,
                        ], (int) $bendahara->id, null, null, null);
                    }
                }

                $notifyService->notify(
                    (int) $santri->id,
                    TipeNotifikasi::TagihanBaru,
                    'Tagihan baru',
                    "Tagihan SPP periode {$periode} untuk {$santri->nama} tersedia.",
                    'tagihan',
                    (int) $tagihan->id,
                );

                if ($tagihan->jatuh_tempo->isSameDay($today->copy()->addDays(3))) {
                    $notifyService->notify(
                        (int) $santri->id,
                        TipeNotifikasi::TagihanH3,
                        'Tagihan segera jatuh tempo',
                        "Tagihan {$tagihan->jenisTagihan->nama} akan jatuh tempo pada ".$tagihan->jatuh_tempo->format('d/m/Y').'.',
                        'tagihan',
                        (int) $tagihan->id,
                    );
                }

                if ($tagihan->jatuh_tempo->lt($today) && $tagihan->status !== StatusTagihan::Lunas) {
                    $notifyService->notify(
                        (int) $santri->id,
                        TipeNotifikasi::TagihanLewatTempo,
                        'Tagihan melewati jatuh tempo',
                        "Tagihan {$tagihan->jenisTagihan->nama} periode {$periode} belum lunas dan melewati jatuh tempo.",
                        'tagihan',
                        (int) $tagihan->id,
                    );
                }

                $pembayaran = $tagihan->pembayarans()
                    ->where('is_void', false)
                    ->latest('id')
                    ->first();

                if ($pembayaran !== null) {
                    $notifyService->notify(
                        (int) $santri->id,
                        TipeNotifikasi::PembayaranDiterima,
                        'Pembayaran diterima',
                        'Pembayaran Rp '.number_format((int) $pembayaran->jumlah, 0, ',', '.')." untuk {$santri->nama} telah dicatat.",
                        'pembayaran',
                        (int) $pembayaran->id,
                    );
                }
            }

            $this->seedAdditionalBills(
                $santri,
                $jenisTagihans,
                $tagihanService,
                $notifyService,
                $bendahara,
                $today,
            );

            foreach ($santri->uangSakuTransaksis()->orderBy('id')->get() as $transaksi) {
                $notifyService->notify(
                    (int) $santri->id,
                    TipeNotifikasi::UangSakuTransaksi,
                    'Transaksi uang saku',
                    ucfirst($transaksi->tipe->value).' Rp '.number_format((int) $transaksi->jumlah, 0, ',', '.')
                        ." untuk {$santri->nama}; saldo Rp ".number_format((int) $transaksi->saldo_setelah, 0, ',', '.').'.',
                    'uang_saku_transaksi',
                    (int) $transaksi->id,
                );
            }
        }

        app()->instance(
            SkorKarakterProvider::class,
            new class($santris->mapWithKeys(fn (Santri $santri, int $index): array => [(int) $santri->id => ['skor' => $index === 0 ? 92 : 78, 'perubahan_dari_minggu_lalu' => $index === 0 ? 3 : -2, 'pilar' => $index === 0 ? ['ibadah_harian' => 94, 'kedisiplinan' => 90, 'tahfidz' => 92, 'kehadiran' => 92] : ['ibadah_harian' => 80, 'kedisiplinan' => 76, 'tahfidz' => 78, 'kehadiran' => 78]]])->all()) implements SkorKarakterProvider
            {
                /**
                 * @param  array<int, array{
                 *     skor: int,
                 *     perubahan_dari_minggu_lalu: int,
                 *     pilar: array{ibadah_harian: int, kedisiplinan: int, tahfidz: int, kehadiran: int}
                 * }>  $skorDemo
                 */
                public function __construct(private array $skorDemo) {}

                public function untukSantri(
                    int $santriId,
                    Carbon $periodeMulai,
                    Carbon $periodeSelesai,
                ): array {
                    $skor = $this->skorDemo[$santriId] ?? null;

                    return $skor === null
                        ? ['tersedia' => false]
                        : ['tersedia' => true, ...$skor];
                }
            },
        );

        try {
            $raporService = app(RaporService::class);

            foreach ($santris as $santri) {
                $rapor = RaporMingguan::query()->firstOrCreate(
                    [
                        'santri_id' => $santri->id,
                        'periode_selesai' => $periodeRapor['periode_selesai']->toDateString(),
                    ],
                    [
                        'periode_mulai' => $periodeRapor['periode_mulai']->toDateString(),
                        'dijadwalkan_pada' => $jadwalBerikutnya->toDateTimeString(),
                        'status' => StatusRaporMingguan::Draf,
                        'versi_skema' => 1,
                        'data' => null,
                    ],
                );

                if ($rapor->status !== StatusRaporMingguan::Terkirim) {
                    $raporService->catatan(
                        $rapor,
                        "Ananda {$santri->nama} menunjukkan perkembangan yang baik. Pertahankan kedisiplinan dan semangat belajar.",
                        $ustadz,
                    );
                    $raporService->kirim($rapor->refresh(), null);
                } elseif ($rapor->notifikasi_id === null) {
                    $notifyService->notify(
                        (int) $santri->id,
                        TipeNotifikasi::RaporMingguan,
                        'Rapor mingguan santri',
                        'Rapor mingguan telah tersedia.',
                        'rapor_mingguan',
                        (int) $rapor->id,
                    );

                    $notificationId = Notifikasi::query()
                        ->where('user_id', $waliUser->id)
                        ->where('tipe', TipeNotifikasi::RaporMingguan)
                        ->where('ref_type', 'rapor_mingguan')
                        ->where('ref_id', $rapor->id)
                        ->value('id');

                    if ($notificationId !== null) {
                        $before = $rapor->only(['notifikasi_id']);
                        $rapor->update(['notifikasi_id' => $notificationId]);
                        $auditService->log(
                            null,
                            'update',
                            'rapor_mingguan',
                            (int) $rapor->id,
                            $before,
                            $rapor->only(['notifikasi_id']),
                            null,
                            null,
                        );
                    }
                }
            }
        } finally {
            app()->forgetInstance(SkorKarakterProvider::class);
        }
    }

    /**
     * @param  Collection<int, Santri>  $santris
     * @param  Collection<int, JenisKegiatan>  $jenisKegiatans
     */
    private function seedActivityAndAttendance(
        Collection $santris,
        Collection $jenisKegiatans,
        User $ustadz,
        Carbon $today,
        Carbon $periodeMulai,
        Carbon $periodeSelesai,
    ): void {
        foreach ($santris as $santriIndex => $santri) {
            foreach ($jenisKegiatans->values() as $jenisIndex => $jenisKegiatan) {
                $tanggalAktivitas = $periodeMulai->copy()->addDays($jenisIndex);
                $tanggalMinimum = $periodeMulai->copy()->subDays(7);
                while (
                    ! in_array((int) $tanggalAktivitas->dayOfWeek, $jenisKegiatan->hari ?? [], true)
                    && $tanggalAktivitas->lte($periodeSelesai)
                ) {
                    $tanggalAktivitas->addDay();
                }

                if ($tanggalAktivitas->gt($periodeSelesai)) {
                    $tanggalAktivitas = $periodeSelesai->copy();

                    while (
                        $tanggalAktivitas->gte($tanggalMinimum)
                        && ! in_array((int) $tanggalAktivitas->dayOfWeek, $jenisKegiatan->hari ?? [], true)
                    ) {
                        $tanggalAktivitas->subDay();
                    }
                }

                if (
                    $tanggalAktivitas->gte($tanggalMinimum)
                    && $tanggalAktivitas->lte($periodeSelesai)
                    && in_array((int) $tanggalAktivitas->dayOfWeek, $jenisKegiatan->hari ?? [], true)
                ) {
                    $ringkasan = "Catatan demo {$jenisKegiatan->nama} untuk {$santri->nama}.";
                    $activity = Aktivitas::query()
                        ->where('santri_id', $santri->id)
                        ->where('jenis_kegiatan_id', $jenisKegiatan->id)
                        ->where('ringkasan', $ringkasan)
                        ->first();
                    $attributes = [
                        'tanggal' => $tanggalAktivitas->toDateString(),
                        'detail' => $jenisKegiatan->nama === 'Tahfidz Pagi'
                            ? ['surah' => 2, 'ayat_awal' => 10, 'ayat_akhir' => 15, 'nilai' => 90]
                            : null,
                        'dicatat_oleh' => $ustadz->id,
                    ];

                    if ($activity === null) {
                        Aktivitas::query()->create([
                            'santri_id' => $santri->id,
                            'jenis_kegiatan_id' => $jenisKegiatan->id,
                            'ringkasan' => $ringkasan,
                            ...$attributes,
                        ]);
                    } elseif ($activity->tanggal->toDateString() !== $tanggalAktivitas->toDateString()) {
                        $activity->update($attributes);
                    }
                }
            }
        }

        $ranges = [
            [$periodeMulai, $periodeSelesai],
            [$today->copy()->subDays(6)->startOfDay(), $today->copy()->startOfDay()],
        ];

        foreach ($santris as $santriIndex => $santri) {
            foreach ($ranges as [$start, $end]) {
                for ($tanggal = $start->copy(); $tanggal->lte($end); $tanggal->addDay()) {
                    foreach ($jenisKegiatans->values() as $jenisIndex => $jenisKegiatan) {
                        if (! in_array((int) $tanggal->dayOfWeek, $jenisKegiatan->hari ?? [], true)) {
                            continue;
                        }

                        $status = $this->attendanceStatus($santriIndex, $jenisIndex, $jenisKegiatan, $tanggal);
                        Kehadiran::query()->updateOrCreate(
                            [
                                'santri_id' => $santri->id,
                                'jenis_kegiatan_id' => $jenisKegiatan->id,
                                'tanggal' => $tanggal->copy()->startOfDay(),
                            ],
                            [
                                'status' => $status,
                                'menit_terlambat' => $status === StatusKehadiran::Terlambat ? 7 : 0,
                                'catatan' => 'Data kehadiran demo Wali Dev 1.',
                                'dicatat_oleh' => $ustadz->id,
                            ],
                        );
                    }
                }
            }
        }
    }

    private function attendanceStatus(
        int $santriIndex,
        int $jenisIndex,
        JenisKegiatan $jenisKegiatan,
        Carbon $tanggal,
    ): StatusKehadiran {
        if ($jenisKegiatan->kode_sistem === 'subuh_berjamaah') {
            if ($santriIndex === 0) {
                return $tanggal->dayOfWeek === 2 ? StatusKehadiran::Terlambat : StatusKehadiran::Hadir;
            }

            return match ($tanggal->dayOfWeek) {
                2 => StatusKehadiran::Alpa,
                4 => StatusKehadiran::Sakit,
                6 => StatusKehadiran::Terlambat,
                default => StatusKehadiran::Hadir,
            };
        }

        $statuses = [
            StatusKehadiran::Hadir,
            StatusKehadiran::Terlambat,
            StatusKehadiran::Izin,
            StatusKehadiran::Sakit,
            StatusKehadiran::Alpa,
        ];

        return $statuses[($tanggal->dayOfWeek + $jenisIndex + $santriIndex) % count($statuses)];
    }

    /**
     * @param  Collection<int, Santri>  $santris
     */
    private function seedDisciplineData(
        Collection $santris,
        User $ustadz,
        User $admin,
        Carbon $periodeMulai,
    ): void {
        $jenisPelanggaran = JenisPelanggaran::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        foreach ($santris as $santri) {
            $tanggal = $periodeMulai->copy()->addDays(3)->toDateString();
            $deskripsi = "Catatan demo rapor mingguan {$santri->nis}.";
            $pelanggaran = Pelanggaran::query()
                ->where('santri_id', $santri->id)
                ->where('deskripsi', $deskripsi)
                ->first();

            if ($pelanggaran === null) {
                $pelanggaran = Pelanggaran::query()->create([
                    'santri_id' => $santri->id,
                    'jenis_pelanggaran_id' => $jenisPelanggaran->id,
                    'tanggal' => $tanggal,
                    'deskripsi' => $deskripsi,
                    'poin' => $jenisPelanggaran->poin,
                    'dicatat_oleh' => $ustadz->id,
                ]);
            } elseif ($pelanggaran->tanggal->toDateString() !== $tanggal) {
                $pelanggaran->update(['tanggal' => $tanggal]);
            }

            $catatan = "Catatan pembinaan demo {$santri->nis}.";
            $pembinaan = Pembinaan::query()
                ->where('santri_id', $santri->id)
                ->where('catatan', $catatan)
                ->first();

            if ($pembinaan === null) {
                Pembinaan::query()->create([
                    'santri_id' => $santri->id,
                    'pelanggaran_id' => $pelanggaran->id,
                    'jenis' => JenisPembinaan::Konseling,
                    'tanggal' => $periodeMulai->copy()->addDays(4)->toDateString(),
                    'catatan' => $catatan,
                    'petugas_id' => $admin->id,
                    'status' => StatusPembinaan::Direncanakan,
                ]);
            } else {
                $pembinaan->update([
                    'pelanggaran_id' => $pelanggaran->id,
                    'tanggal' => $periodeMulai->copy()->addDays(4)->toDateString(),
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Santri>  $santris
     */
    private function seedPermits(
        Collection $santris,
        User $waliUser,
        User $admin,
        Carbon $today,
        NotifyService $notifyService,
    ): void {
        foreach ($santris as $index => $santri) {
            $rejectedStart = $today->copy()->subDays(14);
            $this->createPermitIfMissing(
                $santri,
                $waliUser,
                $admin,
                "Contoh permohonan ditolak {$santri->nis}.",
                StatusPerizinan::Ditolak,
                $rejectedStart,
                $rejectedStart->copy()->addDay(),
            );

            $returnStart = $today->copy()->subDays(7);
            $late = $index === 1;
            $this->createPermitIfMissing(
                $santri,
                $waliUser,
                $admin,
                "Contoh izin kembali {$santri->nis}.",
                $late ? StatusPerizinan::TerlambatKembali : StatusPerizinan::Kembali,
                $returnStart,
                $returnStart->copy()->addDay(),
                $returnStart,
                $returnStart->copy()->addDays($late ? 2 : 1),
            );

            if ($index === 0) {
                $cancelStart = $today->copy()->subDays(10);
                $this->createPermitIfMissing(
                    $santri,
                    $waliUser,
                    $admin,
                    "Contoh permohonan dibatalkan {$santri->nis}.",
                    StatusPerizinan::Dibatalkan,
                    $cancelStart,
                    $cancelStart->copy()->addDay(),
                );
            }

            foreach ($santri->perizinan()->get() as $perizinan) {
                foreach ($this->permitNotificationTypes($perizinan) as $tipe) {
                    $notifyService->notify(
                        (int) $santri->id,
                        $tipe,
                        'Informasi perizinan santri',
                        "Terdapat pembaruan status perizinan untuk {$santri->nama}.",
                        'perizinan',
                        (int) $perizinan->id,
                    );
                }
            }
        }
    }

    private function createPermitIfMissing(
        Santri $santri,
        User $waliUser,
        User $admin,
        string $reason,
        StatusPerizinan $status,
        Carbon $start,
        Carbon $plannedReturn,
        ?Carbon $departure = null,
        ?Carbon $actualReturn = null,
    ): void {
        if (Perizinan::query()->where('santri_id', $santri->id)->where('alasan', $reason)->exists()) {
            return;
        }

        $isRejected = $status === StatusPerizinan::Ditolak;
        $isCancelled = $status === StatusPerizinan::Dibatalkan;
        $isApproved = in_array($status, [
            StatusPerizinan::Disetujui,
            StatusPerizinan::SedangIzin,
            StatusPerizinan::Kembali,
            StatusPerizinan::TerlambatKembali,
        ], true);
        $realization = match ($status) {
            StatusPerizinan::Kembali => RealisasiPerizinan::Kembali,
            StatusPerizinan::TerlambatKembali => RealisasiPerizinan::TerlambatKembali,
            default => null,
        };
        $decisionAt = $status === StatusPerizinan::Menunggu ? null : $start->copy()->subDay();

        Perizinan::query()->create([
            'santri_id' => $santri->id,
            'jenis' => $santri->jenis_kelamin === JenisKelamin::LakiLaki ? JenisPerizinan::Pulang : JenisPerizinan::Keluar,
            'alasan' => $reason,
            'tgl_mulai' => $start->toDateString(),
            'tgl_rencana_kembali' => $plannedReturn->toDateString(),
            'mulai_pada' => $start->copy()->startOfDay(),
            'selesai_pada' => $plannedReturn->copy()->endOfDay(),
            'tgl_berangkat_aktual' => $departure?->copy()->startOfDay(),
            'tgl_kembali_aktual' => $actualReturn?->copy()->startOfDay(),
            'status' => $status,
            'realisasi' => $realization,
            'diajukan_oleh' => $waliUser->id,
            'disetujui_oleh' => $isApproved ? $admin->id : null,
            'diputuskan_oleh' => $isRejected || $isApproved ? $admin->id : null,
            'diputuskan_pada' => $isRejected || $isApproved ? $decisionAt : null,
            'catatan_keputusan' => $isRejected ? 'Permohonan belum dapat disetujui.' : null,
            'dibatalkan_oleh' => $isCancelled ? $waliUser->id : null,
            'dibatalkan_pada' => $isCancelled ? $decisionAt : null,
            'alasan_pembatalan' => $isCancelled ? 'Rencana keluarga berubah.' : null,
        ]);
    }

    /**
     * @return list<TipeNotifikasi>
     */
    private function permitNotificationTypes(Perizinan $perizinan): array
    {
        return match ($perizinan->status) {
            StatusPerizinan::Menunggu, StatusPerizinan::Diajukan => [TipeNotifikasi::PerizinanDiajukan],
            StatusPerizinan::Disetujui => [TipeNotifikasi::PerizinanDisetujui],
            StatusPerizinan::Ditolak => [TipeNotifikasi::PerizinanDitolak],
            StatusPerizinan::Dibatalkan => [TipeNotifikasi::PerizinanDibatalkan],
            StatusPerizinan::SedangIzin => [
                TipeNotifikasi::PerizinanDisetujui,
                TipeNotifikasi::PerizinanBerangkat,
            ],
            StatusPerizinan::Kembali => [
                TipeNotifikasi::PerizinanDisetujui,
                TipeNotifikasi::PerizinanBerangkat,
                TipeNotifikasi::PerizinanKembali,
            ],
            StatusPerizinan::TerlambatKembali => [
                TipeNotifikasi::PerizinanDisetujui,
                TipeNotifikasi::PerizinanBerangkat,
                TipeNotifikasi::PerizinanTerlambatKembali,
            ],
        };
    }

    /**
     * @param  Collection<int, Santri>  $santris
     */
    private function seedChildActivityNotifications(
        Santri $santri,
        NotifyService $notifyService,
    ): void {
        $pelanggaran = $santri->pelanggarans()->latest('tanggal')->latest('id')->first();

        if ($pelanggaran !== null) {
            $notifyService->notify(
                (int) $santri->id,
                TipeNotifikasi::PelanggaranBaru,
                'Pelanggaran baru',
                'Catatan kedisiplinan baru tersedia untuk '.$santri->nama.'.',
                'pelanggaran',
                (int) $pelanggaran->id,
            );
        }

        $pembinaan = $santri->pembinaans()->latest('tanggal')->latest('id')->first();

        if ($pembinaan !== null) {
            $notifyService->notify(
                (int) $santri->id,
                TipeNotifikasi::PembinaanBaru,
                'Pembinaan baru',
                'Tindak lanjut pembinaan tercatat untuk '.$santri->nama.'.',
                'pembinaan',
                (int) $pembinaan->id,
            );
        }
    }

    /**
     * @param  Collection<string, JenisTagihan>  $jenisTagihans
     */
    private function seedAdditionalBills(
        Santri $santri,
        Collection $jenisTagihans,
        TagihanService $tagihanService,
        NotifyService $notifyService,
        User $bendahara,
        Carbon $today,
    ): void {
        foreach ([
            [
                'jenis' => 'Seragam',
                'keterangan' => "Tagihan demo menjelang jatuh tempo {$santri->nis}.",
                'due' => $today->copy()->addDays(3),
                'notification' => TipeNotifikasi::TagihanH3,
            ],
            [
                'jenis' => 'Daftar Ulang',
                'keterangan' => "Tagihan demo lewat tempo {$santri->nis}.",
                'due' => $today->copy()->subDays(30),
                'notification' => TipeNotifikasi::TagihanLewatTempo,
            ],
        ] as $sample) {
            $jenisTagihan = $jenisTagihans->get($sample['jenis']);
            $tagihan = Tagihan::query()
                ->where('santri_id', $santri->id)
                ->where('jenis_tagihan_id', $jenisTagihan->id)
                ->where('keterangan', $sample['keterangan'])
                ->first();

            if ($tagihan === null) {
                $tagihan = $tagihanService->create([
                    'santri_id' => (int) $santri->id,
                    'jenis_tagihan_id' => (int) $jenisTagihan->id,
                    'jatuh_tempo' => $sample['due']->toDateString(),
                    'keterangan' => $sample['keterangan'],
                ], (int) $bendahara->id, null, null);
            } elseif ($tagihan->jatuh_tempo->toDateString() !== $sample['due']->toDateString()) {
                $tagihan = $tagihanService->update(
                    $tagihan,
                    ['jatuh_tempo' => $sample['due']->toDateString()],
                    (int) $bendahara->id,
                    null,
                    null,
                );
            }

            $notifyService->notify(
                (int) $santri->id,
                $sample['notification'],
                $sample['notification'] === TipeNotifikasi::TagihanH3
                    ? 'Tagihan segera jatuh tempo'
                    : 'Tagihan melewati jatuh tempo',
                "Tagihan {$jenisTagihan->nama} untuk {$santri->nama} jatuh tempo pada "
                    .$tagihan->jatuh_tempo->format('d/m/Y').'.',
                'tagihan',
                (int) $tagihan->id,
            );
        }
    }
}
