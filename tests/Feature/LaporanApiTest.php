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
use App\Enums\TipeUangSaku;
use App\Models\Aktivitas;
use App\Models\AuditLog;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kehadiran;
use App\Models\Kelas;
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
use App\Services\Laporan\LaporanMetadataHelper;
use App\Services\Laporan\LaporanRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

function fr11User(Role $role, array $attributes = []): User
{
    return User::factory()->create([
        'role' => $role,
        'is_active' => true,
        'must_change_password' => false,
        ...$attributes,
    ]);
}

function fr11Token(User $user): string
{
    return $user->createToken('fr11-laporan-test', ['access'])->plainTextToken;
}

function fr11LoadSpreadsheet(string $binaryContent): Spreadsheet
{
    $tmp = tempnam(sys_get_temp_dir(), 'fr11_xlsx_');
    file_put_contents($tmp, $binaryContent);
    try {
        return IOFactory::load($tmp);
    } finally {
        @unlink($tmp);
    }
}

function fr11CountPdfPages(string $pdfContent): int
{
    preg_match_all('/\/Type\s*\/Page[^s]/', $pdfContent, $matches);

    return count($matches[0]);
}

it('AC-11.1 computes exact report totals matching manual calculations across LP-01 through LP-07', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);

    $kelas = Kelas::factory()->create(['nama' => '8A']);
    $santri1 = Santri::factory()->for($kelas)->create(['nama' => 'Ahmad', 'status' => StatusSantri::Aktif]);
    $santri2 = Santri::factory()->for($kelas)->create(['nama' => 'Budi', 'status' => StatusSantri::Aktif]);

    // LP-01: 3 hadir, 1 terlambat (10 menit), 1 alpa => total 5 sesi, persen = (4/5)*100 = 80.0
    $kegIbadah = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Ibadah, 'is_active' => true]);
    $kegTahfidz = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Tahfidz, 'is_active' => true]);

    Kehadiran::factory()->for($santri1)->for($kegIbadah, 'jenisKegiatan')->create(['tanggal' => '2026-12-01', 'status' => StatusKehadiran::Hadir, 'menit_terlambat' => 0]);
    Kehadiran::factory()->for($santri1)->for($kegTahfidz, 'jenisKegiatan')->create(['tanggal' => '2026-12-01', 'status' => StatusKehadiran::Terlambat, 'menit_terlambat' => 10]);
    Kehadiran::factory()->for($santri2)->for($kegIbadah, 'jenisKegiatan')->create(['tanggal' => '2026-12-01', 'status' => StatusKehadiran::Hadir, 'menit_terlambat' => 0]);
    Kehadiran::factory()->for($santri2)->for($kegTahfidz, 'jenisKegiatan')->create(['tanggal' => '2026-12-01', 'status' => StatusKehadiran::Alpa, 'menit_terlambat' => 0]);
    Kehadiran::factory()->for($santri2)->for($kegIbadah, 'jenisKegiatan')->create(['tanggal' => '2026-12-02', 'status' => StatusKehadiran::Hadir, 'menit_terlambat' => 0]);

    // LP-02: 2 tahfidz (10 + 6 = 16 ayat, rata nilai = (80+90)/2 = 85.0), 1 ibadah
    Aktivitas::factory()->for($santri1)->for($kegTahfidz, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'detail' => ['surah' => 78, 'ayat_awal' => 1, 'ayat_akhir' => 10, 'nilai' => 80],
    ]);
    Aktivitas::factory()->for($santri2)->for($kegTahfidz, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-03',
        'detail' => ['surah' => 78, 'ayat_awal' => 11, 'ayat_akhir' => 16, 'nilai' => 90],
    ]);
    Aktivitas::factory()->for($santri1)->for($kegIbadah, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-03',
        'detail' => null,
    ]);

    // LP-03: 1 kembali tepat waktu, 1 terlambat_kembali 2 hari
    Perizinan::factory()->for($santri1)->create([
        'tgl_mulai' => '2026-12-01',
        'tgl_rencana_kembali' => '2026-12-02',
        'tgl_kembali_aktual' => '2026-12-02 10:00:00',
        'status' => StatusPerizinan::Kembali,
    ]);
    Perizinan::factory()->for($santri2)->create([
        'tgl_mulai' => '2026-12-03',
        'tgl_rencana_kembali' => '2026-12-04',
        'tgl_kembali_aktual' => '2026-12-06 09:00:00',
        'status' => StatusPerizinan::TerlambatKembali,
    ]);

    // LP-04: 1 ringan (10), 1 berat (30) => total poin periode 40, 1 pembinaan selesai
    $jenisRingan = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 10]);
    $jenisBerat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 30]);
    Pelanggaran::factory()->for($santri1)->for($jenisRingan, 'jenisPelanggaran')->create(['tanggal' => '2026-12-02', 'poin' => 10]);
    Pelanggaran::factory()->for($santri2)->for($jenisBerat, 'jenisPelanggaran')->create(['tanggal' => '2026-12-04', 'poin' => 30]);
    Pembinaan::factory()->for($santri2)->create([
        'tanggal' => '2026-12-05',
        'status' => StatusPembinaan::Selesai,
        'catatan' => 'Catatan rahasia internal',
    ]);

    // LP-05 & LP-06
    $spp = JenisTagihan::factory()->create(['nama' => 'SPP']);
    $t1 = Tagihan::factory()->for($santri1)->for($spp, 'jenisTagihan')->create([
        'nominal' => 500000,
        'jatuh_tempo' => '2026-12-10',
        'status' => StatusTagihan::Sebagian,
    ]);
    $t2 = Tagihan::factory()->for($santri2)->for($spp, 'jenisTagihan')->create([
        'nominal' => 400000,
        'jatuh_tempo' => '2026-12-12',
        'status' => StatusTagihan::Belum,
    ]);
    Pembayaran::factory()->for($t1)->create(['tgl_bayar' => '2026-12-05', 'jumlah' => 200000, 'metode' => MetodePembayaran::Tunai, 'is_void' => false]);
    Pembayaran::factory()->for($t1)->create(['tgl_bayar' => '2026-12-06', 'jumlah' => 100000, 'metode' => MetodePembayaran::Transfer, 'is_void' => false]);

    // LP-07: saldo awal 100.000 (Nov 30), setor 50.000, tarik 20.000 => saldo akhir 130.000
    UangSakuTransaksi::factory()->for($santri1)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 100000, 'saldo_setelah' => 100000, 'tanggal' => '2026-11-30', 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri1)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 50000, 'saldo_setelah' => 150000, 'tanggal' => '2026-12-02', 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri1)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 20000, 'saldo_setelah' => 130000, 'tanggal' => '2026-12-03', 'is_void' => false]);

    // Assert LP-01
    $lp01 = $this->withToken($token)->getJson('/api/v1/laporan/LP-01?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp01->assertJsonPath('data.total.hadir', 3)
        ->assertJsonPath('data.total.terlambat', 1)
        ->assertJsonPath('data.total.alpa', 1)
        ->assertJsonPath('data.total.total_sesi', 5)
        ->assertJsonPath('data.total.total_menit_terlambat', 10);
    expect((float) $lp01->json('data.total.persen_hadir'))->toBe(80.0);

    // Assert LP-02
    Auth::forgetGuards();
    $lp02 = $this->withToken($token)->getJson('/api/v1/laporan/LP-02?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp02->assertJsonPath('data.total.ibadah', 1)
        ->assertJsonPath('data.total.tahfidz', 2)
        ->assertJsonPath('data.total.total_aktivitas', 3)
        ->assertJsonPath('data.total.jumlah_setoran_tahfidz', 2)
        ->assertJsonPath('data.total.total_ayat', 16);
    expect((float) $lp02->json('data.total.rata_nilai_tahfidz'))->toBe(85.0);

    // Assert LP-03
    Auth::forgetGuards();
    $lp03 = $this->withToken($token)->getJson('/api/v1/laporan/LP-03?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp03->assertJsonPath('data.total.kembali', 1)
        ->assertJsonPath('data.total.terlambat_kembali', 1)
        ->assertJsonPath('data.total.jumlah_izin', 2)
        ->assertJsonPath('data.total.total_terlambat_hari', 2);
    expect(array_column($lp03->json('data.kolom'), 'key'))->toBe([
        'nis',
        'nama',
        'jenis',
        'mulai_pada',
        'selesai_pada',
        'diajukan_oleh',
        'status',
        'realisasi',
        'terlambat_menit',
    ]);
    expect(array_keys($lp03->json('data.baris.0')))->toBe([
        'nis',
        'nama',
        'jenis',
        'mulai_pada',
        'selesai_pada',
        'diajukan_oleh',
        'status',
        'realisasi',
        'terlambat_menit',
    ]);

    // Assert LP-04 (also verify catatan pembinaan not included)
    Auth::forgetGuards();
    $lp04 = $this->withToken($token)->getJson('/api/v1/laporan/LP-04?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp04->assertJsonPath('data.total.ringan', 1)
        ->assertJsonPath('data.total.berat', 1)
        ->assertJsonPath('data.total.total_pelanggaran', 2)
        ->assertJsonPath('data.total.poin_periode', 40)
        ->assertJsonPath('data.total.jumlah_pembinaan', 1);
    expect(json_encode($lp04->json()))->not->toContain('Catatan rahasia internal');

    // Assert LP-05
    Auth::forgetGuards();
    $lp05 = $this->withToken($token)->getJson('/api/v1/laporan/LP-05?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp05->assertJsonPath('data.total.total', 300000)
        ->assertJsonPath('data.total.jumlah_transaksi', 2)
        ->assertJsonPath('data.total.per_metode.tunai', 200000)
        ->assertJsonPath('data.total.per_metode.transfer', 100000)
        ->assertJsonPath('data.total.per_metode.qris', 0);

    // Assert LP-06 (sisa = (500k - 300k) + 400k = 600k)
    Auth::forgetGuards();
    $lp06 = $this->withToken($token)->getJson('/api/v1/laporan/LP-06?per_tanggal=2026-12-15')->assertOk();
    $lp06->assertJsonPath('data.total.total_sisa', 600000)
        ->assertJsonPath('data.total.jumlah_tagihan', 2)
        ->assertJsonPath('data.total.jumlah_santri_menunggak', 2);

    // Assert LP-07
    Auth::forgetGuards();
    $lp07 = $this->withToken($token)->getJson('/api/v1/laporan/LP-07?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $lp07->assertJsonPath('data.baris.0.saldo_awal', 100000)
        ->assertJsonPath('data.baris.0.total_setor', 50000)
        ->assertJsonPath('data.baris.0.total_tarik', 20000)
        ->assertJsonPath('data.baris.0.saldo_akhir', 130000)
        ->assertJsonPath('data.total.total_setor', 50000)
        ->assertJsonPath('data.total.total_tarik', 20000)
        ->assertJsonPath('data.total.selisih', 30000);
});

it('AC-11.2 enforces role matrix on report index, JSON, and export across all roles and reports', function (
    Role $role,
    string $kode,
    bool $allowed,
) {
    $user = fr11User($role);
    if ($role === Role::Ustadz) {
        Ustadz::factory()->for($user)->create();
    }
    $santri = Santri::factory()->create();
    $token = fr11Token($user);
    $query = $kode === 'LP-08' ? "?santri_id={$santri->id}" : '';
    $exportQuery = $kode === 'LP-08' ? "?santri_id={$santri->id}&format=pdf" : '?format=pdf';

    // Index check
    if ($role === Role::Wali) {
        $this->withToken($token)->getJson('/api/v1/laporan')->assertForbidden();
    } else {
        $listResp = $this->withToken($token)->getJson('/api/v1/laporan')->assertOk();
        $codes = array_column($listResp->json('data'), 'kode');
        if ($allowed) {
            expect($codes)->toContain($kode);
        } else {
            expect($codes)->not->toContain($kode);
        }
    }

    // JSON check
    Auth::forgetGuards();
    $jsonResp = $this->withToken($token)->getJson("/api/v1/laporan/{$kode}{$query}");
    if ($allowed) {
        $jsonResp->assertOk();
    } else {
        $jsonResp->assertForbidden();
    }

    // Export check
    Auth::forgetGuards();
    $exportResp = $this->withToken($token)->get("/api/v1/laporan/{$kode}/export{$exportQuery}");
    if ($allowed) {
        $exportResp->assertOk();
    } else {
        $exportResp->assertForbidden();
    }
})->with(function () {
    $matrix = [
        'LP-01' => [Role::Admin, Role::Pimpinan, Role::KepalaPengasuhan, Role::Ustadz],
        'LP-02' => [Role::Admin, Role::Pimpinan, Role::Ustadz],
        'LP-03' => [Role::Admin, Role::Pimpinan, Role::KepalaPengasuhan],
        'LP-04' => [Role::Admin, Role::Pimpinan, Role::KepalaPengasuhan],
        'LP-05' => [Role::Admin, Role::Pimpinan, Role::Bendahara],
        'LP-06' => [Role::Admin, Role::Pimpinan, Role::Bendahara],
        'LP-07' => [Role::Admin, Role::Pimpinan, Role::Bendahara],
        'LP-08' => [Role::Admin, Role::Pimpinan, Role::KepalaPengasuhan],
    ];

    $cases = [];
    foreach ($matrix as $kode => $allowedRoles) {
        foreach (Role::cases() as $role) {
            $cases["{$role->value} on {$kode}"] = [
                $role,
                $kode,
                in_array($role, $allowedRoles, true),
            ];
        }
    }

    return $cases;
});

it('AC-11.3 produces valid PDF and XLSX exports with proper headers, kop, formatting, and total row', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 30, 0, 'Asia/Jakarta'));
    config()->set('pesantren.nama_pondok', 'Pondok Pesantren Al-Hikmah');

    $bendahara = fr11User(Role::Bendahara, ['name' => 'Bendahara Utama']);
    $token = fr11Token($bendahara);
    $kelas = Kelas::factory()->create(['nama' => '7B']);
    $santri = Santri::factory()->for($kelas)->create(['nis' => '00123', 'nama' => 'Zaid']);
    $jenis = JenisTagihan::factory()->create(['nama' => 'SPP']);
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 500000,
        'jatuh_tempo' => '2026-12-01',
        'status' => StatusTagihan::Sebagian,
    ]);
    Pembayaran::factory()->for($tagihan)->create([
        'tgl_bayar' => '2026-12-05',
        'jumlah' => 150000,
        'metode' => MetodePembayaran::Tunai,
        'is_void' => false,
    ]);

    // PDF check
    $pdfResp = $this->withToken($token)
        ->get('/api/v1/laporan/LP-06/export?format=pdf&per_tanggal=2026-12-10')
        ->assertOk();

    expect($pdfResp->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($pdfResp->headers->get('Content-Disposition'))->toContain('attachment;')
        ->and($pdfResp->headers->get('Content-Disposition'))->toContain('laporan-LP-06-2026-12-10_2026-12-10.pdf')
        ->and(substr($pdfResp->getContent(), 0, 4))->toBe('%PDF');

    // Blade template string rendering check
    $laporan = app(LaporanRegistry::class)->get('LP-06');
    $helper = app(LaporanMetadataHelper::class);
    $filter = ['per_tanggal' => '2026-12-10', 'dari' => '2026-12-01', 'sampai' => '2026-12-31'];
    $kop = $helper->buildKop($laporan, $filter, $bendahara->name);
    $rows = iterator_to_array($laporan->baris($filter, $bendahara));
    $total = $laporan->total($filter, $bendahara);

    $html = view('laporan.pdf.tabel', [
        'kop' => $kop,
        'kolom' => $laporan->kolom($filter),
        'baris' => $rows,
        'totalRow' => $helper->mapTotalRow($laporan->kolom($filter), $total),
        'summaryLines' => $helper->buildSummaryLines($laporan, $total),
        'helper' => $helper,
    ])->render();

    expect($html)->toContain('Pondok Pesantren Al-Hikmah')
        ->toContain('Laporan Tunggakan')
        ->toContain('10/12/2026')
        ->toContain('Bendahara Utama')
        ->toContain('TOTAL')
        ->toContain('Rp 350.000');

    // XLSX check
    Auth::forgetGuards();
    $xlsxResp = $this->withToken($token)
        ->get('/api/v1/laporan/LP-06/export?format=xlsx&per_tanggal=2026-12-10')
        ->assertOk();

    expect($xlsxResp->headers->get('Content-Type'))->toContain('spreadsheetml.sheet')
        ->and($xlsxResp->headers->get('Content-Disposition'))->toContain('attachment;')
        ->and($xlsxResp->headers->get('Content-Disposition'))->toContain('laporan-LP-06-2026-12-10_2026-12-10.xlsx');

    $binary = $xlsxResp->getFile()->getContent();
    $spreadsheet = fr11LoadSpreadsheet($binary);
    $sheet = $spreadsheet->getActiveSheet();

    expect($sheet->getCell('A1')->getValue())->toBe('Pondok Pesantren Al-Hikmah')
        ->and($sheet->getCell('A3')->getValue())->toBe('Laporan Tunggakan')
        ->and($sheet->getCell('A6')->getValue())->toContain('Bendahara Utama')
        ->and($sheet->getCell('A8')->getValue())->toBe('NIS')
        ->and($sheet->getCell('I8')->getValue())->toBe('Sisa')
        ->and($sheet->getFreezePane())->toBe('A9')
        ->and($sheet->getCell('A9')->getValue())->toBe('00123')
        ->and((int) $sheet->getCell('I9')->getValue())->toBe(350000)
        ->and($sheet->getStyle('I9')->getNumberFormat()->getFormatCode())->toBe('#,##0')
        ->and(ExcelDate::excelToDateTimeObject($sheet->getCell('F9')->getValue())->format('Y-m-d'))->toBe('2026-12-01')
        ->and($sheet->getStyle('F9')->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
        ->and($sheet->getCell('A10')->getValue())->toBe('TOTAL')
        ->and((int) $sheet->getCell('I10')->getValue())->toBe(350000);
});

it('AC-11.4 returns valid empty JSON, PDF, and XLSX when period has no data', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);

    // Seed data in Dec 2026, query Jan 2025 (no data)
    $santri = Santri::factory()->create();
    $keg = JenisKegiatan::factory()->create();
    Kehadiran::factory()->for($santri)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05']);

    foreach (['LP-01', 'LP-02', 'LP-03', 'LP-04', 'LP-05', 'LP-06', 'LP-07'] as $kode) {
        $extra = $kode === 'LP-06' ? 'per_tanggal=2025-01-31' : 'dari=2025-01-01&sampai=2025-01-31';

        Auth::forgetGuards();
        $json = $this->withToken($token)->getJson("/api/v1/laporan/{$kode}?{$extra}")->assertOk();
        $json->assertJsonPath('data.baris', [])
            ->assertJsonPath('data.jumlah_baris', 0)
            ->assertJsonPath('meta.total', 0);

        if ($kode === 'LP-01') {
            expect($json->json('data.total.total_sesi'))->toBe(0)
                ->and($json->json('data.total.persen_hadir'))->toBeNull();
        }
        if ($kode === 'LP-05') {
            $json->assertJsonPath('data.total.total', 0);
        }
        if ($kode === 'LP-06') {
            $json->assertJsonPath('data.total.total_sisa', 0);
        }

        Auth::forgetGuards();
        $pdf = $this->withToken($token)->get("/api/v1/laporan/{$kode}/export?format=pdf&{$extra}")->assertOk();
        expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

        Auth::forgetGuards();
        $xlsx = $this->withToken($token)->get("/api/v1/laporan/{$kode}/export?format=xlsx&{$extra}")->assertOk();
        $sheet = fr11LoadSpreadsheet($xlsx->getFile()->getContent())->getActiveSheet();
        expect($sheet->getCell('A9')->getValue())->toBe('TOTAL');
    }
});

