<?php

use App\Enums\KategoriKegiatan;
use App\Enums\KategoriPelanggaran;
use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Enums\TipeUangSaku;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Pelanggaran;
use App\Models\Pembayaran;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Models\Ustadz;
use App\Services\JenisKegiatanService;
use App\Services\KehadiranService;
use App\Services\NotifikasiService;
use App\Services\PelanggaranService;
use App\Services\PembayaranService;
use App\Services\PerizinanService;
use App\Services\SantriService;
use App\Services\TagihanService;
use App\Services\UangSakuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

it('counts only active santri and respects ustadz scope', function () {
    $ustadzUser = User::factory()->create(['role' => Role::Ustadz]);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelasA = Kelas::factory()->create();
    $kelasB = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelasA);

    Santri::factory()->for($kelasA)->create(['status' => StatusSantri::Aktif]);
    Santri::factory()->for($kelasA)->create(['status' => StatusSantri::Lulus]);
    Santri::factory()->for($kelasB)->create(['status' => StatusSantri::Aktif]);
    Santri::factory()->for($kelasB)->create(['status' => StatusSantri::Keluar]);

    $service = app(SantriService::class);

    expect($service->hitungSantriAktif())->toBe(2)
        ->and($service->hitungSantriAktif($ustadzUser))->toBe(1);
});

it('filters active jenis kegiatan matching Carbon dayOfWeek in PHP', function () {
    // 2026-12-03 is Thursday (dayOfWeek = 4)
    $thursday = Carbon::create(2026, 12, 3, 9, 0, 0, 'Asia/Jakarta');

    $match = JenisKegiatan::factory()->create([
        'nama' => 'Tahfidz Pagi',
        'kategori' => KategoriKegiatan::Tahfidz,
        'hari' => [1, 4],
        'jam_mulai' => '05:00:00',
        'is_active' => true,
    ]);
    JenisKegiatan::factory()->create([
        'nama' => 'Nonaktif Kamis',
        'hari' => [4],
        'is_active' => false,
    ]);
    JenisKegiatan::factory()->create([
        'nama' => 'Kajian Jumat',
        'hari' => [5],
        'is_active' => true,
    ]);

    $result = app(JenisKegiatanService::class)->kegiatanHariIni($thursday);

    expect($result)->toHaveCount(1)
        ->and($result->first()->id)->toBe($match->id);
});

