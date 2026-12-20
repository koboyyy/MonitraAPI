<?php

use App\Enums\JenisPembinaan;
use App\Enums\KategoriPelanggaran;
use App\Enums\Role;
use App\Enums\StatusPembinaan;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Models\AmbangPoin;
use App\Models\Asrama;
use App\Models\AuditLog;
use App\Models\JenisPelanggaran;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Pelanggaran;
use App\Models\Pembinaan;
use App\Models\PenutupanPeringatan;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\NotifyService;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

function fr06User(Role $role): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr06Token(User $user): string
{
    return $user->createToken('fr06-test', ['access'])->plainTextToken;
}

/**
 * @return array{santri: Santri, wali: Wali, kelas: Kelas, asrama: Asrama}
 */
function fr06Santri(array $attributes = []): array
{
    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();
    $wali = Wali::factory()->create();
    $santri = Santri::factory()
        ->for($kelas)
        ->for($asrama)
        ->for($wali)
        ->create($attributes);

    return [
        'santri' => $santri,
        'wali' => $wali,
        'kelas' => $kelas,
        'asrama' => $asrama,
    ];
}

it('AC-06.1 preserves historical violation points when master points change and uses new points for new records', function () {
    Carbon::setTestNow(Carbon::create(2026, 8, 15, 10, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $headToken = fr06Token($kepala);
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create([
        'nama' => 'Terlambat Shalat Jamaah',
        'kategori' => KategoriPelanggaran::Ringan,
        'poin' => 5,
        'is_active' => true,
    ]);

    $first = $this->withToken($headToken)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-08-15',
        'deskripsi' => 'Terlambat 10 menit.',
    ])->assertCreated()
        ->assertJsonPath('data.poin', 5);

    $firstId = $first->json('data.id');

    Auth::forgetGuards();
    $this->withToken($headToken)->putJson("/api/v1/jenis-pelanggaran/{$jenis->id}", [
        'poin' => 15,
    ])->assertOk()
        ->assertJsonPath('data.poin', 15);

    Auth::forgetGuards();
    $second = $this->withToken($headToken)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-08-15',
        'deskripsi' => 'Terlambat lagi.',
    ])->assertCreated()
        ->assertJsonPath('data.poin', 15);

    expect(Pelanggaran::query()->findOrFail($firstId)->poin)->toBe(5)
        ->and(Pelanggaran::query()->findOrFail($second->json('data.id'))->poin)->toBe(15);

    // Updating description only keeps original snapshot points; changing jenis copies new jenis points.
    $jenisLain = JenisPelanggaran::factory()->create([
        'nama' => 'Keluar Tanpa Izin',
        'kategori' => KategoriPelanggaran::Berat,
        'poin' => 30,
        'is_active' => true,
    ]);

    Auth::forgetGuards();
    $this->withToken($headToken)->putJson("/api/v1/pelanggaran/{$firstId}", [
        'deskripsi' => 'Keterangan diperbarui.',
    ])->assertOk()
        ->assertJsonPath('data.poin', 5);

    Auth::forgetGuards();
    $this->withToken($headToken)->putJson("/api/v1/pelanggaran/{$firstId}", [
        'jenis_pelanggaran_id' => $jenisLain->id,
    ])->assertOk()
        ->assertJsonPath('data.poin', 30);
});

it('AC-06.2 calculates total points within the academic year boundary (30 Jun vs 1 Jul)', function () {
    $admin = fr06User(Role::Admin);
    $token = fr06Token($admin);
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);

    // Previous academic year (2025: 2025-07-01 .. 2026-06-30)
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-06-30',
        'poin' => 12,
        'dicatat_oleh' => $admin->id,
    ]);
    // Current academic year (2026: 2026-07-01 .. 2027-06-30)
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-07-01',
        'poin' => 10,
        'dicatat_oleh' => $admin->id,
    ]);
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-11-10',
        'poin' => 15,
        'dicatat_oleh' => $admin->id,
    ]);

    // On 2026-06-30 (academic year 2025) -> only 2025-07-01..2026-06-30 counts = 12
    Carbon::setTestNow(Carbon::create(2026, 6, 30, 23, 0, 0, 'Asia/Jakarta'));
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin")
        ->assertOk()
        ->assertJsonPath('data.tahun_ajaran', 2025)
        ->assertJsonPath('data.periode.mulai', '2025-07-01')
        ->assertJsonPath('data.periode.selesai', '2026-06-30')
        ->assertJsonPath('data.total_poin', 12)
        ->assertJsonPath('data.jumlah_pelanggaran', 1);

    // On 2026-07-01 (academic year 2026) -> 2026-07-01..2027-06-30 counts = 25
    Carbon::setTestNow(Carbon::create(2026, 7, 1, 0, 5, 0, 'Asia/Jakarta'));
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin")
        ->assertOk()
        ->assertJsonPath('data.tahun_ajaran', 2026)
        ->assertJsonPath('data.periode.mulai', '2026-07-01')
        ->assertJsonPath('data.periode.selesai', '2027-06-30')
        ->assertJsonPath('data.total_poin', 25)
        ->assertJsonPath('data.jumlah_pelanggaran', 2);

    // Explicit ?tahun_ajaran=2025 while test date is in 2026-07-01
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin?tahun_ajaran=2025")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 12)
        ->assertJsonPath('data.jumlah_pelanggaran', 1);

    // Check FR-02 santri ringkasan pelanggaran block
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.pelanggaran.total_poin', 25)
        ->assertJsonPath('data.ringkasan.pelanggaran.jumlah_pelanggaran', 2)
        ->assertJsonPath('data.ringkasan.pelanggaran.perlu_pembinaan', false);
});

