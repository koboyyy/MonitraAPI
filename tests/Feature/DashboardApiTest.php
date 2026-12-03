<?php

use App\Enums\KategoriKegiatan;
use App\Enums\KategoriPelanggaran;
use App\Enums\MetodePembayaran;
use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Enums\StatusPembinaan;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Enums\TipeUangSaku;
use App\Models\AmbangPoin;
use App\Models\Asrama;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Pelanggaran;
use App\Models\Pembayaran;
use App\Models\Pembinaan;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\KehadiranService;
use App\Services\PembayaranService;
use App\Services\PerizinanService;
use App\Services\PoinService;
use App\Services\TagihanService;
use App\Services\UangSakuService;
use Database\Seeders\PerfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

function fr10User(Role $role, array $attributes = []): User
{
    return User::factory()->create([
        'role' => $role,
        'is_active' => true,
        'must_change_password' => false,
        ...$attributes,
    ]);
}

function fr10Token(User $user): string
{
    return $user->createToken('fr10-dashboard-test', ['access'])->plainTextToken;
}

it('AC-10.1 returns exact authorized card and chart keys per role and rejects wali with 403', function (
    Role $role,
    array $expectedCardKeys,
    array $expectedChartKeys,
) {
    Carbon::setTestNow(Carbon::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));

    $user = fr10User($role);
    if ($role === Role::Ustadz) {
        Ustadz::factory()->for($user)->create();
    }

    $response = $this->withToken(fr10Token($user))
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', $role->value)
        ->assertJsonPath('data.periode.hari_ini', '2026-12-03')
        ->assertJsonPath('data.periode.bulan_ini_dari', '2026-12-01')
        ->assertJsonPath('data.periode.bulan_ini_sampai', '2026-12-31');

    $data = $response->json('data');
    expect(array_keys($data))->toEqualCanonicalizing(['role', 'periode', 'kartu', 'grafik', 'diperbarui_pada'])
        ->and(array_keys($data['kartu']))->toEqualCanonicalizing($expectedCardKeys)
        ->and(array_keys($data['grafik']))->toEqualCanonicalizing($expectedChartKeys);
})->with([
    'admin' => [
        Role::Admin,
        [
            'santri_aktif',
            'persen_hadir_hari_ini',
            'pelanggaran_bulan_ini',
            'izin_aktif',
            'izin_terlambat_kembali',
            'total_tunggakan',
            'jumlah_santri_menunggak',
            'penerimaan_bulan_ini',
            'perlu_pembinaan',
        ],
        ['tren_kehadiran_30_hari', 'penerimaan_6_bulan', 'pelanggaran_per_kategori'],
    ],
    'pimpinan' => [
        Role::Pimpinan,
        [
            'santri_aktif',
            'persen_hadir_hari_ini',
            'pelanggaran_bulan_ini',
            'izin_aktif',
            'izin_terlambat_kembali',
            'total_tunggakan',
            'jumlah_santri_menunggak',
            'penerimaan_bulan_ini',
            'perlu_pembinaan',
        ],
        ['tren_kehadiran_30_hari', 'penerimaan_6_bulan', 'pelanggaran_per_kategori'],
    ],
    'kepala_pengasuhan' => [
        Role::KepalaPengasuhan,
        [
            'izin_menunggu_persetujuan',
            'izin_aktif',
            'izin_terlambat_kembali',
            'perlu_pembinaan',
            'pelanggaran_terbaru',
            'perlu_pembinaan_teratas',
        ],
        ['tren_kehadiran_30_hari', 'pelanggaran_per_kategori'],
    ],
    'bendahara' => [
        Role::Bendahara,
        [
            'tagihan_jatuh_tempo_7_hari',
            'total_tunggakan',
            'jumlah_santri_menunggak',
            'penerimaan_hari_ini',
            'penerimaan_bulan_ini',
            'total_saldo_uang_saku',
        ],
        ['penerimaan_6_bulan'],
    ],
    'ustadz' => [
        Role::Ustadz,
        [
            'kegiatan_hari_ini',
            'kehadiran_belum_diisi',
            'santri_alpa_berulang',
        ],
        ['tren_kehadiran_30_hari', 'pelanggaran_per_kategori'],
    ],
]);