it('AC-11.5 logs exactly one audit_log entry per export and none on JSON requests', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);
    $santri = Santri::factory()->create();
    $keg = JenisKegiatan::factory()->create();
    Kehadiran::factory()->for($santri)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05']);

    $this->withToken($token)->getJson('/api/v1/laporan/LP-01')->assertOk();
    expect(AuditLog::query()->where('aksi', 'export')->count())->toBe(0);

    Auth::forgetGuards();
    $this->withToken($token)->get('/api/v1/laporan/LP-01/export?format=pdf&dari=2026-12-01&sampai=2026-12-31')->assertOk();
    expect(AuditLog::query()->where('aksi', 'export')->count())->toBe(1);

    $log = AuditLog::query()->where('aksi', 'export')->latest('id')->first();
    expect($log->entitas)->toBe('laporan')
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->sesudah['kode'])->toBe('LP-01')
        ->and($log->sesudah['format'])->toBe('pdf')
        ->and($log->sesudah['jumlah_baris'])->toBe(1)
        ->and($log->sesudah['filter']['dari'])->toBe('2026-12-01');
});

it('AC-11.6 excludes void payments, void uang saku transactions, and cancelled tagihan', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $bendahara = fr11User(Role::Bendahara);
    $token = fr11Token($bendahara);
    $santri = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $jenis = JenisTagihan::factory()->create();

    $tagihanAktif = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 500000,
        'jatuh_tempo' => '2026-12-05',
        'status' => StatusTagihan::Sebagian,
    ]);
    $tagihanBatal = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 300000,
        'jatuh_tempo' => '2026-12-05',
        'status' => StatusTagihan::Dibatalkan,
    ]);

    Pembayaran::factory()->for($tagihanAktif)->create(['tgl_bayar' => '2026-12-06', 'jumlah' => 200000, 'is_void' => false]);
    Pembayaran::factory()->for($tagihanAktif)->create(['tgl_bayar' => '2026-12-06', 'jumlah' => 250000, 'is_void' => true]);
    Pembayaran::factory()->for($tagihanBatal)->create(['tgl_bayar' => '2026-12-06', 'jumlah' => 100000, 'is_void' => false]);

    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 100000, 'tanggal' => '2026-12-05', 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 500000, 'tanggal' => '2026-12-05', 'is_void' => true]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 25000, 'tanggal' => '2026-12-06', 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Tarik, 'jumlah' => 90000, 'tanggal' => '2026-12-06', 'is_void' => true]);

    $this->withToken($token)->getJson('/api/v1/laporan/LP-05?dari=2026-12-01&sampai=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.total.total', 200000)
        ->assertJsonPath('data.total.jumlah_transaksi', 1);

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-06?per_tanggal=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.total.total_sisa', 300000)
        ->assertJsonPath('data.total.jumlah_tagihan', 1);

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-07?dari=2026-12-01&sampai=2026-12-31&mode=rinci&santri_id='.$santri->id)
        ->assertOk()
        ->assertJsonPath('data.jumlah_baris', 2)
        ->assertJsonPath('data.total.total_setor', 100000)
        ->assertJsonPath('data.total.total_tarik', 25000)
        ->assertJsonPath('data.total.selisih', 75000);
});