it('AC-06.3 flags santri exceeding threshold with highest reached recommendation', function (
    array $thresholds,
    int $points,
    bool $shouldFlag,
    ?string $expectedTindakan,
) {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create(['poin' => $points]);

    foreach ($thresholds as $index => [$min, $tindakan]) {
        AmbangPoin::factory()->create([
            'poin_min' => $min,
            'tindakan_disarankan' => $tindakan,
            'urutan' => $index + 1,
        ]);
    }

    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-10',
        'poin' => $points,
        'dicatat_oleh' => $kepala->id,
    ]);

    $response = $this->withToken(fr06Token($kepala))
        ->getJson('/api/v1/disiplin/perlu-pembinaan')
        ->assertOk();

    if (! $shouldFlag) {
        $response->assertJsonCount(0, 'data');

        return;
    }

    $response->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.santri.id', $santri->id)
        ->assertJsonPath('data.0.total_poin', $points)
        ->assertJsonPath('data.0.tindakan_disarankan', $expectedTindakan);
})->with([
    'di bawah semua ambang' => [[[25, 'Teguran'], [50, 'Panggilan wali']], 20, false, null],
    'tepat pada ambang pertama' => [[[25, 'Teguran'], [50, 'Panggilan wali']], 25, true, 'Teguran'],
    'di atas dua ambang' => [[[25, 'Teguran'], [50, 'Panggilan wali']], 60, true, 'Panggilan wali'],
    'tanpa ambang terkonfigurasi' => [[], 100, false, null],
]);

it('AC-06.3b clears flag after pembinaan on or after last violation and re-flags on new violation', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 15, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $data = fr06Santri();
    $santri = $data['santri'];
    $otherData = fr06Santri();

    AmbangPoin::factory()->create([
        'poin_min' => 20,
        'tindakan_disarankan' => 'Konseling',
        'urutan' => 1,
    ]);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 25]);

    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-10',
        'poin' => 25,
        'dicatat_oleh' => $kepala->id,
    ]);

    // Filter kelas_id and asrama_id work
    $this->withToken($token)
        ->getJson("/api/v1/disiplin/perlu-pembinaan?kelas_id={$otherData['kelas']->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    Auth::forgetGuards();
    $this->withToken($token)
        ->getJson("/api/v1/disiplin/perlu-pembinaan?kelas_id={$data['kelas']->id}&asrama_id={$data['asrama']->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Create pembinaan on same day (2026-09-10) -> clears flag
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santri->id,
        'jenis' => JenisPembinaan::Konseling->value,
        'tanggal' => '2026-09-10',
        'catatan' => 'Sudah konseling awal.',
        'status' => StatusPembinaan::Direncanakan->value,
    ])->assertCreated();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/disiplin/perlu-pembinaan')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // New violation after pembinaan -> re-flags santri
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-12',
        'poin' => 25,
        'dicatat_oleh' => $kepala->id,
    ]);

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/disiplin/perlu-pembinaan')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.total_poin', 50);
});

