<?php

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Enums\StatusPerizinan;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Models\AuditLog;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\NotifyService;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

function fr04User(Role $role = Role::Ustadz): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr04Token(User $user): string
{
    return $user->createToken('fr04-attendance-test', ['access'])->plainTextToken;
}

/**
 * @return array{0: Kelas, 1: array<int, Santri>}
 */
function fr04SantriDalamKelas(User $user, int $count = 1): array
{
    $ustadz = Ustadz::factory()->for($user)->create();
    $kelas = Kelas::factory()->create();
    $ustadz->kelas()->attach($kelas);
    $santris = Santri::factory()->count($count)->for($kelas)->create()->all();

    return [$kelas, $santris];
}

function fr04Jenis(bool $wajib = false, array $attributes = []): JenisKegiatan
{
    return JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Belajar,
        'wajib' => $wajib,
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function fr04Payload(int $santriId, int $jenisKegiatanId, array $attributes = []): array
{
    return [
        'santri_id' => $santriId,
        'jenis_kegiatan_id' => $jenisKegiatanId,
        'tanggal' => now()->toDateString(),
        'status' => 'hadir',
        'menit_terlambat' => 0,
        'catatan' => 'Catatan awal',
        ...$attributes,
    ];
}

it('AC-04.1 updates an existing attendance record instead of duplicating it', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user);
    $kind = fr04Jenis();
    $token = fr04Token($user);

    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload($santris[0]->id, $kind->id))
        ->assertCreated();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'terlambat', 'menit_terlambat' => 8, 'catatan' => 'Koreksi'],
    ))->assertOk()
        ->assertJsonPath('data.status', 'terlambat')
        ->assertJsonPath('data.catatan', 'Koreksi');

    expect(Kehadiran::query()->count())->toBe(1);
    $this->assertDatabaseHas('kehadiran', [
        'santri_id' => $santris[0]->id,
        'jenis_kegiatan_id' => $kind->id,
        'tanggal' => '2026-12-02 00:00:00',
        'menit_terlambat' => 8,
        'catatan' => 'Koreksi',
    ]);
});

it('AC-04.2 rejects late attendance without positive minutes and resets minutes for other statuses', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user);
    $kind = fr04Jenis();
    $token = fr04Token($user);

    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'terlambat'],
    ))->assertUnprocessable()
        ->assertJsonFragment([
            'field' => 'menit_terlambat',
            'message' => 'Menit terlambat wajib lebih dari 0 untuk status terlambat.',
        ]);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'sakit', 'menit_terlambat' => 20],
    ))->assertCreated()
        ->assertJsonPath('data.menit_terlambat', 0);

    $this->assertDatabaseHas('kehadiran', [
        'santri_id' => $santris[0]->id,
        'status' => 'sakit',
        'menit_terlambat' => 0,
    ]);
});

it('AC-04.3 prefills active permits but preserves attendance and ignores permits outside their date range', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [$kelas, $santris] = fr04SantriDalamKelas($user, 5);
    $kind = fr04Jenis();
    $waliUser = fr04User(Role::Admin);

    Perizinan::factory()->for($santris[0])->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-01',
        'tgl_rencana_kembali' => '2026-12-03',
        'diajukan_oleh' => $waliUser->id,
    ]);
    Perizinan::factory()->for($santris[1])->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-11-28',
        'tgl_rencana_kembali' => '2026-12-01',
        'diajukan_oleh' => $waliUser->id,
    ]);
    Perizinan::factory()->for($santris[2])->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-03',
        'tgl_rencana_kembali' => '2026-12-05',
        'diajukan_oleh' => $waliUser->id,
    ]);
    Perizinan::factory()->for($santris[3])->create([
        'status' => StatusPerizinan::SedangIzin,
        'tgl_mulai' => '2026-12-01',
        'tgl_rencana_kembali' => '2026-12-03',
        'diajukan_oleh' => $waliUser->id,
    ]);
    $existing = Kehadiran::factory()->for($santris[3])->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'status' => 'alpa',
        'dicatat_oleh' => $user->id,
    ]);
    $santris[4]->forceFill(['status' => StatusSantri::Lulus])->save();
    $token = fr04Token($user);

    $this->withToken($token)->getJson("/api/v1/kehadiran/form?jenis_kegiatan_id={$kind->id}&tanggal=2026-12-02&kelas_id={$kelas->id}")
        ->assertOk()
        ->assertJsonFragment([
            'santri_id' => $santris[0]->id,
            'status' => 'izin',
            'otomatis_izin' => true,
        ])
        ->assertJsonFragment([
            'santri_id' => $santris[1]->id,
            'status' => 'hadir',
            'otomatis_izin' => false,
        ])
        ->assertJsonFragment([
            'santri_id' => $santris[2]->id,
            'status' => 'hadir',
            'otomatis_izin' => false,
        ])
        ->assertJsonFragment([
            'id' => $existing->id,
            'santri_id' => $santris[3]->id,
            'status' => 'alpa',
            'otomatis_izin' => false,
        ]);

    expect($this->getJson("/api/v1/kehadiran/form?jenis_kegiatan_id={$kind->id}&tanggal=2026-12-02")->json('data'))
        ->toHaveCount(4);
});