it('AC-10.2 matches dashboard metrics identically with LP-01, LP-04, LP-05, and LP-06 on the same dataset', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 14, 0, 0, 'Asia/Jakarta'));

    $pimpinan = fr11User(Role::Pimpinan);
    $bendahara = fr11User(Role::Bendahara);

    $santri1 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $santri2 = Santri::factory()->create(['status' => StatusSantri::Aktif]);
    $santriKeluar = Santri::factory()->create(['status' => StatusSantri::Keluar]);

    $keg = JenisKegiatan::factory()->create(['hari' => [4], 'is_active' => true]);
    Kehadiran::factory()->for($santri1)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Hadir]);
    Kehadiran::factory()->for($santri2)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-10', 'status' => StatusKehadiran::Alpa]);

    $jenisRingan = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 10]);
    $jenisBerat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 25]);
    Pelanggaran::factory()->for($santri1)->for($jenisBerat, 'jenisPelanggaran')->create(['tanggal' => '2026-12-05', 'poin' => 25]);
    Pelanggaran::factory()->for($santri2)->for($jenisRingan, 'jenisPelanggaran')->create(['tanggal' => '2026-12-08', 'poin' => 10]);

    $jenisTagihan = JenisTagihan::factory()->create();
    $t1 = Tagihan::factory()->for($santri1)->for($jenisTagihan, 'jenisTagihan')->create(['nominal' => 500000, 'jatuh_tempo' => '2026-12-05', 'status' => StatusTagihan::Sebagian]);
    Pembayaran::factory()->for($t1)->create(['jumlah' => 200000, 'tgl_bayar' => '2026-12-10', 'metode' => MetodePembayaran::Tunai, 'is_void' => false]);
    $t2 = Tagihan::factory()->for($santri2)->for($jenisTagihan, 'jenisTagihan')->create(['nominal' => 300000, 'jatuh_tempo' => '2026-12-15', 'status' => StatusTagihan::Belum]);
    Pembayaran::factory()->for($t2)->create(['jumlah' => 100000, 'tgl_bayar' => '2026-12-10', 'is_void' => true]);
    Tagihan::factory()->for($santriKeluar)->for($jenisTagihan, 'jenisTagihan')->create(['nominal' => 999999, 'jatuh_tempo' => '2026-12-01', 'status' => StatusTagihan::Belum]);

    $dashboardPimpinan = $this->withToken(fr11Token($pimpinan))->getJson('/api/v1/dashboard')->assertOk()->json('data.kartu');
    Auth::forgetGuards();
    $dashboardBendahara = $this->withToken(fr11Token($bendahara))->getJson('/api/v1/dashboard')->assertOk()->json('data.kartu');

    Auth::forgetGuards();
    $lp01 = $this->withToken(fr11Token($pimpinan))->getJson('/api/v1/laporan/LP-01?dari=2026-12-10&sampai=2026-12-10')->assertOk()->json('data.total');
    Auth::forgetGuards();
    $lp04 = $this->withToken(fr11Token($pimpinan))->getJson('/api/v1/laporan/LP-04?dari=2026-12-01&sampai=2026-12-31')->assertOk()->json('data.total');
    Auth::forgetGuards();
    $lp05 = $this->withToken(fr11Token($bendahara))->getJson('/api/v1/laporan/LP-05?dari=2026-12-01&sampai=2026-12-31')->assertOk()->json('data.total');
    Auth::forgetGuards();
    $lp06 = $this->withToken(fr11Token($bendahara))->getJson('/api/v1/laporan/LP-06?per_tanggal=2026-12-10')->assertOk()->json('data.total');

    expect((float) $lp01['persen_hadir'])->toBe((float) $dashboardPimpinan['persen_hadir_hari_ini'])
        ->and($lp04['total_pelanggaran'])->toBe($dashboardPimpinan['pelanggaran_bulan_ini'])
        ->and($lp05['total'])->toBe($dashboardPimpinan['penerimaan_bulan_ini'])
        ->and($lp05['total'])->toBe($dashboardBendahara['penerimaan_bulan_ini'])
        ->and($lp06['total_sisa'])->toBe($dashboardPimpinan['total_tunggakan'])
        ->and($lp06['total_sisa'])->toBe($dashboardBendahara['total_tunggakan'])
        ->and($lp06['jumlah_santri_menunggak'])->toBe($dashboardBendahara['jumlah_santri_menunggak']);
});