it('AC-06.8 closes the warning separately from pembinaan and reopens it when points change', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 15, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $santriData = fr06Santri();
    $santri = $santriData['santri'];
    $ambang = AmbangPoin::factory()->create([
        'poin_min' => 20,
        'tindakan_disarankan' => 'Konseling',
        'urutan' => 1,
    ]);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 25]);
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-10',
        'poin' => 25,
        'dicatat_oleh' => $kepala->id,
    ]);

    $planned = $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santri->id,
        'jenis' => JenisPembinaan::Peringatan->value,
        'tanggal' => '2026-09-10',
        'status' => StatusPembinaan::Direncanakan->value,
    ])->assertCreated();

    expect($planned->json('data.status'))->toBe('direncanakan');

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 25)
        ->assertJsonPath('data.status_peringatan', 'aktif');

    Auth::forgetGuards();
    $closed = $this->withToken($token)
        ->postJson("/api/v1/santri/{$santri->id}/peringatan/tutup?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 25)
        ->assertJsonPath('data.status_peringatan', 'ditutup')
        ->assertJsonPath('data.perlu_pembinaan', false);

    expect($closed->json('data.ambang_tercapai.id'))->toBe($ambang->id);

    Auth::forgetGuards();
    $this->withToken(fr06Token($santriData['wali']->user))
        ->getJson("/api/v1/wali/santri/{$santri->id}/poin?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 25)
        ->assertJsonPath('data.status_peringatan', 'ditutup');

    $closure = PenutupanPeringatan::query()
        ->where('santri_id', $santri->id)
        ->where('tahun_ajaran', 2026)
        ->firstOrFail();

    $this->assertDatabaseHas('penutupan_peringatan', [
        'id' => $closure->id,
        'poin_snapshot' => 25,
        'ambang_poin_id' => $ambang->id,
        'ditutup_oleh' => $kepala->id,
    ]);
    expect(AuditLog::query()
        ->where('entitas', 'status_peringatan')
        ->where('entitas_id', (string) $closure->id)
        ->where('aksi', 'close')
        ->count())->toBe(1);

    $ambang->update(['poin_min' => 21]);

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 25)
        ->assertJsonPath('data.status_peringatan', 'aktif');

    Auth::forgetGuards();
    $this->withToken($token)
        ->postJson("/api/v1/santri/{$santri->id}/peringatan/tutup?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.status_peringatan', 'ditutup');

    expect(AuditLog::query()
        ->where('entitas', 'status_peringatan')
        ->where('entitas_id', (string) $closure->id)
        ->where('aksi', 'close')
        ->count())->toBe(2);

    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-12',
        'poin' => 5,
        'dicatat_oleh' => $kepala->id,
    ]);

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/poin?tahun_ajaran=2026")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 30)
        ->assertJsonPath('data.status_peringatan', 'aktif');

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/disiplin/perlu-pembinaan')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status_peringatan', 'aktif');
});

it('AC-06.8 returns 401 without authentication and 403 to roles that cannot close warnings', function () {
    $admin = fr06User(Role::Admin);
    $santri = fr06Santri()['santri'];
    AmbangPoin::factory()->create([
        'poin_min' => 20,
        'tindakan_disarankan' => 'Konseling',
        'urutan' => 1,
    ]);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 25]);
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-10',
        'poin' => 25,
    ]);
    $url = "/api/v1/santri/{$santri->id}/peringatan/tutup?tahun_ajaran=2026";

    $this->postJson($url)->assertUnauthorized();

    Auth::forgetGuards();
    $this->withToken(fr06Token($admin))->postJson($url)->assertForbidden();

    expect(PenutupanPeringatan::query()->count())->toBe(0);
});

it('AC-06.8 returns 409 when points have not reached a warning threshold', function () {
    $kepala = fr06User(Role::KepalaPengasuhan);
    $santri = fr06Santri()['santri'];
    AmbangPoin::factory()->create([
        'poin_min' => 20,
        'tindakan_disarankan' => 'Konseling',
        'urutan' => 1,
    ]);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);
    Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-10',
        'poin' => 10,
    ]);

    $this->withToken(fr06Token($kepala))
        ->postJson("/api/v1/santri/{$santri->id}/peringatan/tutup?tahun_ajaran=2026")
        ->assertConflict()
        ->assertJsonPath('error.message', 'Tidak ada peringatan aktif karena poin belum mencapai ambang.');

    expect(PenutupanPeringatan::query()->count())->toBe(0);
});

it('AC-06.4 restricts ustadz to assigned santri and forbids ustadz PUT/DELETE', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $ustadzUser = fr06User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $inClass = Kelas::factory()->create();
    $inAsrama = Asrama::factory()->create(['musyrif_id' => $ustadz->id]);
    $ustadz->kelas()->attach($inClass->id);

    $ownedByKelas = Santri::factory()->for($inClass)->create();
    $ownedByAsrama = Santri::factory()->for($inAsrama)->create();
    $outsideSantri = fr06Santri()['santri'];

    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);
    $outsideViolation = Pelanggaran::factory()->for($outsideSantri)->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-09',
        'poin' => 10,
    ]);
    $outsidePembinaan = Pembinaan::factory()->for($outsideSantri)->create(['tanggal' => '2026-09-09']);

    $token = fr06Token($ustadzUser);

    // Allowed POST for santri in kelas and asrama binaan
    $createdPelanggaran = $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $ownedByKelas->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Pelanggaran santri kelas binaan.',
    ])->assertCreated();

    Auth::forgetGuards();
    $createdPembinaan = $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $ownedByAsrama->id,
        'jenis' => 'teguran',
        'tanggal' => '2026-09-10',
    ])->assertCreated();

    // Outside scope POST -> 403
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $outsideSantri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Di luar binaan.',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $outsideSantri->id,
        'jenis' => 'teguran',
        'tanggal' => '2026-09-10',
    ])->assertForbidden();

    // Outside scope detail/poin/riwayat -> 404
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/pelanggaran/{$outsideViolation->id}")->assertNotFound();
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/pembinaan/{$outsidePembinaan->id}")->assertNotFound();
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$outsideSantri->id}/poin")->assertNotFound();
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/santri/{$outsideSantri->id}/riwayat-disiplin")->assertNotFound();

    // Ustadz cannot PUT or DELETE pelanggaran or pembinaan -> 403
    $pelId = $createdPelanggaran->json('data.id');
    $pemId = $createdPembinaan->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/pelanggaran/{$pelId}", ['deskripsi' => 'Ubah'])->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/pelanggaran/{$pelId}")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/pembinaan/{$pemId}", ['status' => 'selesai'])->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/pembinaan/{$pemId}")->assertForbidden();
});