it('computes attendance percentage trend, missing attendance, and repeated alpa in KehadiranService', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta'));
    $today = Carbon::now('Asia/Jakarta');

    $ustadzUser = User::factory()->create(['role' => Role::Ustadz]);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelas);

    $santriA = Santri::factory()->for($kelas)->create(['nama' => 'Ahmad', 'status' => StatusSantri::Aktif]);
    $santriB = Santri::factory()->for($kelas)->create(['nama' => 'Budi', 'status' => StatusSantri::Aktif]);
    $santriLulus = Santri::factory()->for($kelas)->create(['nama' => 'Alumni', 'status' => StatusSantri::Lulus]);

    $kegiatan1 = JenisKegiatan::factory()->create(['hari' => [4], 'is_active' => true]); // Thursday 2026-12-10
    $kegiatan2 = JenisKegiatan::factory()->create(['hari' => [4], 'is_active' => true]);

    Kehadiran::factory()->for($santriA)->for($kegiatan1)->create([
        'tanggal' => $today->toDateString(),
        'status' => StatusKehadiran::Hadir,
    ]);
    Kehadiran::factory()->for($santriB)->for($kegiatan1)->create([
        'tanggal' => $today->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);
    // Lulus santri should be ignored in percentages
    Kehadiran::factory()->for($santriLulus)->for($kegiatan1)->create([
        'tanggal' => $today->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);

    // 3 alpa in last 14 days for santriB (including today's alpa)
    Kehadiran::factory()->for($santriB)->for($kegiatan2)->create([
        'tanggal' => $today->copy()->subDays(1)->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);
    Kehadiran::factory()->for($santriB)->for($kegiatan1)->create([
        'tanggal' => $today->copy()->subDays(13)->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);
    // Outside 14-day window (subDays(14)) for santriA -> only 2 inside window if we add 2
    Kehadiran::factory()->for($santriA)->for($kegiatan2)->create([
        'tanggal' => $today->copy()->subDays(2)->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);
    Kehadiran::factory()->for($santriA)->for($kegiatan1)->create([
        'tanggal' => $today->copy()->subDays(14)->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);

    $service = app(KehadiranService::class);
    $todayPercent = $service->persenHadirRentang($today, $today);
    $trend = $service->trenKehadiranHarian($today->copy()->subDays(29), $today);
    $missing = $service->kehadiranBelumDiisi($ustadzUser, $today, collect([$kegiatan1, $kegiatan2]));
    $repeatedAlpa = $service->santriAlpaBerulang($ustadzUser, $today, 3, 14, 5);

    expect($todayPercent)->toBe(50.0)
        ->and($trend)->toHaveCount(30)
        ->and($trend[29])->toBe(['tanggal' => '2026-12-10', 'persen_hadir' => 50.0])
        ->and($trend[0]['persen_hadir'])->toBeNull()
        ->and($missing)->toBe([
            [
                'jenis_kegiatan_id' => $kegiatan1->id,
                'nama' => $kegiatan1->nama,
                'total_santri' => 2,
                'sudah_diisi' => 2,
                'belum_diisi' => 0,
            ],
            [
                'jenis_kegiatan_id' => $kegiatan2->id,
                'nama' => $kegiatan2->nama,
                'total_santri' => 2,
                'sudah_diisi' => 0,
                'belum_diisi' => 2,
            ],
        ])
        ->and($repeatedAlpa)->toBe([
            [
                'id' => $santriB->id,
                'nama' => 'Budi',
                'jumlah_alpa' => 3,
            ],
        ]);
});

it('aggregates perizinan dashboard counts excluding non-active santri', function () {
    $today = Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta');
    $aktif = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $lulus = Santri::factory()->create(['status' => StatusSantri::Lulus]);

    Perizinan::factory()->for($aktif)->create(['status' => StatusPerizinan::Diajukan]);
    Perizinan::factory()->for($aktif)->create([
        'status' => StatusPerizinan::Disetujui,
        'tgl_mulai' => '2026-12-11',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);
    Perizinan::factory()->for($aktif)->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-08',
        'tgl_rencana_kembali' => '2026-12-09',
    ]);
    // Due today -> not overdue yet
    Perizinan::factory()->for($aktif)->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-09',
        'tgl_rencana_kembali' => '2026-12-10',
    ]);
    // Lulus santri ignored
    Perizinan::factory()->for($lulus)->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-01',
        'tgl_rencana_kembali' => '2026-12-05',
    ]);

    $summary = app(PerizinanService::class)->ringkasanDashboard($today);

    expect($summary)->toBe([
        'menunggu_persetujuan' => 1,
        'izin_aktif' => 3,
        'terlambat_kembali' => 1,
    ]);
});

it('aggregates pelanggaran by category and recent list without non-active santri', function () {
    $dari = Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta');
    $sampai = Carbon::create(2026, 12, 31, 23, 59, 59, 'Asia/Jakarta');

    $aktif = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $keluar = Santri::factory()->create(['status' => StatusSantri::Keluar]);

    $ringan = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 5]);
    $berat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 50]);

    Pelanggaran::factory()->for($aktif)->for($ringan, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-05',
        'poin' => 5,
    ]);
    Pelanggaran::factory()->for($aktif)->for($berat, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-06',
        'poin' => 50,
    ]);
    // Previous month & inactive santri excluded
    Pelanggaran::factory()->for($aktif)->for($ringan, 'jenisPelanggaran')->create([
        'tanggal' => '2026-11-30',
        'poin' => 5,
    ]);
    Pelanggaran::factory()->for($keluar)->for($berat, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-06',
        'poin' => 50,
    ]);

    $service = app(PelanggaranService::class);

    expect($service->rekapKategoriPeriode($dari, $sampai))->toBe([
        ['label' => 'ringan', 'nilai' => 1],
        ['label' => 'sedang', 'nilai' => 0],
        ['label' => 'berat', 'nilai' => 1],
    ])
        ->and($service->terbaru(5))->toHaveCount(3);
});