it('AC-10.1 forbids wali from accessing staff dashboard and rejects unauthenticated requests', function () {
    $this->getJson('/api/v1/dashboard')->assertStatus(401);

    $waliUser = fr10User(Role::Wali);
    $this->withToken(fr10Token($waliUser))
        ->getJson('/api/v1/dashboard')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('AC-10.2 matches direct origin service results for pimpinan and bendahara', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 14, 0, 0, 'Asia/Jakarta'));
    $today = Carbon::now('Asia/Jakarta');
    $monthStart = $today->copy()->startOfMonth();
    $monthEnd = $today->copy()->endOfMonth();

    $pimpinan = fr10User(Role::Pimpinan);
    $bendahara = fr10User(Role::Bendahara);

    $santri1 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $santri2 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $santriKeluar = Santri::factory()->create(['status' => StatusSantri::Keluar]);

    $kegiatan = JenisKegiatan::factory()->create(['hari' => [4], 'is_active' => true]);
    Kehadiran::factory()->for($santri1)->for($kegiatan)->create([
        'tanggal' => $today->toDateString(),
        'status' => StatusKehadiran::Hadir,
    ]);
    Kehadiran::factory()->for($santri2)->for($kegiatan)->create([
        'tanggal' => $today->toDateString(),
        'status' => StatusKehadiran::Alpa,
    ]);

    AmbangPoin::factory()->create(['poin_min' => 20, 'tindakan_disarankan' => 'Konseling', 'urutan' => 1]);
    $jenisRingan = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 10]);
    $jenisBerat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 25]);
    Pelanggaran::factory()->for($santri1)->for($jenisBerat, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-05',
        'poin' => 25,
    ]);
    Pelanggaran::factory()->for($santri2)->for($jenisRingan, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-08',
        'poin' => 10,
    ]);

    Perizinan::factory()->for($santri1)->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-07',
        'tgl_rencana_kembali' => '2026-12-09',
    ]);
    Perizinan::factory()->for($santri2)->create([
        'status' => StatusPerizinan::Disetujui,
        'tgl_mulai' => '2026-12-11',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);

    $jenisTagihan = JenisTagihan::factory()->create();
    $t1 = Tagihan::factory()->for($santri1)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 500000,
        'jatuh_tempo' => '2026-12-05',
        'status' => StatusTagihan::Sebagian,
    ]);
    Pembayaran::factory()->for($t1)->create([
        'jumlah' => 200000,
        'tgl_bayar' => '2026-12-10',
        'metode' => MetodePembayaran::Tunai,
        'is_void' => false,
    ]);
    $t2 = Tagihan::factory()->for($santri2)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 300000,
        'jatuh_tempo' => '2026-12-15',
        'status' => StatusTagihan::Belum,
    ]);
    // Void and inactive excluded
    Pembayaran::factory()->for($t2)->create([
        'jumlah' => 100000,
        'tgl_bayar' => '2026-12-10',
        'is_void' => true,
    ]);
    Tagihan::factory()->for($santriKeluar)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 999999,
        'jatuh_tempo' => '2026-12-01',
        'status' => StatusTagihan::Belum,
    ]);

    UangSakuTransaksi::factory()->for($santri1)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 150000, 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri1)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 50000, 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri2)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 75000, 'is_void' => false]);

    $pimpinanResp = $this->withToken(fr10Token($pimpinan))->getJson('/api/v1/dashboard')->assertOk();
    Auth::forgetGuards();
    $bendaharaResp = $this->withToken(fr10Token($bendahara))->getJson('/api/v1/dashboard')->assertOk();

    $expectedPersenHariIni = app(KehadiranService::class)->persenHadirRentang($today, $today);
    $expectedPerluPembinaan = count(app(PoinService::class)->daftarPerluPembinaan($pimpinan));
    $expectedIzin = app(PerizinanService::class)->ringkasanDashboard($today);
    $expectedTunggakan = app(TagihanService::class)->ringkasanTunggakan($today);
    $expectedJatuhTempo = app(TagihanService::class)->ringkasanJatuhTempo($today, 7);
    $expectedPenerimaanHariIni = app(PembayaranService::class)->totalPenerimaanPeriode($today, $today);
    $expectedPenerimaanBulanIni = app(PembayaranService::class)->totalPenerimaanPeriode($monthStart, $monthEnd);
    $expectedSaldoTotal = app(UangSakuService::class)->hitungSaldo($santri1->id)
        + app(UangSakuService::class)->hitungSaldo($santri2->id);

    $pimpinanResp->assertJsonPath('data.kartu.santri_aktif', 2)
        ->assertJsonPath('data.kartu.pelanggaran_bulan_ini', 2)
        ->assertJsonPath('data.kartu.izin_aktif', $expectedIzin['izin_aktif'])
        ->assertJsonPath('data.kartu.izin_terlambat_kembali', $expectedIzin['terlambat_kembali'])
        ->assertJsonPath('data.kartu.total_tunggakan', $expectedTunggakan['total_tunggakan'])
        ->assertJsonPath('data.kartu.jumlah_santri_menunggak', $expectedTunggakan['jumlah_santri_menunggak'])
        ->assertJsonPath('data.kartu.penerimaan_bulan_ini', $expectedPenerimaanBulanIni)
        ->assertJsonPath('data.kartu.perlu_pembinaan', $expectedPerluPembinaan);

    expect((float) $pimpinanResp->json('data.kartu.persen_hadir_hari_ini'))->toBe($expectedPersenHariIni);

    $bendaharaResp->assertJsonPath('data.kartu.tagihan_jatuh_tempo_7_hari', $expectedJatuhTempo)
        ->assertJsonPath('data.kartu.total_tunggakan', $expectedTunggakan['total_tunggakan'])
        ->assertJsonPath('data.kartu.jumlah_santri_menunggak', $expectedTunggakan['jumlah_santri_menunggak'])
        ->assertJsonPath('data.kartu.penerimaan_hari_ini', $expectedPenerimaanHariIni)
        ->assertJsonPath('data.kartu.penerimaan_bulan_ini', $expectedPenerimaanBulanIni)
        ->assertJsonPath('data.kartu.total_saldo_uang_saku', $expectedSaldoTotal);
});