it('AC-06.5 returns 409 when deleting pelanggaran that has pembinaan and deletes standalone pelanggaran', function () {
    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);

    $withPembinaan = Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create(['poin' => 10]);
    Pembinaan::factory()->for($santri)->create(['pelanggaran_id' => $withPembinaan->id]);

    $standalone = Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create(['poin' => 10]);

    $this->withToken($token)->deleteJson("/api/v1/pelanggaran/{$withPembinaan->id}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    expect(Pelanggaran::query()->whereKey($withPembinaan->id)->exists())->toBeTrue();

    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/pelanggaran/{$standalone->id}")
        ->assertNoContent();

    expect(Pelanggaran::query()->whereKey($standalone->id)->exists())->toBeFalse();
});

it('AC-06.6 sends exactly one notification and audit log on pelanggaran/pembinaan and keeps records if notify fails', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $target = fr06Santri();
    $other = fr06Santri();
    $santri = $target['santri'];
    $waliUser = $target['wali']->user;
    $otherWaliUser = $other['wali']->user;

    $jenis = JenisPelanggaran::factory()->create([
        'nama' => 'Merokok di Asrama',
        'kategori' => KategoriPelanggaran::Berat,
        'poin' => 40,
    ]);

    $pelRes = $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Kedapatan membawa rokok.',
    ])->assertCreated();

    $pelId = $pelRes->json('data.id');

    $notif = Notifikasi::query()->where('tipe', TipeNotifikasi::PelanggaranBaru)->get();
    expect($notif)->toHaveCount(1)
        ->and($notif->first()->user_id)->toBe($waliUser->id)
        ->and($notif->first()->ref_type)->toBe('pelanggaran')
        ->and($notif->first()->ref_id)->toBe($pelId)
        ->and($notif->first()->judul.' '.$notif->first()->isi)->toContain('Merokok di Asrama')
        ->and($notif->first()->judul.' '.$notif->first()->isi)->toContain('berat')
        ->and($notif->first()->judul.' '.$notif->first()->isi)->toContain('10/09/2026')
        ->and(Notifikasi::query()->where('user_id', $otherWaliUser->id)->count())->toBe(0);

    expect(AuditLog::query()->where('entitas', 'pelanggaran')->where('entitas_id', (string) $pelId)->where('aksi', 'create')->count())->toBe(1);

    // Pembinaan creation -> 1 notification WITHOUT catatan content
    $secretNote = 'Catatan konseling sangat rahasia XYZ123';
    Auth::forgetGuards();
    $pemRes = $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santri->id,
        'pelanggaran_id' => $pelId,
        'jenis' => 'konseling',
        'tanggal' => '2026-09-10',
        'catatan' => $secretNote,
    ])->assertCreated();

    $pemId = $pemRes->json('data.id');
    $pemNotifs = Notifikasi::query()->where('tipe', TipeNotifikasi::PembinaanBaru)->get();
    expect($pemNotifs)->toHaveCount(1)
        ->and($pemNotifs->first()->user_id)->toBe($waliUser->id)
        ->and($pemNotifs->first()->ref_type)->toBe('pembinaan')
        ->and($pemNotifs->first()->ref_id)->toBe($pemId)
        ->and($pemNotifs->first()->judul.' '.$pemNotifs->first()->isi)->not->toContain($secretNote);

    expect(AuditLog::query()->where('entitas', 'pembinaan')->where('entitas_id', (string) $pemId)->where('aksi', 'create')->count())->toBe(1);
});

it('AC-06.6 keeps violation and coaching records when NotifyService throws', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create([
        'nama' => 'Merokok di Asrama',
        'kategori' => KategoriPelanggaran::Berat,
        'poin' => 40,
    ]);

    $this->mock(NotifyService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('notify')->twice()->andThrow(new RuntimeException('FCM down'));
    });

    $pelRes = $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Tetap tersimpan walau notif gagal.',
    ])->assertCreated();

    Auth::forgetGuards();
    $pemRes = $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santri->id,
        'pelanggaran_id' => $pelRes->json('data.id'),
        'jenis' => 'teguran',
        'tanggal' => '2026-09-10',
    ])->assertCreated();

    expect(Pelanggaran::query()->whereKey($pelRes->json('data.id'))->exists())->toBeTrue()
        ->and(Pembinaan::query()->whereKey($pemRes->json('data.id'))->exists())->toBeTrue();
});

