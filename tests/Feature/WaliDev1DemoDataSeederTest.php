<?php

use App\Enums\StatusPerizinan;
use App\Enums\StatusRaporMingguan;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Models\Aktivitas;
use App\Models\Kehadiran;
use App\Models\LencanaSantri;
use App\Models\Notifikasi;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\Perizinan;
use App\Models\RaporMingguan;
use App\Models\Santri;
use App\Models\StreakSantri;
use App\Models\Tagihan;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates complete finance and weekly report data for Wali Dev 1 only', function () {
    config(['app.admin.password' => 'DevelopmentSeed123!']);
    $this->travelTo('2026-12-17 12:00:00');

    $seeder = app(DevelopmentDataSeeder::class);
    $seeder->run();

    $wali = User::query()->where('email', 'wali.dev.1@example.test')->firstOrFail();
    $santris = Santri::query()->whereIn('nis', ['DEV-2026-001', 'DEV-2026-002'])->get();
    $tagihans = Tagihan::query()->whereIn('santri_id', $santris->modelKeys())->get();
    $notifications = Notifikasi::query()->where('user_id', $wali->id)->get();
    $raporsTerkirim = RaporMingguan::query()
        ->whereIn('santri_id', $santris->modelKeys())
        ->where('status', StatusRaporMingguan::Terkirim)
        ->orderBy('santri_id')
        ->get();
    $snapshot = $raporsTerkirim->first()?->data;

    expect($santris)->toHaveCount(2)
        ->and($tagihans)->toHaveCount(10)
        ->and($tagihans->where('status', StatusTagihan::Lunas))->toHaveCount(2)
        ->and($tagihans->where('status', StatusTagihan::Sebagian))->toHaveCount(2)
        ->and($tagihans->where('status', StatusTagihan::Belum))->toHaveCount(6)
        ->and($raporsTerkirim)->toHaveCount(2)
        ->and($raporsTerkirim->every(fn (RaporMingguan $rapor): bool => $rapor->data !== null
            && $rapor->data['tahfidz']['jumlah_setoran'] > 0
            && $rapor->data['kehadiran']['total_sesi_dicatat'] > 0
            && count($rapor->data['disiplin']['pelanggaran']) > 0
            && count($rapor->data['disiplin']['pembinaan_aktif']) > 0
            && $rapor->notifikasi_id !== null))->toBeTrue()
        ->and($snapshot['tahfidz']['jumlah_setoran'])->toBeGreaterThan(0)
        ->and($snapshot['kehadiran']['total_sesi_dicatat'])->toBeGreaterThan(0)
        ->and($snapshot['skor_karakter'])->toMatchArray([
            'tersedia' => true,
            'skor' => 92,
            'kategori' => 'Sangat Baik',
            'perubahan_dari_minggu_lalu' => 3,
            'pilar' => [
                'ibadah_harian' => 94,
                'kedisiplinan' => 90,
                'tahfidz' => 92,
                'kehadiran' => 92,
            ],
        ])
        ->and($raporsTerkirim->last()->data['skor_karakter'])->toMatchArray([
            'tersedia' => true,
            'skor' => 78,
            'kategori' => 'Baik',
            'perubahan_dari_minggu_lalu' => -2,
            'pilar' => [
                'ibadah_harian' => 80,
                'kedisiplinan' => 76,
                'tahfidz' => 78,
                'kehadiran' => 78,
            ],
        ])
        ->and($notifications->where('tipe', TipeNotifikasi::TagihanBaru))->toHaveCount(10)
        ->and($notifications->where('tipe', TipeNotifikasi::PembayaranDiterima))->toHaveCount(4)
        ->and($notifications->where('tipe', TipeNotifikasi::RaporMingguan))->toHaveCount(2)
        ->and($notifications->where('tipe', TipeNotifikasi::TagihanH3)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::TagihanLewatTempo)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::KehadiranAlpa)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::PerizinanDiajukan)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::PelanggaranBaru)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::PembinaanBaru)->isNotEmpty())->toBeTrue()
        ->and($notifications->where('tipe', TipeNotifikasi::UangSakuTransaksi)->isNotEmpty())->toBeTrue()
        ->and(Tagihan::query()->count())->toBe(10);

    foreach ($santris as $santri) {
        expect(Aktivitas::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(5)
            ->and(Kehadiran::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(14)
            ->and(Perizinan::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(3)
            ->and(Pelanggaran::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(3)
            ->and(Pembinaan::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(2)
            ->and(UangSakuTransaksi::query()->where('santri_id', $santri->id)->count())->toBeGreaterThanOrEqual(3)
            ->and(StreakSantri::query()->where('santri_id', $santri->id)->exists())->toBeTrue();
    }

    expect(Perizinan::query()->whereIn('santri_id', $santris->modelKeys())
        ->where('status', StatusPerizinan::Ditolak)->count())->toBe(2)
        ->and(StreakSantri::query()->where('santri_id', $santris->firstWhere('nis', 'DEV-2026-001')->id)
            ->value('streak_terpanjang'))->toBeGreaterThanOrEqual(7)
        ->and(LencanaSantri::query()->where('santri_id', $santris->firstWhere('nis', 'DEV-2026-001')->id)
            ->where('ambang', 7)->exists())->toBeTrue();

    $seeder->run();

    expect(Tagihan::query()->count())->toBe(10)
        ->and(Notifikasi::query()->where('user_id', $wali->id)->count())->toBe($notifications->count())
        ->and(RaporMingguan::query()->where('status', StatusRaporMingguan::Terkirim)->count())->toBe(2);
});

it('creates a new scored report without changing an older sent snapshot missing pillars', function () {
    config(['app.admin.password' => 'DevelopmentSeed123!']);
    $this->travelTo('2026-12-17 12:00:00');

    $seeder = app(DevelopmentDataSeeder::class);
    $seeder->run();

    $santri = Santri::query()->where('nis', 'DEV-2026-001')->firstOrFail();
    $olderRapor = RaporMingguan::query()
        ->where('santri_id', $santri->id)
        ->where('periode_selesai', '2026-12-18')
        ->firstOrFail();
    $legacySnapshot = $olderRapor->data;
    unset($legacySnapshot['skor_karakter']['pilar']);
    $olderRapor->update(['data' => $legacySnapshot]);

    $seeder->run();

    $latestRapor = RaporMingguan::query()
        ->where('santri_id', $santri->id)
        ->where('status', StatusRaporMingguan::Terkirim)
        ->orderByDesc('periode_selesai')
        ->firstOrFail();

    expect($olderRapor->fresh()->data['skor_karakter'])->not->toHaveKey('pilar')
        ->and($latestRapor->periode_selesai)->toBe('2026-12-25')
        ->and($latestRapor->data['skor_karakter']['pilar'])->toHaveCount(4)
        ->and(RaporMingguan::query()->where('santri_id', $santri->id)
            ->where('status', StatusRaporMingguan::Terkirim)->count())->toBe(2);

    $seeder->run();

    expect(RaporMingguan::query()->where('santri_id', $santri->id)
        ->where('status', StatusRaporMingguan::Terkirim)->count())->toBe(2);
});