it('AC-10.3 keeps query count constant and <= 25 across 10 vs 100 santri for every role', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $seedDataset = function (int $santriCount): array {
        $kelas = Kelas::factory()->create();
        $asrama = Asrama::factory()->create();
        $ustadzUser = fr10User(Role::Ustadz);
        $ustadz = Ustadz::factory()->for($ustadzUser)->create();
        $ustadz->kelas()->attach($kelas);

        $kegiatan = JenisKegiatan::factory()->create(['hari' => [4], 'is_active' => true]);
        $jenisPelanggaran = JenisPelanggaran::factory()->create(['poin' => 25]);
        $jenisTagihan = JenisTagihan::factory()->create();
        AmbangPoin::query()->firstOrCreate(
            ['poin_min' => 20],
            ['tindakan_disarankan' => 'Pemanggilan Wali', 'urutan' => 1],
        );

        $santris = Santri::factory()->count($santriCount)->for($kelas)->for($asrama)->create(['status' => StatusSantri::Aktif]);

        foreach ($santris as $santri) {
            Kehadiran::factory()->for($santri)->for($kegiatan)->create([
                'tanggal' => '2026-12-10',
                'status' => StatusKehadiran::Hadir,
            ]);
            Pelanggaran::factory()->for($santri)->for($jenisPelanggaran, 'jenisPelanggaran')->create([
                'tanggal' => '2026-12-09',
                'poin' => 25,
            ]);
            Tagihan::factory()->for($santri)->for($jenisTagihan, 'jenisTagihan')->create([
                'nominal' => 500000,
                'jatuh_tempo' => '2026-12-01',
                'status' => StatusTagihan::Belum,
            ]);
            UangSakuTransaksi::factory()->for($santri)->create([
                'tipe' => TipeUangSaku::Setor,
                'jumlah' => 10000,
            ]);
        }

        return [
            'ustadz' => $ustadzUser,
            'pimpinan' => fr10User(Role::Pimpinan),
            'kepala_pengasuhan' => fr10User(Role::KepalaPengasuhan),
            'bendahara' => fr10User(Role::Bendahara),
            'sample_santri' => $santris->first(),
        ];
    };

    $measureQueries = function (User $user, string $uri): int {
        Auth::forgetGuards();
        $token = fr10Token($user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $users10 = $seedDataset(10);
    $counts10 = [
        'pimpinan' => $measureQueries($users10['pimpinan'], '/api/v1/dashboard'),
        'kepala_pengasuhan' => $measureQueries($users10['kepala_pengasuhan'], '/api/v1/dashboard'),
        'bendahara' => $measureQueries($users10['bendahara'], '/api/v1/dashboard'),
        'ustadz' => $measureQueries($users10['ustadz'], '/api/v1/dashboard'),
        'ringkasan' => $measureQueries($users10['pimpinan'], "/api/v1/santri/{$users10['sample_santri']->id}/ringkasan"),
    ];

    $users100 = $seedDataset(100);
    $counts100 = [
        'pimpinan' => $measureQueries($users100['pimpinan'], '/api/v1/dashboard'),
        'kepala_pengasuhan' => $measureQueries($users100['kepala_pengasuhan'], '/api/v1/dashboard'),
        'bendahara' => $measureQueries($users100['bendahara'], '/api/v1/dashboard'),
        'ustadz' => $measureQueries($users100['ustadz'], '/api/v1/dashboard'),
        'ringkasan' => $measureQueries($users100['pimpinan'], "/api/v1/santri/{$users100['sample_santri']->id}/ringkasan"),
    ];

    foreach ($counts100 as $key => $count) {
        expect($count)->toBeLessThanOrEqual(25)
            ->and($count)->toBe($counts10[$key]);
    }
});

it('AC-10.3 perf smoke measures pimpinan GET /dashboard on >= 1000 santri and >= 100000 kehadiran', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $this->seed(PerfSeeder::class);
    $pimpinan = User::query()->where('username', 'perf-pimpinan')->firstOrFail();
    $token = fr10Token($pimpinan);

    // Warm up autoloader/PDO once before timing
    Auth::forgetGuards();
    $start = hrtime(true);
    $response = $this->withToken($token)->getJson('/api/v1/dashboard');
    $elapsedMs = (hrtime(true) - $start) / 1_000_000;

    $response->assertOk()
        ->assertJsonPath('data.kartu.santri_aktif', 1000);

    expect(DB::table('kehadiran')->count())->toBeGreaterThanOrEqual(100000);

    fwrite(STDOUT, sprintf("\n[PERF AC-10.3] GET /api/v1/dashboard (pimpinan, 1000 santri, 105000 kehadiran): %.2f ms\n", $elapsedMs));

    if ($elapsedMs > 800.0) {
        fwrite(STDOUT, sprintf("[INFO] Durasi %.2f ms melebihi target 800 ms; pertimbangkan cache TTL pendek (lihat D-34).\n", $elapsedMs));
    }
})->group('perf');