it('scopes LP-01 and LP-02 strictly to ustadz supervised santri and handles out-of-scope filters', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $kelasA = Kelas::factory()->create(['nama' => '7A']);
    $kelasB = Kelas::factory()->create(['nama' => '7B']);

    $u1User = fr11User(Role::Ustadz);
    $u1 = Ustadz::factory()->for($u1User)->create();
    $u1->kelas()->attach($kelasA);

    $u2User = fr11User(Role::Ustadz);
    $u2 = Ustadz::factory()->for($u2User)->create();
    $u2->kelas()->attach($kelasB);

    $s1 = Santri::factory()->for($kelasA)->create(['nis' => 'S001']);
    $s2 = Santri::factory()->for($kelasB)->create(['nis' => 'S002']);

    $keg = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Tahfidz]);
    Kehadiran::factory()->for($s1)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05', 'status' => StatusKehadiran::Hadir]);
    Kehadiran::factory()->for($s2)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05', 'status' => StatusKehadiran::Alpa]);

    Aktivitas::factory()->for($s1)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05', 'detail' => ['surah' => 1, 'ayat_awal' => 1, 'ayat_akhir' => 7]]);
    Aktivitas::factory()->for($s2)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05', 'detail' => ['surah' => 2, 'ayat_awal' => 1, 'ayat_akhir' => 5]]);

    $t1 = fr11Token($u1User);
    $t2 = fr11Token($u2User);

    foreach (['LP-01', 'LP-02'] as $kode) {
        Auth::forgetGuards();
        $r1 = $this->withToken($t1)->getJson("/api/v1/laporan/{$kode}")->assertOk();
        expect(array_column($r1->json('data.baris'), 'nis'))->toBe(['S001']);

        Auth::forgetGuards();
        $r2 = $this->withToken($t2)->getJson("/api/v1/laporan/{$kode}")->assertOk();
        expect(array_column($r2->json('data.baris'), 'nis'))->toBe(['S002']);

        // Out-of-scope santri_id -> 404
        Auth::forgetGuards();
        $this->withToken($t1)->getJson("/api/v1/laporan/{$kode}?santri_id={$s2->id}")->assertNotFound();

        // Out-of-scope kelas_id -> empty result
        Auth::forgetGuards();
        $this->withToken($t1)->getJson("/api/v1/laporan/{$kode}?kelas_id={$kelasB->id}")
            ->assertOk()
            ->assertJsonPath('data.baris', []);
    }
});