it('AC-04.4 notifies only the wali once when attendance becomes alpa at a required activity', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user, 2);
    $waliUser = fr04User(Role::Wali);
    $wali = Wali::factory()->for($waliUser, 'user')->create();
    $santris[0]->forceFill(['wali_id' => $wali->id])->save();
    $otherWaliUser = fr04User(Role::Wali);
    $otherWali = Wali::factory()->for($otherWaliUser, 'user')->create();
    $santris[1]->forceFill(['wali_id' => $otherWali->id])->save();
    $kind = fr04Jenis(true, ['nama' => 'Belajar malam']);
    $token = fr04Token($user);

    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'alpa'],
    ))->assertCreated();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'alpa'],
    ))->assertOk();

    expect(Notifikasi::query()->where('tipe', TipeNotifikasi::KehadiranAlpa)->count())->toBe(1);
    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $waliUser->id,
        'tipe' => TipeNotifikasi::KehadiranAlpa->value,
        'ref_type' => 'kehadiran',
    ]);
    $this->assertDatabaseMissing('notifikasi', ['user_id' => $otherWaliUser->id]);

    $otherAttendance = Kehadiran::factory()->for($santris[1])->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'status' => 'hadir',
        'dicatat_oleh' => $user->id,
    ]);
    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/kehadiran/{$otherAttendance->id}", [
        'status' => 'alpa',
    ])->assertOk();

    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $otherWaliUser->id,
        'tipe' => TipeNotifikasi::KehadiranAlpa->value,
        'ref_type' => 'kehadiran',
        'ref_id' => $otherAttendance->id,
    ]);
    expect(Notifikasi::query()->where('tipe', TipeNotifikasi::KehadiranAlpa)->count())->toBe(2);

    $optionalKind = fr04Jenis(false);
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $optionalKind->id,
        ['status' => 'alpa'],
    ))->assertCreated();

    expect(Notifikasi::query()->where('tipe', TipeNotifikasi::KehadiranAlpa)->count())->toBe(2);
});

it('AC-04.4 keeps attendance when notification delivery throws', function () {
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user);
    $kind = fr04Jenis(true);
    $notifyService = Mockery::mock(NotifyService::class);
    $notifyService->shouldReceive('notify')->once()->andThrow(new RuntimeException('provider failed'));
    $this->instance(NotifyService::class, $notifyService);

    $this->withToken(fr04Token($user))->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $kind->id,
        ['status' => 'alpa'],
    ))->assertCreated();

    $this->assertDatabaseHas('kehadiran', [
        'santri_id' => $santris[0]->id,
        'jenis_kegiatan_id' => $kind->id,
        'status' => 'alpa',
    ]);
});

