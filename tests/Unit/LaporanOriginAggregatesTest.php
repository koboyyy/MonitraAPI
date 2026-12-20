<?php

use App\Enums\KategoriKegiatan;
use App\Enums\KategoriPelanggaran;
use App\Enums\MetodePembayaran;
use App\Enums\Role;
use App\Enums\StatusPembinaan;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeUangSaku;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\JenisPelanggaran;
use App\Models\JenisTagihan;
use App\Models\Kelas;
use App\Models\Pelanggaran;
use App\Models\Pembayaran;
use App\Models\Pembinaan;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Services\AktivitasService;
use App\Services\PelanggaranService;
use App\Services\PembayaranService;
use App\Services\PembinaanService;
use App\Services\PerizinanService;
use App\Services\PoinService;
use App\Services\TagihanService;
use App\Services\UangSakuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('computes UangSakuService::saldoPadaTanggal exactly on date boundaries excluding void', function () {
    $santri = Santri::factory()->create();

    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => TipeUangSaku::Setor,
        'jumlah' => 100000,
        'tanggal' => '2026-11-30',
        'is_void' => false,
    ]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => TipeUangSaku::Tarik,
        'jumlah' => 25000,
        'tanggal' => '2026-11-30',
        'is_void' => false,
    ]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => TipeUangSaku::Tarik,
        'jumlah' => 50000,
        'tanggal' => '2026-11-30',
        'is_void' => true,
    ]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => TipeUangSaku::Setor,
        'jumlah' => 40000,
        'tanggal' => '2026-12-01',
        'is_void' => false,
    ]);

    $service = app(UangSakuService::class);

    expect($service->saldoPadaTanggal($santri->id, Carbon::parse('2026-11-29')))->toBe(0)
        ->and($service->saldoPadaTanggal($santri->id, Carbon::parse('2026-11-30')))->toBe(75000)
        ->and($service->saldoPadaTanggal($santri->id, Carbon::parse('2026-12-01')))->toBe(115000);
});

it('buckets PembayaranService::rekapPenerimaan daily and monthly in PHP excluding void and cancelled tagihan', function () {
    $santri = Santri::factory()->create();
    $spp = JenisTagihan::factory()->create(['nama' => 'SPP']);
    $daftarUlang = JenisTagihan::factory()->create(['nama' => 'Daftar Ulang']);

    $t1 = Tagihan::factory()->for($santri)->for($spp, 'jenisTagihan')->create(['nominal' => 500000, 'status' => StatusTagihan::Sebagian]);
    $t2 = Tagihan::factory()->for($santri)->for($daftarUlang, 'jenisTagihan')->create(['nominal' => 300000, 'status' => StatusTagihan::Lunas]);
    $tBatal = Tagihan::factory()->for($santri)->for($spp, 'jenisTagihan')->create(['nominal' => 200000, 'status' => StatusTagihan::Dibatalkan]);

    Pembayaran::factory()->for($t1)->create(['tgl_bayar' => '2026-11-30', 'jumlah' => 100000, 'metode' => MetodePembayaran::Tunai, 'is_void' => false]);
    Pembayaran::factory()->for($t1)->create(['tgl_bayar' => '2026-12-01', 'jumlah' => 150000, 'metode' => MetodePembayaran::Transfer, 'is_void' => false]);
    Pembayaran::factory()->for($t2)->create(['tgl_bayar' => '2026-12-01', 'jumlah' => 300000, 'metode' => MetodePembayaran::Tunai, 'is_void' => false]);
    Pembayaran::factory()->for($t1)->create(['tgl_bayar' => '2026-12-01', 'jumlah' => 99999, 'metode' => MetodePembayaran::Tunai, 'is_void' => true]);
    Pembayaran::factory()->for($tBatal)->create(['tgl_bayar' => '2026-12-01', 'jumlah' => 50000, 'metode' => MetodePembayaran::Tunai, 'is_void' => false]);

    $service = app(PembayaranService::class);
    $harian = $service->rekapPenerimaan(Carbon::parse('2026-11-30'), Carbon::parse('2026-12-05'), 'harian');
    $bulanan = $service->rekapPenerimaan(Carbon::parse('2026-11-30'), Carbon::parse('2026-12-05'), 'bulanan');

    expect($harian['baris'])->toBe([
        ['periode_label' => '2026-11-30', 'jumlah_transaksi' => 1, 'total' => 100000],
        ['periode_label' => '2026-12-01', 'jumlah_transaksi' => 2, 'total' => 450000],
    ])
        ->and($harian['total']['total'])->toBe(550000)
        ->and($harian['total']['per_metode'])->toBe(['tunai' => 400000, 'transfer' => 150000, 'qris' => 0])
        ->and($bulanan['baris'])->toBe([
            ['periode_label' => '2026-11', 'jumlah_transaksi' => 1, 'total' => 100000],
            ['periode_label' => '2026-12', 'jumlah_transaksi' => 2, 'total' => 450000],
        ]);
});