it('AC-06.7 enforces wali ownership (404 on other santri), hides catatan & petugas, and forbids staff routes (403)', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $mine = fr06Santri();
    $other = fr06Santri();
    $waliUser = $mine['wali']->user;
    $waliToken = fr06Token($waliUser);

    $jenis = JenisPelanggaran::factory()->create(['poin' => 20]);
    AmbangPoin::factory()->create(['poin_min' => 15, 'tindakan_disarankan' => 'Teguran lisan', 'urutan' => 1]);

    $pelanggaran = Pelanggaran::factory()->for($mine['santri'])->for($jenis, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-09',
        'poin' => 20,
        'dicatat_oleh' => $kepala->id,
    ]);
    Pembinaan::factory()->for($mine['santri'])->create([
        'pelanggaran_id' => $pelanggaran->id,
        'jenis' => JenisPembinaan::Konseling,
        'tanggal' => '2026-09-10',
        'catatan' => 'Catatan internal rahasia wali tidak boleh lihat',
        'petugas_id' => $kepala->id,
        'status' => StatusPembinaan::Direncanakan,
    ]);

    // Owned child endpoints succeed and enforce privacy
    $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$mine['santri']->id}/pelanggaran")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.dicatat_oleh')
        ->assertJsonMissingPath('data.0.pencatat');

    Auth::forgetGuards();
    $pemRes = $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$mine['santri']->id}/pembinaan")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.catatan')
        ->assertJsonMissingPath('data.0.petugas_id')
        ->assertJsonMissingPath('data.0.petugas');

    expect($pemRes->json('data.0'))->not->toHaveKeys(['catatan', 'petugas_id', 'petugas']);

    Auth::forgetGuards();
    $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$mine['santri']->id}/poin")
        ->assertOk()
        ->assertJsonPath('data.total_poin', 20)
        ->assertJsonPath('data.tindakan_disarankan', 'Teguran lisan')
        ->assertJsonPath('data.status_peringatan', 'aktif')
        ->assertJsonPath('data.perlu_pembinaan', false);

    // Other wali child -> 404
    foreach (['pelanggaran', 'pembinaan', 'poin'] as $suffix) {
        Auth::forgetGuards();
        $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$other['santri']->id}/{$suffix}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // Wali on staff routes -> 403
    foreach ([
        ['GET', '/api/v1/jenis-pelanggaran'],
        ['GET', '/api/v1/pelanggaran'],
        ['GET', '/api/v1/pembinaan'],
        ['GET', '/api/v1/ambang-poin'],
        ['GET', '/api/v1/disiplin/perlu-pembinaan'],
        ['GET', "/api/v1/santri/{$mine['santri']->id}/poin"],
        ['GET', "/api/v1/santri/{$mine['santri']->id}/riwayat-disiplin"],
    ] as [$method, $uri]) {
        Auth::forgetGuards();
        $this->withToken($waliToken)->json($method, $uri)->assertForbidden();
    }
});