it('AC-10.4 separates summaries for two children owned by the same wali', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $waliUser = fr10User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $child1 = Santri::factory()->for($wali)->create(['nama' => 'Anak Pertama']);
    $child2 = Santri::factory()->for($wali)->create(['nama' => 'Anak Kedua']);

    $kegiatan = JenisKegiatan::factory()->create(['is_active' => true]);
    Kehadiran::factory()->for($child1)->for($kegiatan)->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Hadir]);
    Kehadiran::factory()->for($child2)->for($kegiatan)->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Alpa]);

    $jenisPelanggaran = JenisPelanggaran::factory()->create(['poin' => 15]);
    Pelanggaran::factory()->for($child1)->for($jenisPelanggaran, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-08',
        'poin' => 15,
    ]);

    Perizinan::factory()->for($child2)->create(['status' => StatusPerizinan::SedangIzin]);

    $jenisTagihan = JenisTagihan::factory()->create();
    Tagihan::factory()->for($child1)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 250000,
        'jatuh_tempo' => '2026-12-01',
        'status' => StatusTagihan::Belum,
    ]);

    UangSakuTransaksi::factory()->for($child1)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 80000]);
    UangSakuTransaksi::factory()->for($child2)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 45000]);

    foreach (range(1, 4) as $i) {
        Notifikasi::factory()->for($waliUser)->create([
            'tipe' => TipeNotifikasi::TagihanBaru,
            'judul' => "Notif Wali {$i}",
            'ref_type' => 'tagihan',
            'ref_id' => $i,
        ]);
    }

    $token = fr10Token($waliUser);

    $this->withToken($token)->getJson("/api/v1/wali/santri/{$child1->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.profil.id', $child1->id)
        ->assertJsonPath('data.ringkasan.kehadiran.persen_hadir', 100)
        ->assertJsonPath('data.ringkasan.kehadiran.persen_hadir_30_hari', 100)
        ->assertJsonPath('data.ringkasan.pelanggaran.total_poin', 15)
        ->assertJsonPath('data.ringkasan.perizinan.berjalan', 0)
        ->assertJsonPath('data.ringkasan.perizinan.izin_aktif', 0)
        ->assertJsonPath('data.ringkasan.keuangan.tagihan_belum_lunas', ['jumlah' => 1, 'total_sisa' => 250000])
        ->assertJsonPath('data.ringkasan.keuangan.tunggakan', ['jumlah' => 1, 'total_sisa' => 250000])
        ->assertJsonPath('data.ringkasan.keuangan.saldo_uang_saku', 80000)
        ->assertJsonCount(3, 'data.ringkasan.notifikasi_terbaru');

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$child2->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.profil.id', $child2->id)
        ->assertJsonPath('data.ringkasan.kehadiran.persen_hadir', 0)
        ->assertJsonPath('data.ringkasan.pelanggaran.total_poin', 0)
        ->assertJsonPath('data.ringkasan.perizinan.berjalan', 1)
        ->assertJsonPath('data.ringkasan.perizinan.izin_aktif', 1)
        ->assertJsonPath('data.ringkasan.perizinan.terbaru.status', 'sedang_izin')
        ->assertJsonPath('data.ringkasan.keuangan.tagihan_belum_lunas', ['jumlah' => 0, 'total_sisa' => 0])
        ->assertJsonPath('data.ringkasan.keuangan.tunggakan', ['jumlah' => 0, 'total_sisa' => 0])
        ->assertJsonPath('data.ringkasan.keuangan.saldo_uang_saku', 45000)
        ->assertJsonCount(3, 'data.ringkasan.notifikasi_terbaru');
});