it('validates date ranges, required filters, unknown codes, and unsupported formats with proper HTTP codes', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);
    $santri = Santri::factory()->create();

    $this->withToken($token)->getJson('/api/v1/laporan/LP-99')->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-01?dari=2026-12-15&sampai=2026-12-01')->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-01?dari=2025-01-01&sampai=2026-01-03')->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-01?dari=2026-02-30&sampai=2026-03-01')->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-07?mode=rinci')->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-08')->assertUnprocessable();

    Auth::forgetGuards();
    $lp08Xlsx = $this->withToken($token)
        ->get("/api/v1/laporan/LP-08/export?santri_id={$santri->id}&format=xlsx")
        ->assertOk();
    expect($lp08Xlsx->headers->get('Content-Type'))->toContain('spreadsheetml.sheet');

    Auth::forgetGuards();
    $this->withToken($token)->get('/api/v1/laporan/LP-01/export?format=csv')->assertUnprocessable();
});

it('rejects exports exceeding max_baris limit with 422 LAPORAN_TERLALU_BESAR and logs no audit entry', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));
    config()->set('pesantren.laporan.max_baris_pdf', 2);
    config()->set('pesantren.laporan.max_baris_xlsx', 2);

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);
    $keg = JenisKegiatan::factory()->create();
    $santris = Santri::factory()->count(3)->create();

    foreach ($santris as $santri) {
        Kehadiran::factory()->for($santri)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05']);
    }

    $this->withToken($token)->get('/api/v1/laporan/LP-01/export?format=pdf')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'LAPORAN_TERLALU_BESAR');

    Auth::forgetGuards();
    $this->withToken($token)->get('/api/v1/laporan/LP-01/export?format=xlsx')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'LAPORAN_TERLALU_BESAR');

    expect(AuditLog::query()->where('aksi', 'export')->count())->toBe(0);
});