it('AC-04.5 calculates attendance percentages for all-present, mixed, all-alpa, and empty records', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $admin = fr04User(Role::Admin);
    $kind = fr04Jenis();
    $santris = Santri::factory()->count(4)->create();
    $statuses = [
        [$santris[0], ['hadir', 'hadir']],
        [$santris[1], ['hadir', 'terlambat', 'alpa']],
        [$santris[2], ['alpa', 'alpa']],
    ];

    foreach ($statuses as [$santri, $attendanceStatuses]) {
        foreach ($attendanceStatuses as $index => $status) {
            Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
                'tanggal' => Carbon::now()->subDays($index)->toDateString(),
                'status' => $status,
                'menit_terlambat' => $status === 'terlambat' ? 5 : 0,
                'dicatat_oleh' => $admin->id,
            ]);
        }
    }

    $token = fr04Token($admin);

    foreach ([
        [$santris[0], 100],
        [$santris[1], 66.7],
        [$santris[2], 0],
        [$santris[3], null],
    ] as [$santri, $expectedPercent]) {
        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson("/api/v1/kehadiran/rekap?santri_id={$santri->id}")
            ->assertOk()
            ->assertJsonPath('data.0.santri_id', $santri->id)
            ->assertJsonPath('data.0.persen_hadir', $expectedPercent);
    }
});

it('AC-04.6 returns a monthly class recap under one second with a constant number of queries', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $admin = fr04User(Role::Admin);
    $smallClass = Kelas::factory()->create();
    $smallSantris = Santri::factory()->count(3)->for($smallClass)->create();
    $kelas = Kelas::factory()->create();
    $santris = Santri::factory()->count(30)->for($kelas)->create();
    $kinds = JenisKegiatan::factory()->count(5)->create();
    $records = [];

    foreach ($santris->merge($smallSantris) as $santri) {
        foreach ($kinds as $kind) {
            foreach (range(0, 29) as $day) {
                $records[] = [
                    'santri_id' => $santri->id,
                    'jenis_kegiatan_id' => $kind->id,
                    'tanggal' => Carbon::now()->subDays($day)->toDateString(),
                    'status' => $day % 4 === 0 ? 'terlambat' : 'hadir',
                    'menit_terlambat' => $day % 4 === 0 ? 5 : 0,
                    'catatan' => null,
                    'dicatat_oleh' => $admin->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
    }

    DB::table('kehadiran')->insert($records);
    $token = fr04Token($admin);
    DB::enableQueryLog();
    DB::flushQueryLog();
    Auth::forgetGuards();

    $this->withToken($token)->getJson("/api/v1/kehadiran/rekap?kelas_id={$smallClass->id}&dari=2026-11-03&sampai=2026-12-02")
        ->assertOk();
    $smallQueryCount = count(DB::getQueryLog());
    DB::flushQueryLog();
    Auth::forgetGuards();
    $startedAt = microtime(true);

    $this->withToken($token)->getJson("/api/v1/kehadiran/rekap?kelas_id={$kelas->id}&dari=2026-11-03&sampai=2026-12-02")
        ->assertOk()
        ->assertJsonCount(30, 'data');

    $elapsedSeconds = microtime(true) - $startedAt;
    $largeQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($largeQueryCount)->toBeLessThanOrEqual($smallQueryCount)
        ->and($elapsedSeconds)->toBeLessThan(1.0);
});

it('AC-04.7 hides another santri attendance from wali and denies wali pengurus endpoints', function () {
    $waliUser = fr04User(Role::Wali);
    $wali = Wali::factory()->for($waliUser, 'user')->create();
    $ownSantri = Santri::factory()->for($wali)->create();
    $otherSantri = Santri::factory()->create();
    $kind = fr04Jenis();
    Kehadiran::factory()->for($ownSantri)->for($kind, 'jenisKegiatan')->create();
    Kehadiran::factory()->for($otherSantri)->for($kind, 'jenisKegiatan')->create();
    $token = fr04Token($waliUser);

    $this->withToken($token)->getJson("/api/v1/wali/santri/{$ownSantri->id}/kehadiran?bulan=2026-12")
        ->assertOk();

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$otherSantri->id}/kehadiran?bulan=2026-12")
        ->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/kehadiran')
        ->assertForbidden();
});

it('forbids out-of-scope writes and hides out-of-scope detail, list, and recap records', function () {
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user);
    $outsideSantri = Santri::factory()->create();
    $kind = fr04Jenis();
    $outsideAttendance = Kehadiran::factory()->for($outsideSantri)->for($kind, 'jenisKegiatan')->create();
    $token = fr04Token($user);

    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload($outsideSantri->id, $kind->id))
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/kehadiran/{$outsideAttendance->id}")
        ->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/kehadiran?santri_id={$outsideSantri->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/kehadiran/rekap?santri_id={$outsideSantri->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect($santris)->toHaveCount(1);
});

it('stores 30 bulk attendance records atomically and reports errors by item index', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [, $santris] = fr04SantriDalamKelas($user, 30);
    $outsideSantri = Santri::factory()->create();
    $kind = fr04Jenis();
    $token = fr04Token($user);
    $items = array_map(fn (Santri $santri): array => [
        'santri_id' => $santri->id,
        'status' => 'hadir',
        'menit_terlambat' => 0,
        'catatan' => 'Bulk',
    ], $santris);

    $this->withToken($token)->postJson('/api/v1/kehadiran/bulk', [
        'jenis_kegiatan_id' => $kind->id,
        'tanggal' => '2026-12-02',
        'items' => $items,
    ])->assertCreated()
        ->assertJsonPath('data.disimpan', 30);

    $invalidItems = $items;
    $invalidItems[3]['santri_id'] = $outsideSantri->id;
    $invalidItems[17]['status'] = 'tidak_hadir';
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran/bulk', [
        'jenis_kegiatan_id' => $kind->id,
        'tanggal' => '2026-12-02',
        'items' => $invalidItems,
    ])->assertUnprocessable()
        ->assertJsonFragment([
            'field' => 'items.3.santri_id',
            'message' => 'Santri berada di luar cakupan ustadz.',
        ])
        ->assertJsonFragment(['field' => 'items.17.status']);

    expect(Kehadiran::query()->count())->toBe(30);
});