it('AC-10.5 returns 404 for another wali child and for santri outside ustadz scope', function () {
    $waliUser = fr10User(Role::Wali);
    Wali::factory()->for($waliUser)->create();
    $otherWali = Wali::factory()->create();
    $otherSantri = Santri::factory()->for($otherWali)->create();

    $this->withToken(fr10Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$otherSantri->id}/ringkasan")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $ustadzUser = fr10User(Role::Ustadz);
    Ustadz::factory()->for($ustadzUser)->create();
    Auth::forgetGuards();
    $this->withToken(fr10Token($ustadzUser))
        ->getJson("/api/v1/santri/{$otherSantri->id}/ringkasan")
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('AC-10.6 returns 200 with zero counts, empty arrays, and null percentages when there is no data', function (Role $role) {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $user = fr10User($role);
    if ($role === Role::Ustadz) {
        Ustadz::factory()->for($user)->create();
    }

    $response = $this->withToken(fr10Token($user))
        ->getJson('/api/v1/dashboard')
        ->assertOk();

    if (in_array($role, [Role::Admin, Role::Pimpinan], true)) {
        $response->assertJsonPath('data.kartu.santri_aktif', 0)
            ->assertJsonPath('data.kartu.persen_hadir_hari_ini', null)
            ->assertJsonPath('data.kartu.pelanggaran_bulan_ini', 0)
            ->assertJsonPath('data.kartu.izin_aktif', 0)
            ->assertJsonPath('data.kartu.izin_terlambat_kembali', 0)
            ->assertJsonPath('data.kartu.total_tunggakan', 0)
            ->assertJsonPath('data.kartu.jumlah_santri_menunggak', 0)
            ->assertJsonPath('data.kartu.penerimaan_bulan_ini', 0)
            ->assertJsonPath('data.kartu.perlu_pembinaan', 0)
            ->assertJsonCount(30, 'data.grafik.tren_kehadiran_30_hari')
            ->assertJsonPath('data.grafik.tren_kehadiran_30_hari.0.persen_hadir', null)
            ->assertJsonCount(6, 'data.grafik.penerimaan_6_bulan')
            ->assertJsonPath('data.grafik.penerimaan_6_bulan.5.total', 0)
            ->assertJsonPath('data.grafik.pelanggaran_per_kategori', [
                ['label' => 'ringan', 'nilai' => 0],
                ['label' => 'sedang', 'nilai' => 0],
                ['label' => 'berat', 'nilai' => 0],
            ]);
    } elseif ($role === Role::KepalaPengasuhan) {
        $response->assertJsonPath('data.kartu.izin_menunggu_persetujuan', 0)
            ->assertJsonPath('data.kartu.izin_aktif', 0)
            ->assertJsonPath('data.kartu.izin_terlambat_kembali', 0)
            ->assertJsonPath('data.kartu.perlu_pembinaan', 0)
            ->assertJsonPath('data.kartu.pelanggaran_terbaru', [])
            ->assertJsonPath('data.kartu.perlu_pembinaan_teratas', []);
    } elseif ($role === Role::Bendahara) {
        $response->assertJsonPath('data.kartu.tagihan_jatuh_tempo_7_hari', ['jumlah' => 0, 'total_sisa' => 0])
            ->assertJsonPath('data.kartu.total_tunggakan', 0)
            ->assertJsonPath('data.kartu.jumlah_santri_menunggak', 0)
            ->assertJsonPath('data.kartu.penerimaan_hari_ini', 0)
            ->assertJsonPath('data.kartu.penerimaan_bulan_ini', 0)
            ->assertJsonPath('data.kartu.total_saldo_uang_saku', 0);
    } elseif ($role === Role::Ustadz) {
        $response->assertJsonPath('data.kartu.kegiatan_hari_ini', [])
            ->assertJsonPath('data.kartu.kehadiran_belum_diisi', [])
            ->assertJsonPath('data.kartu.santri_alpa_berulang', []);
    }
})->with([
    Role::Admin,
    Role::Pimpinan,
    Role::KepalaPengasuhan,
    Role::Bendahara,
    Role::Ustadz,
]);

it('scopes all ustadz dashboard numbers to the logged-in ustadz binaan only', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta')); // Thursday (dayOfWeek 4)

    $ustadzUser1 = fr10User(Role::Ustadz);
    $ustadz1 = Ustadz::factory()->for($ustadzUser1)->create();
    $kelas1 = Kelas::factory()->create();
    $ustadz1->kelas()->attach($kelas1);

    $ustadzUser2 = fr10User(Role::Ustadz);
    $ustadz2 = Ustadz::factory()->for($ustadzUser2)->create();
    $asrama2 = Asrama::factory()->for($ustadz2, 'musyrif')->create();

    $santri1 = Santri::factory()->for($kelas1)->create(['nama' => 'Binaan Satu', 'status' => StatusSantri::Aktif]);
    $santri2 = Santri::factory()->for($asrama2)->create(['nama' => 'Binaan Dua', 'status' => StatusSantri::Aktif]);

    $kegiatan = JenisKegiatan::factory()->create([
        'nama' => 'Halaqah Kamis',
        'kategori' => KategoriKegiatan::Tahfidz,
        'hari' => [4],
        'is_active' => true,
    ]);
    $kegiatanLain1 = JenisKegiatan::factory()->create(['hari' => [1], 'is_active' => true]);
    $kegiatanLain2 = JenisKegiatan::factory()->create(['hari' => [2], 'is_active' => true]);

    // santri1 has 3 alpa in 14 days, santri2 is hadir today
    Kehadiran::factory()->for($santri1)->for($kegiatan)->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri1)->for($kegiatanLain1)->create(['tanggal' => '2026-12-08', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri1)->for($kegiatanLain2)->create(['tanggal' => '2026-12-07', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri2)->for($kegiatan)->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Hadir]);

    $jenisBerat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 30]);
    Pelanggaran::factory()->for($santri1)->for($jenisBerat, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-09',
        'poin' => 30,
    ]);

    $resp1 = $this->withToken(fr10Token($ustadzUser1))->getJson('/api/v1/dashboard')->assertOk();
    Auth::forgetGuards();
    $resp2 = $this->withToken(fr10Token($ustadzUser2))->getJson('/api/v1/dashboard')->assertOk();

    $resp1->assertJsonPath('data.kartu.kegiatan_hari_ini.0.nama', 'Halaqah Kamis')
        ->assertJsonPath('data.kartu.kehadiran_belum_diisi.0.belum_diisi', 0)
        ->assertJsonPath('data.kartu.santri_alpa_berulang.0.id', $santri1->id)
        ->assertJsonPath('data.kartu.santri_alpa_berulang.0.jumlah_alpa', 3)
        ->assertJsonPath('data.grafik.tren_kehadiran_30_hari.29.persen_hadir', 0)
        ->assertJsonPath('data.grafik.pelanggaran_per_kategori.2', ['label' => 'berat', 'nilai' => 1]);

    $resp2->assertJsonPath('data.kartu.santri_alpa_berulang', [])
        ->assertJsonPath('data.grafik.tren_kehadiran_30_hari.29.persen_hadir', 100)
        ->assertJsonPath('data.grafik.pelanggaran_per_kategori.2', ['label' => 'berat', 'nilai' => 0]);
});