it('handles date boundary defaults, LP-06 per_tanggal, LP-07 saldo_awal boundary, and LP-05 month rollover', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 15, 23, 30, 0, 'Asia/Jakarta'));

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);
    $santri = Santri::factory()->create();

    // Default periode = current month
    $defaultResp = $this->withToken($token)->getJson('/api/v1/laporan/LP-01')->assertOk();
    $defaultResp->assertJsonPath('data.periode.dari', '2026-12-01')
        ->assertJsonPath('data.periode.sampai', '2026-12-31');

    // LP-06 per_tanggal boundary
    $jenis = JenisTagihan::factory()->create();
    Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 100000,
        'jatuh_tempo' => '2026-12-10',
        'status' => StatusTagihan::Belum,
    ]);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-06?per_tanggal=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.jumlah_baris', 0);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-06?per_tanggal=2026-12-11')
        ->assertOk()
        ->assertJsonPath('data.jumlah_baris', 1);

    // LP-07 saldo_awal boundary: 2026-11-30 enters saldo_awal, 2026-12-01 enters total_setor
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 70000, 'tanggal' => '2026-11-30', 'is_void' => false]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 30000, 'tanggal' => '2026-12-01', 'is_void' => false]);

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/laporan/LP-07?dari=2026-12-01&sampai=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.baris.0.saldo_awal', 70000)
        ->assertJsonPath('data.baris.0.total_setor', 30000)
        ->assertJsonPath('data.baris.0.saldo_akhir', 100000);

    // LP-05 month rollover harian vs bulanan
    $t = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create(['nominal' => 500000, 'status' => StatusTagihan::Sebagian]);
    Pembayaran::factory()->for($t)->create(['tgl_bayar' => '2026-11-30', 'jumlah' => 100000, 'is_void' => false]);
    Pembayaran::factory()->for($t)->create(['tgl_bayar' => '2026-12-01', 'jumlah' => 200000, 'is_void' => false]);

    Auth::forgetGuards();
    $harian = $this->withToken($token)->getJson('/api/v1/laporan/LP-05?dari=2026-11-30&sampai=2026-12-01&kelompok=harian')->assertOk();
    expect($harian->json('data.baris'))->toBe([
        ['periode_label' => '2026-11-30', 'jumlah_transaksi' => 1, 'total' => 100000],
        ['periode_label' => '2026-12-01', 'jumlah_transaksi' => 1, 'total' => 200000],
    ]);

    Auth::forgetGuards();
    $bulanan = $this->withToken($token)->getJson('/api/v1/laporan/LP-05?dari=2026-11-30&sampai=2026-12-01&kelompok=bulanan')->assertOk();
    expect($bulanan->json('data.baris'))->toBe([
        ['periode_label' => '2026-11', 'jumlah_transaksi' => 1, 'total' => 100000],
        ['periode_label' => '2026-12', 'jumlah_transaksi' => 1, 'total' => 200000],
    ]);
});