it('rejects future dates and inactive activities and omits inactive santri from the form', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $user = fr04User();
    [$kelas, $santris] = fr04SantriDalamKelas($user, 2);
    $kind = fr04Jenis();
    $inactiveKind = fr04Jenis(false, ['is_active' => false]);
    $santris[1]->forceFill(['status' => StatusSantri::Keluar])->save();
    $token = fr04Token($user);
    $payload = fr04Payload($santris[0]->id, $kind->id, ['tanggal' => '2026-12-03']);

    $this->withToken($token)->postJson('/api/v1/kehadiran', $payload)
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'tanggal']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload(
        $santris[0]->id,
        $inactiveKind->id,
    ))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'jenis_kegiatan_id']);

    Auth::forgetGuards();
    $this->withToken($token)
        ->getJson("/api/v1/kehadiran/form?jenis_kegiatan_id={$kind->id}&tanggal=2026-12-02&kelas_id={$kelas->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('allows ustadz and kepala_pengasuhan to write but keeps admin and pimpinan read-only', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $ustadz = fr04User();
    [, $santris] = fr04SantriDalamKelas($ustadz);
    $kind = fr04Jenis();
    $attendance = Kehadiran::factory()->for($santris[0])->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'dicatat_oleh' => $ustadz->id,
    ]);
    $head = fr04User(Role::KepalaPengasuhan);
    [, $headSantris] = fr04SantriDalamKelas($head);
    $admin = fr04User(Role::Admin);
    $leader = fr04User(Role::Pimpinan);

    $this->withToken(fr04Token($head))->postJson('/api/v1/kehadiran', fr04Payload($headSantris[0]->id, $kind->id))
        ->assertCreated();

    foreach ([$admin, $leader] as $readOnlyUser) {
        Auth::forgetGuards();
        $token = fr04Token($readOnlyUser);
        $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload($santris[0]->id, $kind->id))
            ->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($token)->putJson("/api/v1/kehadiran/{$attendance->id}", ['status' => 'sakit'])
            ->assertForbidden();
    }
});