it('handles Carbon boundaries for month rollover, day 7 vs 8 due date, 30-day attendance, and alpa threshold', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta')); // 1 Dec 2026

    $bendahara = fr10User(Role::Bendahara);
    $ustadzUser = fr10User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelas);
    $santri = Santri::factory()->for($kelas)->create(['status' => StatusSantri::Aktif]);
    $jenisTagihan = JenisTagihan::factory()->create();

    // Payment on 30 Nov (last month) vs 1 Dec (current month)
    $tPrev = Tagihan::factory()->for($santri)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 100000,
        'jatuh_tempo' => '2026-11-30',
        'status' => StatusTagihan::Lunas,
    ]);
    Pembayaran::factory()->for($tPrev)->create(['jumlah' => 100000, 'tgl_bayar' => '2026-11-30']);

    $tCurr = Tagihan::factory()->for($santri)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 200000,
        'jatuh_tempo' => '2026-12-08', // exactly day 7 from Dec 1
        'status' => StatusTagihan::Sebagian,
    ]);
    Pembayaran::factory()->for($tCurr)->create(['jumlah' => 50000, 'tgl_bayar' => '2026-12-01']);

    // Day 8 (Dec 9) excluded from jatuh_tempo_7_hari
    Tagihan::factory()->for($santri)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 300000,
        'jatuh_tempo' => '2026-12-09',
        'status' => StatusTagihan::Belum,
    ]);

    // 30-day window from 2026-12-01: subDays(29) = 2026-11-02 (included), subDays(30) = 2026-11-01 (excluded)
    $k1 = JenisKegiatan::factory()->create(['is_active' => true]);
    $k2 = JenisKegiatan::factory()->create(['is_active' => true]);
    $k3 = JenisKegiatan::factory()->create(['is_active' => true]);
    Kehadiran::factory()->for($santri)->for($k1)->create(['tanggal' => '2026-11-01', 'status' => StatusKehadiran::Hadir]);
    Kehadiran::factory()->for($santri)->for($k1)->create(['tanggal' => '2026-11-02', 'status' => StatusKehadiran::Hadir]);

    // 14-day window from 2026-12-01: subDays(13) = 2026-11-18 (included), subDays(14) = 2026-11-17 (excluded)
    Kehadiran::factory()->for($santri)->for($k1)->create(['tanggal' => '2026-11-17', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri)->for($k1)->create(['tanggal' => '2026-11-18', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri)->for($k2)->create(['tanggal' => '2026-11-25', 'status' => StatusKehadiran::Alpa]);
    Kehadiran::factory()->for($santri)->for($k3)->create(['tanggal' => '2026-12-01', 'status' => StatusKehadiran::Alpa]);

    $bendaharaResp = $this->withToken(fr10Token($bendahara))->getJson('/api/v1/dashboard')->assertOk();
    $bendaharaResp->assertJsonPath('data.kartu.penerimaan_bulan_ini', 50000)
        ->assertJsonPath('data.kartu.penerimaan_hari_ini', 50000)
        ->assertJsonPath('data.kartu.tagihan_jatuh_tempo_7_hari', ['jumlah' => 1, 'total_sisa' => 150000]);

    Auth::forgetGuards();
    $ustadzResp = $this->withToken(fr10Token($ustadzUser))->getJson('/api/v1/dashboard')->assertOk();
    $ustadzResp->assertJsonPath('data.grafik.tren_kehadiran_30_hari.0', ['tanggal' => '2026-11-02', 'persen_hadir' => 100])
        ->assertJsonPath('data.kartu.santri_alpa_berulang.0.jumlah_alpa', 3);
});