it('enforces the FR-06 role matrix across bendahara, admin, pimpinan, kepala_pengasuhan, and ustadz', function () {
    $santri = fr06Santri()['santri'];
    $jenis = JenisPelanggaran::factory()->create();
    $pelanggaran = Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create();
    $pembinaan = Pembinaan::factory()->for($santri)->create();
    $ambang = AmbangPoin::factory()->create(['poin_min' => 25, 'urutan' => 1]);

    // Bendahara -> 403 everywhere
    $bendahara = fr06User(Role::Bendahara);
    $benToken = fr06Token($bendahara);
    foreach ([
        ['GET', '/api/v1/jenis-pelanggaran'],
        ['POST', '/api/v1/jenis-pelanggaran'],
        ['GET', '/api/v1/pelanggaran'],
        ['POST', '/api/v1/pelanggaran'],
        ['GET', '/api/v1/pembinaan'],
        ['POST', '/api/v1/pembinaan'],
        ['GET', '/api/v1/ambang-poin'],
        ['POST', '/api/v1/ambang-poin'],
        ['GET', "/api/v1/santri/{$santri->id}/poin"],
        ['GET', "/api/v1/santri/{$santri->id}/riwayat-disiplin"],
        ['GET', '/api/v1/disiplin/perlu-pembinaan'],
    ] as [$method, $uri]) {
        Auth::forgetGuards();
        $this->withToken($benToken)->json($method, $uri)->assertForbidden();
    }

    // Admin -> read all, write ONLY ambang-poin
    $admin = fr06User(Role::Admin);
    $adminToken = fr06Token($admin);
    foreach ([
        '/api/v1/jenis-pelanggaran',
        '/api/v1/pelanggaran',
        '/api/v1/pembinaan',
        '/api/v1/ambang-poin',
        "/api/v1/santri/{$santri->id}/poin",
        "/api/v1/santri/{$santri->id}/riwayat-disiplin",
        '/api/v1/disiplin/perlu-pembinaan',
    ] as $uri) {
        Auth::forgetGuards();
        $this->withToken($adminToken)->getJson($uri)->assertOk();
    }
    foreach ([
        ['POST', '/api/v1/jenis-pelanggaran'],
        ['PUT', "/api/v1/jenis-pelanggaran/{$jenis->id}"],
        ['DELETE', "/api/v1/jenis-pelanggaran/{$jenis->id}"],
        ['POST', '/api/v1/pelanggaran'],
        ['PUT', "/api/v1/pelanggaran/{$pelanggaran->id}"],
        ['DELETE', "/api/v1/pelanggaran/{$pelanggaran->id}"],
        ['POST', '/api/v1/pembinaan'],
        ['PUT', "/api/v1/pembinaan/{$pembinaan->id}"],
        ['DELETE', "/api/v1/pembinaan/{$pembinaan->id}"],
    ] as [$method, $uri]) {
        Auth::forgetGuards();
        $this->withToken($adminToken)->json($method, $uri)->assertForbidden();
    }

    // Admin manages ambang-poin with auto-ordering and validation
    Auth::forgetGuards();
    $this->withToken($adminToken)->postJson('/api/v1/ambang-poin', [
        'poin_min' => 0,
        'tindakan_disarankan' => 'Invalid',
    ])->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($adminToken)->postJson('/api/v1/ambang-poin', [
        'poin_min' => 25,
        'tindakan_disarankan' => 'Duplikat',
    ])->assertConflict();

    Auth::forgetGuards();
    $a10 = $this->withToken($adminToken)->postJson('/api/v1/ambang-poin', [
        'poin_min' => 10,
        'tindakan_disarankan' => 'Teguran awal',
    ])->assertCreated()
        ->assertJsonPath('data.urutan', 1);

    expect($ambang->fresh()->urutan)->toBe(2);

    Auth::forgetGuards();
    $this->withToken($adminToken)->putJson("/api/v1/ambang-poin/{$a10->json('data.id')}", [
        'poin_min' => 50,
    ])->assertOk()
        ->assertJsonPath('data.urutan', 2);

    expect($ambang->fresh()->urutan)->toBe(1);

    Auth::forgetGuards();
    $this->withToken($adminToken)->deleteJson("/api/v1/ambang-poin/{$a10->json('data.id')}")->assertNoContent();

    // Pimpinan -> read all, write forbidden
    $pimpinan = fr06User(Role::Pimpinan);
    $pimToken = fr06Token($pimpinan);
    foreach ([
        '/api/v1/jenis-pelanggaran',
        '/api/v1/pelanggaran',
        '/api/v1/pembinaan',
        '/api/v1/ambang-poin',
        "/api/v1/santri/{$santri->id}/poin",
        "/api/v1/santri/{$santri->id}/riwayat-disiplin",
        '/api/v1/disiplin/perlu-pembinaan',
    ] as $uri) {
        Auth::forgetGuards();
        $this->withToken($pimToken)->getJson($uri)->assertOk();
    }
    foreach ([
        ['POST', '/api/v1/jenis-pelanggaran'],
        ['POST', '/api/v1/pelanggaran'],
        ['POST', '/api/v1/pembinaan'],
        ['POST', '/api/v1/ambang-poin'],
        ['PUT', "/api/v1/ambang-poin/{$ambang->id}"],
        ['DELETE', "/api/v1/ambang-poin/{$ambang->id}"],
    ] as [$method, $uri]) {
        Auth::forgetGuards();
        $this->withToken($pimToken)->json($method, $uri)->assertForbidden();
    }

    // Kepala pengasuhan -> read ambang-poin OK, write ambang-poin 403
    $kepala = fr06User(Role::KepalaPengasuhan);
    $headToken = fr06Token($kepala);
    Auth::forgetGuards();
    $this->withToken($headToken)->getJson('/api/v1/ambang-poin')->assertOk();
    Auth::forgetGuards();
    $this->withToken($headToken)->postJson('/api/v1/ambang-poin', ['poin_min' => 80, 'tindakan_disarankan' => 'Skors'])->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($headToken)->putJson("/api/v1/ambang-poin/{$ambang->id}", ['poin_min' => 30])->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($headToken)->deleteJson("/api/v1/ambang-poin/{$ambang->id}")->assertForbidden();

    // Ustadz -> cannot read/write ambang-poin or jenis-pelanggaran write
    $ustadz = fr06User(Role::Ustadz);
    $ustToken = fr06Token($ustadz);
    Auth::forgetGuards();
    $this->withToken($ustToken)->getJson('/api/v1/ambang-poin')->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($ustToken)->postJson('/api/v1/jenis-pelanggaran', ['nama' => 'X', 'kategori' => 'ringan', 'poin' => 1])->assertForbidden();
});