it('forbids bendahara from every attendance endpoint', function () {
    $user = fr04User(Role::Bendahara);
    $santri = Santri::factory()->create();
    $kind = fr04Jenis();
    $attendance = Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create();
    $token = fr04Token($user);
    $requests = [
        fn () => $this->withToken($token)->getJson('/api/v1/kehadiran/form?jenis_kegiatan_id=1&tanggal=2026-12-02'),
        fn () => $this->withToken($token)->getJson('/api/v1/kehadiran'),
        fn () => $this->withToken($token)->getJson("/api/v1/kehadiran/{$attendance->id}"),
        fn () => $this->withToken($token)->getJson('/api/v1/kehadiran/rekap'),
        fn () => $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload($santri->id, $kind->id)),
        fn () => $this->withToken($token)->postJson('/api/v1/kehadiran/bulk', [
            'jenis_kegiatan_id' => $kind->id,
            'tanggal' => now()->toDateString(),
            'items' => [],
        ]),
        fn () => $this->withToken($token)->putJson("/api/v1/kehadiran/{$attendance->id}", ['status' => 'sakit']),
        fn () => $this->withToken($token)->getJson("/api/v1/wali/santri/{$santri->id}/kehadiran?bulan=2026-12"),
    ];

    foreach ($requests as $request) {
        Auth::forgetGuards();
        $request()->assertForbidden();
    }
});

it('returns a wali monthly summary with chronologically ordered daily attendance', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $waliUser = fr04User(Role::Wali);
    $wali = Wali::factory()->for($waliUser, 'user')->create();
    $santri = Santri::factory()->for($wali)->create();
    $kind = fr04Jenis();
    Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'status' => 'terlambat',
        'menit_terlambat' => 10,
    ]);
    Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-01',
        'status' => 'hadir',
    ]);

    $this->withToken(fr04Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/kehadiran?bulan=2026-12")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.hadir', 1)
        ->assertJsonPath('data.ringkasan.terlambat', 1)
        ->assertJsonPath('data.ringkasan.persen_hadir', 100)
        ->assertJsonPath('data.harian.0.tanggal', '2026-12-01')
        ->assertJsonPath('data.harian.1.menit_terlambat', 10);
});

it('paginates attendance list results and includes eager-loaded santri and activity data', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $admin = fr04User(Role::Admin);
    $kind = fr04Jenis();
    $santris = Santri::factory()->count(3)->create();

    foreach ($santris as $santri) {
        Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
            'tanggal' => '2026-12-02',
            'status' => 'hadir',
            'dicatat_oleh' => $admin->id,
        ]);
    }

    $this->withToken(fr04Token($admin))
        ->getJson("/api/v1/kehadiran?status=hadir&jenis_kegiatan_id={$kind->id}&per_page=2")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.santri.id', $santris[2]->id)
        ->assertJsonPath('data.0.jenis_kegiatan.id', $kind->id);
});

it('includes the 30-day attendance percentage in the santri summary', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');
    $admin = fr04User(Role::Admin);
    $santri = Santri::factory()->create();
    $kind = fr04Jenis();
    Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-02',
        'status' => 'hadir',
    ]);
    Kehadiran::factory()->for($santri)->for($kind, 'jenisKegiatan')->create([
        'tanggal' => '2026-12-01',
        'status' => 'alpa',
    ]);

    $this->withToken(fr04Token($admin))
        ->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.kehadiran.persen_hadir', 50);
});

it('seeds one week of development attendance for several santri idempotently', function () {
    Carbon::setTestNow('2026-12-02 12:00:00');

    $this->seed(DevelopmentDataSeeder::class);

    $seededCount = Kehadiran::query()->count();
    expect($seededCount)->toBeGreaterThan(21);

    $this->seed(DevelopmentDataSeeder::class);

    expect(Kehadiran::query()->count())->toBe($seededCount);
});

it('audits created and updated attendance records', function () {
    $user = fr04User(Role::KepalaPengasuhan);
    $santri = Santri::factory()->create();
    $kind = fr04Jenis();
    $token = fr04Token($user);

    $response = $this->withToken($token)->postJson('/api/v1/kehadiran', fr04Payload($santri->id, $kind->id))
        ->assertCreated();

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/kehadiran/{$response->json('data.id')}", [
        'status' => 'sakit',
        'catatan' => 'Koreksi oleh kepala pengasuhan',
    ])->assertOk();

    expect(AuditLog::query()->where('entitas', 'kehadiran')->count())->toBe(2);
});