it('keeps query count constant across 10 vs 100 santri for every report (no N+1)', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $seedBatch = function (int $count): Kelas {
        $kelas = Kelas::factory()->create();
        $keg = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Tahfidz]);
        $jp = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 5]);
        $jt = JenisTagihan::factory()->create();

        $santris = Santri::factory()->count($count)->for($kelas)->create(['status' => StatusSantri::Aktif]);
        foreach ($santris as $santri) {
            Kehadiran::factory()->for($santri)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05']);
            Aktivitas::factory()->for($santri)->for($keg, 'jenisKegiatan')->create([
                'tanggal' => '2026-12-05',
                'detail' => ['surah' => 1, 'ayat_awal' => 1, 'ayat_akhir' => 7, 'nilai' => 85],
            ]);
            Perizinan::factory()->for($santri)->create(['tgl_mulai' => '2026-12-05', 'tgl_rencana_kembali' => '2026-12-06']);
            Pelanggaran::factory()->for($santri)->for($jp, 'jenisPelanggaran')->create(['tanggal' => '2026-12-05', 'poin' => 5]);
            Pembinaan::factory()->for($santri)->create(['tanggal' => '2026-12-06']);
            $tagihan = Tagihan::factory()->for($santri)->for($jt, 'jenisTagihan')->create(['nominal' => 100000, 'jatuh_tempo' => '2026-12-01', 'status' => StatusTagihan::Sebagian]);
            Pembayaran::factory()->for($tagihan)->create(['tgl_bayar' => '2026-12-05', 'jumlah' => 50000, 'is_void' => false]);
            UangSakuTransaksi::factory()->for($santri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 25000, 'tanggal' => '2026-12-05']);
        }

        return $kelas;
    };

    $admin = fr11User(Role::Admin);
    $token = fr11Token($admin);

    $measure = function (string $uri) use ($token): int {
        Auth::forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->withToken($token)->getJson($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $kelas10 = $seedBatch(10);
    $uris10 = [
        'LP-01' => "/api/v1/laporan/LP-01?kelas_id={$kelas10->id}&per_page=100",
        'LP-02' => "/api/v1/laporan/LP-02?kelas_id={$kelas10->id}&per_page=100",
        'LP-03' => "/api/v1/laporan/LP-03?kelas_id={$kelas10->id}&per_page=100",
        'LP-04' => "/api/v1/laporan/LP-04?kelas_id={$kelas10->id}&per_page=100",
        'LP-05' => '/api/v1/laporan/LP-05?per_page=100',
        'LP-06' => "/api/v1/laporan/LP-06?kelas_id={$kelas10->id}&per_page=100",
        'LP-07' => "/api/v1/laporan/LP-07?kelas_id={$kelas10->id}&per_page=100",
    ];
    $counts10 = array_map($measure, $uris10);

    $kelas100 = $seedBatch(100);
    $uris100 = [
        'LP-01' => "/api/v1/laporan/LP-01?kelas_id={$kelas100->id}&per_page=100",
        'LP-02' => "/api/v1/laporan/LP-02?kelas_id={$kelas100->id}&per_page=100",
        'LP-03' => "/api/v1/laporan/LP-03?kelas_id={$kelas100->id}&per_page=100",
        'LP-04' => "/api/v1/laporan/LP-04?kelas_id={$kelas100->id}&per_page=100",
        'LP-05' => '/api/v1/laporan/LP-05?per_page=100',
        'LP-06' => "/api/v1/laporan/LP-06?kelas_id={$kelas100->id}&per_page=100",
        'LP-07' => "/api/v1/laporan/LP-07?kelas_id={$kelas100->id}&per_page=100",
    ];
    $counts100 = array_map($measure, $uris100);

    foreach ($counts10 as $kode => $q10) {
        expect($counts100[$kode])->toBeLessThanOrEqual($q10 + 1);
    }
});