it('deactivates used jenis pelanggaran, hard-deletes unused, blocks inactive in new records, and preserves history', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $santri = fr06Santri()['santri'];

    $used = JenisPelanggaran::factory()->create(['nama' => 'Terpakai', 'kategori' => KategoriPelanggaran::Sedang, 'poin' => 10]);
    $unused = JenisPelanggaran::factory()->create(['nama' => 'Belum Terpakai', 'kategori' => KategoriPelanggaran::Ringan, 'poin' => 5]);
    $pelanggaran = Pelanggaran::factory()->for($santri)->for($used, 'jenisPelanggaran')->create([
        'tanggal' => '2026-09-09',
        'poin' => 10,
    ]);

    // Deleting used deactivates it
    $this->withToken($token)->deleteJson("/api/v1/jenis-pelanggaran/{$used->id}")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    // Deleting unused hard-deletes it
    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/jenis-pelanggaran/{$unused->id}")
        ->assertNoContent();
    expect(JenisPelanggaran::query()->whereKey($unused->id)->exists())->toBeFalse();

    // ?aktif=1 omits deactivated jenis
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/jenis-pelanggaran?aktif=1')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Recording new violation with inactive jenis -> 422
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $used->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Tidak boleh.',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'jenis_pelanggaran_id']);

    // Historical record still renders with jenis_pelanggaran info
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/pelanggaran/{$pelanggaran->id}")
        ->assertOk()
        ->assertJsonPath('data.jenis_pelanggaran.nama', 'Terpakai');
});

it('validates future dates, inactive santri, mismatched pelanggaran_id on pembinaan, and one-way pembinaan status transitions', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $santriA = fr06Santri()['santri'];
    $santriB = fr06Santri()['santri'];
    $inactiveSantri = fr06Santri(['status' => StatusSantri::Lulus])['santri'];
    $jenis = JenisPelanggaran::factory()->create(['poin' => 10]);

    // Future date -> 422
    $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santriA->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-11',
        'deskripsi' => 'Masa depan.',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'tanggal']);

    // Inactive santri -> 422
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pelanggaran', [
        'santri_id' => $inactiveSantri->id,
        'jenis_pelanggaran_id' => $jenis->id,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Santri lulus.',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'santri_id']);

    // Pembinaan with pelanggaran belonging to another santri -> 422
    $pelanggaranB = Pelanggaran::factory()->for($santriB)->for($jenis, 'jenisPelanggaran')->create(['tanggal' => '2026-09-10']);
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santriA->id,
        'pelanggaran_id' => $pelanggaranB->id,
        'jenis' => 'teguran',
        'tanggal' => '2026-09-10',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'pelanggaran_id']);

    // Pembinaan transition: direncanakan -> selesai OK, selesai -> direncanakan 409
    Auth::forgetGuards();
    $created = $this->withToken($token)->postJson('/api/v1/pembinaan', [
        'santri_id' => $santriA->id,
        'jenis' => 'peringatan',
        'tanggal' => '2026-09-10',
        'status' => 'direncanakan',
    ])->assertCreated();
    $pemId = $created->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/pembinaan/{$pemId}", [
        'status' => 'selesai',
    ])->assertOk()
        ->assertJsonPath('data.status', 'selesai');

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/pembinaan/{$pemId}", [
        'status' => 'direncanakan',
    ])->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');
});

it('returns merged chronological discipline history and avoids N+1 queries on 50 santri', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 20, 9, 0, 0, 'Asia/Jakarta'));

    $kepala = fr06User(Role::KepalaPengasuhan);
    $token = fr06Token($kepala);
    $jenis = JenisPelanggaran::factory()->create(['poin' => 15]);
    AmbangPoin::factory()->create(['poin_min' => 10, 'tindakan_disarankan' => 'Teguran', 'urutan' => 1]);

    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();
    $wali = Wali::factory()->create();

    $santris = Santri::factory()->count(50)->for($kelas)->for($asrama)->for($wali)->create();
    foreach ($santris as $index => $santri) {
        $pel = Pelanggaran::factory()->for($santri)->for($jenis, 'jenisPelanggaran')->create([
            'tanggal' => '2026-09-10',
            'poin' => 15,
            'dicatat_oleh' => $kepala->id,
        ]);
        if ($index < 5) {
            Pembinaan::factory()->for($santri)->create([
                'pelanggaran_id' => $pel->id,
                'tanggal' => '2026-09-12',
                'petugas_id' => $kepala->id,
            ]);
        }
    }

    // Check riwayat-disiplin merged ordering
    $firstSantri = $santris->first();
    $history = $this->withToken($token)->getJson("/api/v1/santri/{$firstSantri->id}/riwayat-disiplin")
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect($history->json('data.0.jenis_entri'))->toBe('pembinaan')
        ->and($history->json('data.0.tanggal'))->toBe('2026-09-12')
        ->and($history->json('data.1.jenis_entri'))->toBe('pelanggaran')
        ->and($history->json('data.1.tanggal'))->toBe('2026-09-10');

    // Query count check on GET /pelanggaran?per_page=50
    $listQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$listQueries): void {
        if (! str_contains($query->sql, 'personal_access_tokens')) {
            $listQueries++;
        }
    });
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pelanggaran?per_page=50')
        ->assertOk()
        ->assertJsonCount(50, 'data');
    DB::flushQueryLog();
    expect($listQueries)->toBeLessThan(15);

    // Query count check on GET /disiplin/perlu-pembinaan with 50 santri
    $flaggedQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$flaggedQueries): void {
        if (! str_contains($query->sql, 'personal_access_tokens')) {
            $flaggedQueries++;
        }
    });
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/disiplin/perlu-pembinaan')
        ->assertOk()
        ->assertJsonCount(45, 'data');
    expect($flaggedQueries)->toBeLessThan(15);
});

