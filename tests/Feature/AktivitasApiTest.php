<?php

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function fr03AktivitasUser(Role $role = Role::Ustadz): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr03AktivitasToken(User $user): string
{
    return $user->createToken('fr03-activity-test', ['access'])->plainTextToken;
}

function fr03Jenis(KategoriKegiatan $kategori = KategoriKegiatan::Belajar, array $attributes = []): JenisKegiatan
{
    return JenisKegiatan::factory()->create([
        'kategori' => $kategori,
        ...$attributes,
    ]);
}

/**
 * @return array{0: Kelas, 1: array<int, Santri>}
 */
function fr03SantriDalamKelas(User $user, int $count = 1): array
{
    $ustadz = Ustadz::factory()->for($user)->create();
    $kelas = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelas);
    $santris = Santri::factory()->count($count)->for($kelas)->create()->all();

    return [$kelas, $santris];
}

/**
 * @return array<string, mixed>
 */
function fr03Payload(int $santriId, int $jenisKegiatanId, array $attributes = []): array
{
    return [
        'santri_id' => $santriId,
        'jenis_kegiatan_id' => $jenisKegiatanId,
        'tanggal' => now()->toDateString(),
        'ringkasan' => 'Kegiatan terlaksana dengan baik.',
        ...$attributes,
    ];
}

it('AC-03.1 allows ustadz to record within scope and hides out-of-scope activity detail and edits', function () {
    $ustadz = fr03AktivitasUser();
    [, $assignedSantris] = fr03SantriDalamKelas($ustadz);
    $outsideSantri = Santri::factory()->create();
    $jenis = fr03Jenis();
    $token = fr03AktivitasToken($ustadz);

    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload($assignedSantris[0]->id, $jenis->id))
        ->assertCreated()
        ->assertJsonPath('data.santri_id', $assignedSantris[0]->id);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload($outsideSantri->id, $jenis->id))
        ->assertForbidden();

    $outsideActivity = Aktivitas::factory()->for($outsideSantri)->for($jenis, 'jenisKegiatan')->create();
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/aktivitas/{$outsideActivity->id}")
        ->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/aktivitas/{$outsideActivity->id}", [
        'ringkasan' => 'Tidak boleh diubah.',
    ])->assertNotFound();
});

it('AC-03.2 stores 30 bulk activities atomically and rolls back invalid or out-of-scope items', function () {
    $ustadz = fr03AktivitasUser();
    [, $assignedSantris] = fr03SantriDalamKelas($ustadz, 30);
    $outsideSantri = Santri::factory()->create();
    $jenis = fr03Jenis();
    $token = fr03AktivitasToken($ustadz);
    $items = array_map(
        fn (Santri $santri): array => [
            'santri_id' => $santri->id,
            'ringkasan' => 'Setoran belajar selesai.',
        ],
        $assignedSantris,
    );

    $this->withToken($token)->postJson('/api/v1/aktivitas/bulk', [
        'jenis_kegiatan_id' => $jenis->id,
        'tanggal' => now()->toDateString(),
        'items' => $items,
    ])->assertCreated()
        ->assertJsonPath('data.dibuat', 30);

    expect(Aktivitas::query()->count())->toBe(30);

    $outsideItems = $items;
    $outsideItems[3]['santri_id'] = $outsideSantri->id;
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas/bulk', [
        'jenis_kegiatan_id' => $jenis->id,
        'tanggal' => now()->toDateString(),
        'items' => $outsideItems,
    ])->assertUnprocessable()
        ->assertJsonFragment([
            'field' => 'items.3.santri_id',
            'message' => 'Santri berada di luar cakupan ustadz.',
        ]);

    $invalidItems = $items;
    $invalidItems[4]['ringkasan'] = '';
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas/bulk', [
        'jenis_kegiatan_id' => $jenis->id,
        'tanggal' => now()->toDateString(),
        'items' => $invalidItems,
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'items.4.ringkasan']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas/bulk', [
        'jenis_kegiatan_id' => $jenis->id,
        'tanggal' => now()->toDateString(),
        'items' => 'invalid',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'items']);

    expect(Aktivitas::query()->count())->toBe(30);
});