it('keeps wali summary private without pembinaan notes or staff names and omits notifikasi_terbaru on staff summary', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $petugas = fr10User(Role::KepalaPengasuhan, ['name' => 'Petugas Rahasia Internal']);
    $waliUser = fr10User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();

    $jenis = JenisPelanggaran::factory()->create(['poin' => 25]);
    $pelanggaran = Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-05',
        'poin' => 25,
        'dicatat_oleh' => $petugas->id,
    ]);
    Pembinaan::factory()->for($santri)->create([
        'pelanggaran_id' => $pelanggaran->id,
        'petugas_id' => $petugas->id,
        'catatan' => 'Catatan Konseling Rahasia Internal',
        'status' => StatusPembinaan::Selesai,
        'tanggal' => '2026-12-06',
    ]);

    $waliResp = $this->withToken(fr10Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/ringkasan")
        ->assertOk();

    $rawJson = $waliResp->getContent();
    expect($rawJson)->not->toContain('Catatan Konseling Rahasia Internal')
        ->and($rawJson)->not->toContain('Petugas Rahasia Internal')
        ->and(array_key_exists('notifikasi_terbaru', $waliResp->json('data.ringkasan')))->toBeTrue();

    Auth::forgetGuards();
    $staffResp = $this->withToken(fr10Token($petugas))
        ->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk();

    expect(array_key_exists('notifikasi_terbaru', $staffResp->json('data.ringkasan')))->toBeFalse();
});

