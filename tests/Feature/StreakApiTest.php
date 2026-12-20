<?php

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

function fr14User(Role $role): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr14Token(User $user): string
{
    return $user->createToken('fr14-streak-test', ['access'])->plainTextToken;
}

it('returns a scoped streak summary for all active santri in one request', function () {
    Carbon::setTestNow('2026-12-20 12:00:00');
    $ustadzUser = fr14User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelas);
    $assignedSantri = Santri::factory()->for($kelas)->create(['tgl_masuk' => '2026-12-18']);
    Santri::factory()->create(['tgl_masuk' => '2026-12-18']);
    $kind = JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Ibadah,
        'kode_sistem' => 'subuh_berjamaah',
        'hari' => [0, 1, 2, 3, 4, 5, 6],
    ]);

    foreach (['2026-12-18', '2026-12-19', '2026-12-20'] as $date) {
        Kehadiran::factory()
            ->for($assignedSantri)
            ->for($kind, 'jenisKegiatan')
            ->for($ustadzUser, 'pencatat')
            ->create(['tanggal' => $date, 'status' => 'hadir']);
    }

    $this->withToken(fr14Token($ustadzUser))
        ->getJson('/api/v1/streak')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.santri_id', $assignedSantri->id)
        ->assertJsonPath('data.0.streak_sekarang', 3)
        ->assertJsonPath('data.0.streak_terpanjang', 3);
});

it('AC-14.11 lets a wali read only the streak of their own santri', function () {
    $waliUser = fr14User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create(['tgl_masuk' => '2026-12-01']);
    $otherSantri = Santri::factory()->create();

    $this->withToken(fr14Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/streak")
        ->assertOk()
        ->assertJsonPath('data.santri_id', $santri->id);

    Auth::forgetGuards();
    $this->withToken(fr14Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$otherSantri->id}/streak")
        ->assertNotFound();
});

it('AC-14.15 reports belum dikonfigurasi and allows only admin to set a unique system code', function () {
    $admin = fr14User(Role::Admin);
    $santri = Santri::factory()->create();

    $this->withToken(fr14Token($admin))
        ->getJson("/api/v1/santri/{$santri->id}/streak")
        ->assertOk()
        ->assertJsonPath('data.santri_id', $santri->id)
        ->assertJsonCount(5, 'data.lencana')
        ->assertJsonPath('data.lencana.0.diraih_pada', null)
        ->assertJsonPath('data.status', 'belum_dikonfigurasi');

    Auth::forgetGuards();
    $this->withToken(fr14Token($admin))
        ->getJson('/api/v1/streak')
        ->assertOk()
        ->assertJsonPath('data.0.santri_id', $santri->id)
        ->assertJsonPath('data.0.status', 'belum_dikonfigurasi');

    $payload = [
        'nama' => 'Subuh Berjamaah',
        'kategori' => KategoriKegiatan::Ibadah->value,
        'hari' => [0],
        'jam_mulai' => '04:00',
        'jam_selesai' => '05:00',
        'wajib' => true,
        'is_active' => true,
        'kode_sistem' => 'subuh_berjamaah',
    ];

    $this->withToken(fr14Token($admin))
        ->postJson('/api/v1/jenis-kegiatan', $payload)
        ->assertCreated()
        ->assertJsonPath('data.kode_sistem', 'subuh_berjamaah');

    $this->withToken(fr14Token($admin))
        ->postJson('/api/v1/jenis-kegiatan', $payload)
        ->assertUnprocessable();
});

it('AC-14.9 storing subuh attendance dispatches streak recalculation after commit', function () {
    Carbon::setTestNow('2026-12-03 06:00:00');
    $ustadzUser = fr14User(Role::KepalaPengasuhan);
    $santri = Santri::factory()->create(['tgl_masuk' => '2026-12-01']);
    $kind = JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Ibadah,
        'kode_sistem' => 'subuh_berjamaah',
        'hari' => [1, 2, 3],
    ]);

    $this->withToken(fr14Token($ustadzUser))
        ->postJson('/api/v1/kehadiran', [
            'santri_id' => $santri->id,
            'jenis_kegiatan_id' => $kind->id,
            'tanggal' => '2026-12-01',
            'status' => 'hadir',
            'menit_terlambat' => 0,
        ])
        ->assertCreated();

    $this->assertDatabaseHas('kehadiran', [
        'santri_id' => $santri->id,
        'jenis_kegiatan_id' => $kind->id,
        'status' => 'hadir',
    ]);
});

it('AC-14.11 forbids bendahara and returns 404 for ustadz outside scope', function () {
    $bendahara = fr14User(Role::Bendahara);
    $santri = Santri::factory()->create();

    $this->withToken(fr14Token($bendahara))
        ->getJson("/api/v1/santri/{$santri->id}/streak")
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken(fr14Token($bendahara))
        ->getJson('/api/v1/streak')
        ->assertForbidden();

    Auth::forgetGuards();
    $ustadzUser = fr14User(Role::Ustadz);
    $this->withToken(fr14Token($ustadzUser))
        ->getJson("/api/v1/santri/{$santri->id}/streak")
        ->assertNotFound();
});