it('AC-03.3 validates tahfidz details and rejects detail for other activity categories', function () {
    $admin = fr03AktivitasUser(Role::Admin);
    $santri = Santri::factory()->create();
    $tahfidz = fr03Jenis(KategoriKegiatan::Tahfidz);
    $belajar = fr03Jenis(KategoriKegiatan::Belajar);
    $token = fr03AktivitasToken($admin);

    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload($santri->id, $tahfidz->id))
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'detail']);

    Auth::forgetGuards();
    $valid = $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload(
        $santri->id,
        $tahfidz->id,
        ['detail' => ['surah' => 114, 'ayat_awal' => 6, 'ayat_akhir' => 6, 'nilai' => 0]],
    ))->assertCreated();
    expect($valid->json('data.detail'))->toBe([
        'surah' => 114,
        'ayat_awal' => 6,
        'ayat_akhir' => 6,
        'nilai' => 0,
    ]);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload(
        $santri->id,
        $tahfidz->id,
        ['detail' => ['surah' => 2, 'ayat_awal' => 10, 'ayat_akhir' => 9]],
    ))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'detail.ayat_akhir']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload(
        $santri->id,
        $tahfidz->id,
        ['detail' => ['surah' => 115, 'ayat_awal' => 1, 'ayat_akhir' => 2, 'nilai' => 101]],
    ))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'detail.surah'])
        ->assertJsonFragment(['field' => 'detail.nilai']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload(
        $santri->id,
        $belajar->id,
        ['detail' => ['surah' => 1, 'ayat_awal' => 1, 'ayat_akhir' => 1]],
    ))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'detail']);
});

it('AC-03.4 lets a wali read only their own child activity timeline', function () {
    $waliUser = fr03AktivitasUser(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $ownedSantri = Santri::factory()->for($wali)->create();
    $foreignSantri = Santri::factory()->create();
    $jenis = fr03Jenis();
    $ownedActivity = Aktivitas::factory()->for($ownedSantri)->for($jenis, 'jenisKegiatan')->create();
    Aktivitas::factory()->for($foreignSantri)->for($jenis, 'jenisKegiatan')->create();
    $token = fr03AktivitasToken($waliUser);

    $this->withToken($token)->getJson("/api/v1/wali/santri/{$ownedSantri->id}/aktivitas")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownedActivity->id);

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$foreignSantri->id}/aktivitas")
        ->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/aktivitas')
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/jenis-kegiatan')
        ->assertForbidden();
});

it('AC-03.4 filters activity history and keeps ustadz results within the assigned santri scope', function () {
    $ustadz = fr03AktivitasUser();
    [, $assignedSantris] = fr03SantriDalamKelas($ustadz);
    $outsideSantri = Santri::factory()->create();
    $ibadah = fr03Jenis(KategoriKegiatan::Ibadah);
    $tahfidz = fr03Jenis(KategoriKegiatan::Tahfidz);
    Aktivitas::factory()->for($assignedSantris[0])->for($ibadah, 'jenisKegiatan')->create([
        'tanggal' => now()->subDays(2)->toDateString(),
    ]);
    $newActivity = Aktivitas::factory()->for($assignedSantris[0])->for($ibadah, 'jenisKegiatan')->create([
        'tanggal' => now()->subDay()->toDateString(),
    ]);
    Aktivitas::factory()->for($assignedSantris[0])->for($tahfidz, 'jenisKegiatan')->create([
        'tanggal' => now()->toDateString(),
    ]);
    Aktivitas::factory()->for($outsideSantri)->for($ibadah, 'jenisKegiatan')->create([
        'tanggal' => now()->toDateString(),
    ]);

    $this->withToken(fr03AktivitasToken($ustadz))->getJson('/api/v1/aktivitas?'.http_build_query([
        'kategori' => 'ibadah',
        'dari' => now()->subDays(3)->toDateString(),
        'sampai' => now()->toDateString(),
        'per_page' => 1,
    ]))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $newActivity->id)
        ->assertJsonPath('meta.total', 2);

    Auth::forgetGuards();
    $this->withToken(fr03AktivitasToken($ustadz))->getJson('/api/v1/aktivitas?'.http_build_query([
        'santri_id' => $outsideSantri->id,
    ]))->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);

});

it('AC-03.5 enforces the seven-day correction window and lets admin correct older records with audit', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00'));

    try {
        $ustadz = fr03AktivitasUser();
        $head = fr03AktivitasUser(Role::KepalaPengasuhan);
        $admin = fr03AktivitasUser(Role::Admin);
        [, $assignedSantris] = fr03SantriDalamKelas($ustadz);
        $jenis = fr03Jenis();
        $oldActivity = Aktivitas::factory()->for($assignedSantris[0])->for($jenis, 'jenisKegiatan')
            ->for($ustadz, 'pencatat')->create(['tanggal' => '2026-11-23']);

        $this->withToken(fr03AktivitasToken($ustadz))->putJson("/api/v1/aktivitas/{$oldActivity->id}", [
            'ringkasan' => 'Terlambat dikoreksi.',
        ])->assertForbidden();

        Auth::forgetGuards();
        $this->withToken(fr03AktivitasToken($admin))->putJson("/api/v1/aktivitas/{$oldActivity->id}", [
            'ringkasan' => 'Koreksi admin setelah tujuh hari.',
        ])->assertOk()
            ->assertJsonPath('data.ringkasan', 'Koreksi admin setelah tujuh hari.');

        $recentActivity = Aktivitas::factory()->for($assignedSantris[0])->for($jenis, 'jenisKegiatan')
            ->for($ustadz, 'pencatat')->create(['tanggal' => '2026-11-24']);
        Auth::forgetGuards();
        $this->withToken(fr03AktivitasToken($head))->putJson("/api/v1/aktivitas/{$recentActivity->id}", [
            'ringkasan' => 'Koreksi kepala dalam tujuh hari.',
        ])->assertOk();

        $headOldActivity = Aktivitas::factory()->for($assignedSantris[0])->for($jenis, 'jenisKegiatan')
            ->for($ustadz, 'pencatat')->create(['tanggal' => '2026-11-23']);
        Auth::forgetGuards();
        $this->withToken(fr03AktivitasToken($head))->putJson("/api/v1/aktivitas/{$headOldActivity->id}", [
            'ringkasan' => 'Terlambat untuk kepala.',
        ])->assertForbidden();

        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'update',
            'entitas' => 'aktivitas',
            'entitas_id' => (string) $oldActivity->id,
        ]);
    } finally {
        Carbon::setTestNow();
    }
});