it('renders LP-08 in 1 A4 page and protects wali variant from IDOR and private counseling notes/staff names', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $pimpinan = fr11User(Role::Pimpinan, ['name' => 'Kyai Pimpinan']);
    $waliUser1 = fr11User(Role::Wali, ['name' => 'Bapak Wali 1']);
    $wali1 = Wali::factory()->for($waliUser1, 'user')->create();
    $waliUser2 = fr11User(Role::Wali, ['name' => 'Bapak Wali 2']);
    $wali2 = Wali::factory()->for($waliUser2, 'user')->create();

    $petugas = fr11User(Role::KepalaPengasuhan, ['name' => 'Ustadz Konselor Rahasia']);

    $ownSantri = Santri::factory()->for($wali1)->create(['nama' => 'Santri Satu']);
    $otherSantri = Santri::factory()->for($wali2)->create(['nama' => 'Santri Dua']);

    $keg = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Tahfidz]);
    Kehadiran::factory()->for($ownSantri)->for($keg, 'jenisKegiatan')->create(['tanggal' => '2026-12-05', 'status' => StatusKehadiran::Hadir]);
    Aktivitas::factory()->for($ownSantri)->for($keg, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-05',
        'detail' => ['surah' => 78, 'ayat_awal' => 1, 'ayat_akhir' => 10, 'nilai' => 88],
    ]);
    Perizinan::factory()->for($ownSantri)->create(['tgl_mulai' => '2026-12-06', 'tgl_rencana_kembali' => '2026-12-07', 'status' => StatusPerizinan::Kembali]);
    $jp = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Sedang, 'poin' => 15]);
    Pelanggaran::factory()->for($ownSantri)->for($jp, 'jenisPelanggaran')->create(['tanggal' => '2026-12-04', 'poin' => 15]);
    Pembinaan::factory()->for($ownSantri)->for($petugas, 'petugas')->create([
        'tanggal' => '2026-12-05',
        'catatan' => 'RAHASIA_CATATAN_PEMBINAAN',
        'status' => StatusPembinaan::Selesai,
    ]);
    $jt = JenisTagihan::factory()->create();
    Tagihan::factory()->for($ownSantri)->for($jt, 'jenisTagihan')->create(['nominal' => 250000, 'jatuh_tempo' => '2026-12-01', 'status' => StatusTagihan::Belum]);
    UangSakuTransaksi::factory()->for($ownSantri)->create(['tipe' => TipeUangSaku::Setor, 'jumlah' => 80000, 'tanggal' => '2026-12-05']);

    // Pengurus LP-08 PDF -> 1 page A4
    $pdfResp = $this->withToken(fr11Token($pimpinan))
        ->get("/api/v1/laporan/LP-08/export?santri_id={$ownSantri->id}&format=pdf&dari=2026-12-01&sampai=2026-12-31")
        ->assertOk();
    expect(substr($pdfResp->getContent(), 0, 4))->toBe('%PDF')
        ->and(fr11CountPdfPages($pdfResp->getContent()))->toBe(1);

    Auth::forgetGuards();
    $xlsxResp = $this->withToken(fr11Token($pimpinan))
        ->get("/api/v1/laporan/LP-08/export?santri_id={$ownSantri->id}&format=xlsx&dari=2026-12-01&sampai=2026-12-31")
        ->assertOk();
    $xlsxSheet = fr11LoadSpreadsheet($xlsxResp->getFile()->getContent())->getActiveSheet();
    expect($xlsxSheet->getCell('A3')->getValue())->toBe('Ringkasan Perkembangan Santri')
        ->and($xlsxSheet->getCell('A8')->getValue())->toBe('Bagian')
        ->and($xlsxSheet->getCell('A9')->getValue())->toBe('Profil');

    // Non-existent santri -> 404
    Auth::forgetGuards();
    $this->withToken(fr11Token($pimpinan))
        ->getJson('/api/v1/laporan/LP-08?santri_id=999999')
        ->assertNotFound();

    // Wali variant: other santri -> 404
    Auth::forgetGuards();
    $this->withToken(fr11Token($waliUser1))
        ->get("/api/v1/wali/santri/{$otherSantri->id}/ringkasan/export?format=pdf")
        ->assertNotFound();

    // Wali variant: own santri -> 200 PDF, 1 page, NO catatan pembinaan and NO nama petugas
    Auth::forgetGuards();
    $waliPdfResp = $this->withToken(fr11Token($waliUser1))
        ->get("/api/v1/wali/santri/{$ownSantri->id}/ringkasan/export?format=pdf&dari=2026-12-01&sampai=2026-12-31")
        ->assertOk();
    expect(substr($waliPdfResp->getContent(), 0, 4))->toBe('%PDF')
        ->and(fr11CountPdfPages($waliPdfResp->getContent()))->toBe(1);

    Auth::forgetGuards();
    $waliXlsxResp = $this->withToken(fr11Token($waliUser1))
        ->get("/api/v1/wali/santri/{$ownSantri->id}/ringkasan/export?format=xlsx&dari=2026-12-01&sampai=2026-12-31")
        ->assertOk();
    $waliXlsxSheet = fr11LoadSpreadsheet($waliXlsxResp->getFile()->getContent())->getActiveSheet();
    $waliXlsxContent = (string) json_encode($waliXlsxSheet->toArray());
    expect($waliXlsxSheet->getCell('A3')->getValue())->toBe('Ringkasan Perkembangan Santri')
        ->and($waliXlsxContent)->not->toContain('RAHASIA_CATATAN_PEMBINAAN')
        ->not->toContain('Ustadz Konselor Rahasia');

    $laporan = app(LaporanRegistry::class)->get('LP-08');
    $helper = app(LaporanMetadataHelper::class);
    $filter = ['santri_id' => $ownSantri->id, 'dari' => '2026-12-01', 'sampai' => '2026-12-31'];
    $waliHtml = view('laporan.pdf.ringkasan-santri', [
        'kop' => $helper->buildKop($laporan, $filter, $waliUser1->name),
        'ringkasan' => $laporan->total($filter, $pimpinan),
        'untukWali' => true,
        'helper' => $helper,
    ])->render();

    expect($waliHtml)->not->toContain('RAHASIA_CATATAN_PEMBINAAN')
        ->not->toContain('Ustadz Konselor Rahasia')
        ->toContain('Santri Satu');
});