it('aggregates tagihan tunggakan, due within 7 days, monthly payments, and total active uang saku', function () {
    $today = Carbon::create(2026, 12, 10, 9, 0, 0, 'Asia/Jakarta');
    $aktif1 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $aktif2 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $lulus = Santri::factory()->create(['status' => StatusSantri::Lulus]);
    $jenis = JenisTagihan::factory()->create();

    // Overdue partial tagihan for aktif1: nominal 1000, paid 300 (non-void) + 200 (void) -> sisa 700
    $overdue = Tagihan::factory()->for($aktif1)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 1000,
        'jatuh_tempo' => '2026-12-09',
        'status' => StatusTagihan::Sebagian,
    ]);
    Pembayaran::factory()->for($overdue)->create(['jumlah' => 300, 'tgl_bayar' => '2026-12-10', 'is_void' => false]);
    Pembayaran::factory()->for($overdue)->create(['jumlah' => 200, 'tgl_bayar' => '2026-12-10', 'is_void' => true]);

    // Due exactly day 7 (2026-12-17) -> included in jatuh tempo
    Tagihan::factory()->for($aktif2)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 500,
        'jatuh_tempo' => '2026-12-17',
        'status' => StatusTagihan::Belum,
    ]);
    // Due day 8 (2026-12-18) -> excluded
    Tagihan::factory()->for($aktif2)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 900,
        'jatuh_tempo' => '2026-12-18',
        'status' => StatusTagihan::Belum,
    ]);
    // Cancelled & lulus excluded
    Tagihan::factory()->for($aktif1)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 400,
        'jatuh_tempo' => '2026-12-01',
        'status' => StatusTagihan::Dibatalkan,
    ]);
    Tagihan::factory()->for($lulus)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 600,
        'jatuh_tempo' => '2026-12-01',
        'status' => StatusTagihan::Belum,
    ]);

    // Uang saku: aktif1 +1000 -200 (void 500 ignored), aktif2 +300, lulus +5000 (ignored) -> 1100
    UangSakuTransaksi::factory()->for($aktif1)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 1000, 'is_void' => false]);
    UangSakuTransaksi::factory()->for($aktif1)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 200, 'is_void' => false]);
    UangSakuTransaksi::factory()->for($aktif1)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 500, 'is_void' => true]);
    UangSakuTransaksi::factory()->for($aktif2)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 300, 'is_void' => false]);
    UangSakuTransaksi::factory()->for($lulus)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 5000, 'is_void' => false]);

    $tagihanService = app(TagihanService::class);
    $pembayaranService = app(PembayaranService::class);
    $uangSakuService = app(UangSakuService::class);

    expect($tagihanService->ringkasanTunggakan($today))->toBe([
        'total_tunggakan' => 700,
        'jumlah_santri_menunggak' => 1,
    ])
        ->and($tagihanService->ringkasanJatuhTempo($today, 7))->toBe([
            'jumlah' => 1,
            'total_sisa' => 500,
        ])
        ->and($pembayaranService->totalPenerimaanPeriode($today, $today))->toBe(300)
        ->and($pembayaranService->penerimaanPerBulan($today, 6))->toHaveCount(6)
        ->and($pembayaranService->penerimaanPerBulan($today, 6)[5])->toBe(['bulan' => '2026-12', 'total' => 300])
        ->and($uangSakuService->totalSaldoSantriAktif())->toBe(1100);
});

it('fetches latest notifications for a wali user', function () {
    $waliUser = User::factory()->create(['role' => Role::Wali]);
    $otherWali = User::factory()->create(['role' => Role::Wali]);

    foreach (range(1, 4) as $i) {
        Notifikasi::factory()->for($waliUser)->create([
            'tipe' => TipeNotifikasi::TagihanBaru,
            'judul' => "Notif {$i}",
            'ref_type' => 'tagihan',
            'ref_id' => $i,
        ]);
    }
    Notifikasi::factory()->for($otherWali)->create([
        'tipe' => TipeNotifikasi::TagihanBaru,
        'judul' => 'Other Wali',
        'ref_type' => 'tagihan',
        'ref_id' => 99,
    ]);

    $latest = app(NotifikasiService::class)->terbaruUntukUser($waliUser, 3);

    expect($latest)->toHaveCount(3)
        ->and($latest->pluck('judul')->all())->toBe(['Notif 4', 'Notif 3', 'Notif 2']);
});