it('AC-03.6 rejects future dates and keeps history after a kegiatan is deactivated', function () {
    $admin = fr03AktivitasUser(Role::Admin);
    $santri = Santri::factory()->create();
    $jenis = fr03Jenis(KategoriKegiatan::Ibadah);
    $activity = Aktivitas::factory()->for($santri)->for($jenis, 'jenisKegiatan')->create([
        'tanggal' => now()->subDay()->toDateString(),
    ]);
    $token = fr03AktivitasToken($admin);

    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload(
        $santri->id,
        $jenis->id,
        ['tanggal' => now()->addDay()->toDateString()],
    ))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'tanggal']);

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/jenis-kegiatan/{$jenis->id}", [
        'is_active' => false,
    ])->assertOk();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/aktivitas', fr03Payload($santri->id, $jenis->id))
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'jenis_kegiatan_id']);

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/jenis-kegiatan?aktif=1')
        ->assertOk()
        ->assertJsonMissing(['id' => $jenis->id]);

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/aktivitas?santri_id={$santri->id}")
        ->assertOk()
        ->assertJsonPath('data.0.id', $activity->id)
        ->assertJsonPath('data.0.jenis_kegiatan.is_active', false);
});

it('AC-03.6 forbids bendahara from activity endpoints and audits activity create update and delete', function () {
    $admin = fr03AktivitasUser(Role::Admin);
    $bendahara = fr03AktivitasUser(Role::Bendahara);
    $santri = Santri::factory()->create();
    $jenis = fr03Jenis();
    $activity = Aktivitas::factory()->for($santri)->for($jenis, 'jenisKegiatan')->for($admin, 'pencatat')->create();

    $this->withToken(fr03AktivitasToken($bendahara))->getJson('/api/v1/aktivitas')
        ->assertForbidden();

    $adminToken = fr03AktivitasToken($admin);
    Auth::forgetGuards();
    $created = $this->withToken($adminToken)->postJson('/api/v1/aktivitas', fr03Payload($santri->id, $jenis->id))
        ->assertCreated();
    $createdId = $created->json('data.id');

    Auth::forgetGuards();
    $this->withToken($adminToken)->putJson("/api/v1/aktivitas/{$createdId}", [
        'ringkasan' => 'Diperbaiki oleh admin.',
    ])->assertOk();

    Auth::forgetGuards();
    $this->withToken($adminToken)->deleteJson("/api/v1/aktivitas/{$createdId}")
        ->assertNoContent();

    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'create',
        'entitas' => 'aktivitas',
        'entitas_id' => (string) $createdId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'update',
        'entitas' => 'aktivitas',
        'entitas_id' => (string) $createdId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'delete',
        'entitas' => 'aktivitas',
        'entitas_id' => (string) $createdId,
    ]);

    expect(Aktivitas::query()->whereKey($activity->id)->exists())->toBeTrue()
        ->and(Aktivitas::query()->whereKey($createdId)->exists())->toBeFalse();
});

it('AC-03.4 does not issue per-row queries when listing 50 activities with their relationships', function () {
    $admin = fr03AktivitasUser(Role::Admin);
    $santri = Santri::factory()->create();
    $jenis = fr03Jenis();
    Aktivitas::factory()->count(50)->for($santri)->for($jenis, 'jenisKegiatan')->for($admin, 'pencatat')->create();
    $queryCount = 0;
    DB::listen(function (QueryExecuted $query) use (&$queryCount): void {
        $queryCount++;
    });

    $this->withToken(fr03AktivitasToken($admin))->getJson("/api/v1/aktivitas?santri_id={$santri->id}&per_page=100")
        ->assertOk()
        ->assertJsonCount(50, 'data');

    expect($queryCount)->toBeLessThanOrEqual(12);
});
