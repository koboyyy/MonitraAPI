<?php

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

function fr03JenisUser(Role $role): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr03JenisToken(User $user): string
{
    return $user->createToken('fr03-jenis-kegiatan-test', ['access'])->plainTextToken;
}

function fr03JenisPayload(array $attributes = []): array
{
    return [
        'nama' => 'Tahfidz Pagi',
        'kategori' => 'tahfidz',
        'hari' => [1, 3, 5],
        'jam_mulai' => '05:00',
        'jam_selesai' => '06:00',
        'wajib' => true,
        'is_active' => true,
        ...$attributes,
    ];
}

it('AC-03.6 allows staff roles to read jenis kegiatan and supports active and category filters', function () {
    $active = JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Ibadah,
        'is_active' => true,
    ]);
    $inactive = JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Ibadah,
        'is_active' => false,
    ]);
    JenisKegiatan::factory()->create([
        'kategori' => KategoriKegiatan::Tahfidz,
        'is_active' => true,
    ]);

    foreach ([Role::Admin, Role::Pimpinan, Role::KepalaPengasuhan, Role::Bendahara, Role::Ustadz] as $role) {
        $user = fr03JenisUser($role);
        $this->withToken(fr03JenisToken($user))->getJson('/api/v1/jenis-kegiatan?aktif=1&kategori=ibadah')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        Auth::forgetGuards();
        $this->withToken(fr03JenisToken($user))->getJson("/api/v1/jenis-kegiatan/{$inactive->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $inactive->id);
        Auth::forgetGuards();
    }

    $waliUser = fr03JenisUser(Role::Wali);
    Wali::factory()->for($waliUser)->create();
    $this->withToken(fr03JenisToken($waliUser))->getJson('/api/v1/jenis-kegiatan')
        ->assertForbidden();
});

it('AC-03.6 validates jenis kegiatan schedules and records master mutations in audit log', function () {
    $admin = fr03JenisUser(Role::Admin);
    $token = fr03JenisToken($admin);

    $created = $this->withToken($token)->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload())
        ->assertCreated()
        ->assertJsonPath('data.nama', 'Tahfidz Pagi')
        ->assertJsonPath('data.hari', [1, 3, 5]);
    $id = $created->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload(['hari' => [1, 1]]))
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'hari.0']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload(['hari' => [7]]))
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'hari.0']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload([
        'jam_mulai' => '06:00',
        'jam_selesai' => '06:00',
    ]))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'jam_selesai']);

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/jenis-kegiatan/{$id}", [
        'nama' => 'Tahfidz Pagi Terjadwal',
    ])->assertOk()
        ->assertJsonPath('data.nama', 'Tahfidz Pagi Terjadwal');

    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'create',
        'entitas' => 'jenis_kegiatan',
        'entitas_id' => (string) $id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'update',
        'entitas' => 'jenis_kegiatan',
        'entitas_id' => (string) $id,
    ]);
});

it('AC-03.6 deactivates an in-use jenis kegiatan and hard deletes only unused records', function () {
    $admin = fr03JenisUser(Role::Admin);
    $token = fr03JenisToken($admin);
    $used = JenisKegiatan::factory()->create();
    $activity = Aktivitas::factory()->for(Santri::factory()->create())->for($used, 'jenisKegiatan')->create();
    $unused = JenisKegiatan::factory()->create();

    $this->withToken($token)->deleteJson("/api/v1/jenis-kegiatan/{$used->id}")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);
    expect(JenisKegiatan::query()->find($used->id)->is_active)->toBeFalse()
        ->and(Aktivitas::query()->whereKey($activity->id)->exists())->toBeTrue();

    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/jenis-kegiatan/{$unused->id}")
        ->assertNoContent();
    expect(JenisKegiatan::query()->whereKey($unused->id)->exists())->toBeFalse();

    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'delete',
        'entitas' => 'jenis_kegiatan',
        'entitas_id' => (string) $unused->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'delete',
        'entitas' => 'jenis_kegiatan',
        'entitas_id' => (string) $used->id,
    ]);
});

it('AC-03.6 rejects writes to jenis kegiatan from every non-admin role', function (Role $role) {
    $user = fr03JenisUser($role);
    $jenis = JenisKegiatan::factory()->create();
    $token = fr03JenisToken($user);

    $this->withToken($token)->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload())
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/jenis-kegiatan/{$jenis->id}", ['nama' => 'Changed'])
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->deleteJson("/api/v1/jenis-kegiatan/{$jenis->id}")
        ->assertForbidden();
})->with([
    'pimpinan' => Role::Pimpinan,
    'kepala pengasuhan' => Role::KepalaPengasuhan,
    'bendahara' => Role::Bendahara,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('AC-03.6 rejects invalid kategori values', function () {
    $admin = fr03JenisUser(Role::Admin);

    $this->withToken(fr03JenisToken($admin))->postJson('/api/v1/jenis-kegiatan', fr03JenisPayload([
        'kategori' => 'kehadiran',
    ]))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'kategori']);
});