it('sorts kepala_pengasuhan perlu_pembinaan_teratas descending by total_poin and omits deskripsi in pelanggaran_terbaru', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $kepala = fr10User(Role::KepalaPengasuhan);
    AmbangPoin::factory()->create(['poin_min' => 10, 'tindakan_disarankan' => 'Teguran', 'urutan' => 1]);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);

    $sLow = Santri::factory()->create(['nama' => 'Santri A', 'status' => StatusSantri::Aktif]);
    $sHigh = Santri::factory()->create(['nama' => 'Santri Z', 'status' => StatusSantri::Aktif]);

    Pelanggaran::factory()->for($sLow)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-08',
        'poin' => 15,
        'deskripsi' => 'Deskripsi panjang tidak boleh muncul',
    ]);
    Pelanggaran::factory()->for($sHigh)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-12-09',
        'poin' => 45,
        'deskripsi' => 'Deskripsi panjang lainnya',
    ]);

    $resp = $this->withToken(fr10Token($kepala))->getJson('/api/v1/dashboard')->assertOk();

    $resp->assertJsonPath('data.kartu.perlu_pembinaan_teratas.0.santri.id', $sHigh->id)
        ->assertJsonPath('data.kartu.perlu_pembinaan_teratas.0.total_poin', 45)
        ->assertJsonPath('data.kartu.perlu_pembinaan_teratas.1.santri.id', $sLow->id)
        ->assertJsonPath('data.kartu.perlu_pembinaan_teratas.1.total_poin', 15);

    expect($resp->json('data.kartu.pelanggaran_terbaru.0'))->not->toHaveKey('deskripsi');
});