it('computes PoinService range points and Pelanggaran/Pembinaan aggregates per santri', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $santri = Santri::factory()->create();
    $ringan = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Ringan, 'poin' => 10]);
    $berat = JenisPelanggaran::factory()->create(['kategori' => KategoriPelanggaran::Berat, 'poin' => 50]);

    Pelanggaran::factory()->for($santri)->for($ringan, 'jenisPelanggaran')->create(['tanggal' => '2026-11-20', 'poin' => 10]);
    Pelanggaran::factory()->for($santri)->for($berat, 'jenisPelanggaran')->create(['tanggal' => '2026-12-05', 'poin' => 50]);
    Pelanggaran::factory()->for($santri)->for($ringan, 'jenisPelanggaran')->create(['tanggal' => '2026-12-08', 'poin' => 10]);

    Pembinaan::factory()->for($santri)->create(['tanggal' => '2026-12-06', 'status' => StatusPembinaan::Direncanakan]);
    Pembinaan::factory()->for($santri)->create(['tanggal' => '2026-12-09', 'status' => StatusPembinaan::Selesai]);

    $dari = Carbon::parse('2026-12-01');
    $sampai = Carbon::parse('2026-12-31');

    expect(app(PoinService::class)->totalPoinRentang($santri->id, $dari, $sampai))->toBe(60)
        ->and(app(PelanggaranService::class)->rekapPerSantriPeriode($dari, $sampai, $admin)[$santri->id])->toBe([
            'ringan' => 1,
            'sedang' => 0,
            'berat' => 1,
            'total_pelanggaran' => 2,
        ])
        ->and(app(PembinaanService::class)->rekapPerSantriPeriode($dari, $sampai, $admin)[$santri->id])->toBe([
            'jumlah_pembinaan' => 2,
            'status_terakhir_pembinaan' => 'selesai',
        ]);
});

it('computes AktivitasService, PerizinanService, and TagihanService report aggregates accurately', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $kelas = Kelas::factory()->create(['nama' => '7A']);
    $santri = Santri::factory()->for($kelas)->create(['status' => StatusSantri::Aktif]);

    $tahfidz = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Tahfidz]);
    $ibadah = JenisKegiatan::factory()->create(['kategori' => KategoriKegiatan::Ibadah]);

    Aktivitas::factory()->for($santri)->for($tahfidz, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'detail' => ['surah' => 78, 'ayat_awal' => 1, 'ayat_akhir' => 10, 'nilai' => 80],
    ]);
    Aktivitas::factory()->for($santri)->for($tahfidz, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-03',
        'detail' => ['surah' => 78, 'ayat_awal' => 11, 'ayat_akhir' => 15, 'nilai' => 90],
    ]);
    Aktivitas::factory()->for($santri)->for($ibadah, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-03',
        'detail' => null,
    ]);

    $aktivitasRekap = app(AktivitasService::class)->rekapLaporan(['dari' => '2026-12-01', 'sampai' => '2026-12-31'], $admin);
    expect($aktivitasRekap['baris'][0]['jumlah_setoran_tahfidz'])->toBe(2)
        ->and($aktivitasRekap['baris'][0]['total_ayat'])->toBe(15)
        ->and($aktivitasRekap['baris'][0]['rata_nilai_tahfidz'])->toBe(85.0)
        ->and($aktivitasRekap['baris'][0]['ibadah'])->toBe(1);

    $diajukanOleh = User::factory()->create(['name' => 'Pengaju Tes']);
    Perizinan::factory()->for($santri)->create([
        'tgl_mulai' => '2026-12-01',
        'tgl_rencana_kembali' => '2026-12-03',
        'mulai_pada' => '2026-12-01 00:00:00',
        'selesai_pada' => '2026-12-03 23:59:59',
        'tgl_kembali_aktual' => '2026-12-05 10:00:00',
        'diajukan_oleh' => $diajukanOleh->id,
        'status' => StatusPerizinan::TerlambatKembali,
    ]);

    $izinRows = app(PerizinanService::class)->rekapLaporan(['dari' => '2026-12-01', 'sampai' => '2026-12-31'], $admin)->all();
    expect($izinRows)->toHaveCount(1)
        ->and($izinRows[0]['mulai_pada'])->toBe('2026-12-01T00:00:00+07:00')
        ->and($izinRows[0]['selesai_pada'])->toBe('2026-12-03T23:59:59+07:00')
        ->and($izinRows[0]['diajukan_oleh'])->toBe('Pengaju Tes')
        ->and($izinRows[0]['status'])->toBe('disetujui')
        ->and($izinRows[0]['realisasi'])->toBe('terlambat_kembali')
        ->and($izinRows[0]['terlambat_menit'])->toBeGreaterThan(0);

    $jenisTagihan = JenisTagihan::factory()->create(['nama' => 'SPP']);
    $tagihan = Tagihan::factory()->for($santri)->for($jenisTagihan, 'jenisTagihan')->create([
        'nominal' => 500000,
        'jatuh_tempo' => '2026-12-05',
        'status' => StatusTagihan::Sebagian,
    ]);
    Pembayaran::factory()->for($tagihan)->create(['jumlah' => 200000, 'is_void' => false]);

    $tunggakanRows = app(TagihanService::class)->daftarTunggakanLaporan([], Carbon::parse('2026-12-10'))->all();
    expect($tunggakanRows)->toHaveCount(1)
        ->and($tunggakanRows[0]['sisa'])->toBe(300000)
        ->and($tunggakanRows[0]['hari_terlambat'])->toBe(5);
});