it('records audit_log entries for all create, update, and delete mutations across FR-06', function () {
    Carbon::setTestNow(Carbon::create(2026, 9, 10, 9, 0, 0, 'Asia/Jakarta'));

    $admin = fr06User(Role::Admin);
    $kepala = fr06User(Role::KepalaPengasuhan);
    $santri = fr06Santri()['santri'];

    // jenis_pelanggaran create/update/delete
    $jenisRes = $this->withToken(fr06Token($kepala))->postJson('/api/v1/jenis-pelanggaran', [
        'nama' => 'Audit Jenis',
        'kategori' => 'ringan',
        'poin' => 5,
    ])->assertCreated();
    $jenisId = $jenisRes->json('data.id');

    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->putJson("/api/v1/jenis-pelanggaran/{$jenisId}", ['poin' => 8])->assertOk();

    // ambang_poin create/update/delete
    Auth::forgetGuards();
    $ambangRes = $this->withToken(fr06Token($admin))->postJson('/api/v1/ambang-poin', [
        'poin_min' => 20,
        'tindakan_disarankan' => 'Teguran',
    ])->assertCreated();
    $ambangId = $ambangRes->json('data.id');

    Auth::forgetGuards();
    $this->withToken(fr06Token($admin))->putJson("/api/v1/ambang-poin/{$ambangId}", ['tindakan_disarankan' => 'Peringatan'])->assertOk();
    Auth::forgetGuards();
    $this->withToken(fr06Token($admin))->deleteJson("/api/v1/ambang-poin/{$ambangId}")->assertNoContent();

    // pelanggaran create/update/delete
    Auth::forgetGuards();
    $pelRes = $this->withToken(fr06Token($kepala))->postJson('/api/v1/pelanggaran', [
        'santri_id' => $santri->id,
        'jenis_pelanggaran_id' => $jenisId,
        'tanggal' => '2026-09-10',
        'deskripsi' => 'Pelanggaran audit.',
    ])->assertCreated();
    $pelId = $pelRes->json('data.id');

    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->putJson("/api/v1/pelanggaran/{$pelId}", ['deskripsi' => 'Diubah'])->assertOk();

    // pembinaan create/update/delete
    Auth::forgetGuards();
    $pemRes = $this->withToken(fr06Token($kepala))->postJson('/api/v1/pembinaan', [
        'santri_id' => $santri->id,
        'pelanggaran_id' => $pelId,
        'jenis' => 'teguran',
        'tanggal' => '2026-09-10',
    ])->assertCreated();
    $pemId = $pemRes->json('data.id');

    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->putJson("/api/v1/pembinaan/{$pemId}", ['status' => 'selesai'])->assertOk();
    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->deleteJson("/api/v1/pembinaan/{$pemId}")->assertNoContent();
    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->deleteJson("/api/v1/pelanggaran/{$pelId}")->assertNoContent();
    Auth::forgetGuards();
    $this->withToken(fr06Token($kepala))->deleteJson("/api/v1/jenis-pelanggaran/{$jenisId}")->assertNoContent();

    foreach ([
        ['jenis_pelanggaran', $jenisId, 'create'],
        ['jenis_pelanggaran', $jenisId, 'update'],
        ['jenis_pelanggaran', $jenisId, 'delete'],
        ['ambang_poin', $ambangId, 'create'],
        ['ambang_poin', $ambangId, 'update'],
        ['ambang_poin', $ambangId, 'delete'],
        ['pelanggaran', $pelId, 'create'],
        ['pelanggaran', $pelId, 'update'],
        ['pelanggaran', $pelId, 'delete'],
        ['pembinaan', $pemId, 'create'],
        ['pembinaan', $pemId, 'update'],
        ['pembinaan', $pemId, 'delete'],
    ] as [$entitas, $entitasId, $aksi]) {
        $this->assertDatabaseHas('audit_log', [
            'entitas' => $entitas,
            'entitas_id' => (string) $entitasId,
            'aksi' => $aksi,
        ]);
    }
});

it('seeds FR-06 example violation types, thresholds, violations, and coaching idempotently in dev seeder', function () {
    $seeder = app(DevelopmentDataSeeder::class);
    $seeder->run();

    expect(JenisPelanggaran::query()->count())->toBe(6)
        ->and(AmbangPoin::query()->count())->toBe(3)
        ->and(Pelanggaran::query()->count())->toBeGreaterThanOrEqual(2)
        ->and(Pembinaan::query()->count())->toBeGreaterThanOrEqual(1);

    $firstCounts = [
        JenisPelanggaran::query()->count(),
        AmbangPoin::query()->count(),
        Pelanggaran::query()->count(),
        Pembinaan::query()->count(),
    ];

    $seeder->run();

    expect([
        JenisPelanggaran::query()->count(),
        AmbangPoin::query()->count(),
        Pelanggaran::query()->count(),
        Pembinaan::query()->count(),
    ])->toBe($firstCounts);
});
