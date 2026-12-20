<?php

use App\Enums\Role;
use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function systemSettingsApiUser(Role $role): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function systemSettingsApiPayload(): array
{
    return [
        'bobot_skor' => [
            'ibadah' => 30,
            'kehadiran_harian' => 25,
            'tahfidz' => 20,
            'disiplin' => 25,
        ],
        'peringatan_dini' => [
            'alpa_berturut_turut' => 3,
            'poin_pelanggaran' => 35,
            'penurunan_skor_dua_minggu' => 15,
            'keterlambatan_tagihan' => 7,
        ],
        'jadwal_rapor' => [
            'hari' => 5,
            'jam' => '16:00',
            'pesan_pembuka' => 'Semoga rapor ini menjadi bekal untuk tumbuh lebih baik setiap minggu.',
            'siapkan_jam_sebelum' => 24,
        ],
        'keuangan' => [
            'termin_cicilan_maksimal' => 3,
            'pembulatan_infak' => 5000,
        ],
    ];
}

function systemSettingsApiToken(User $user): string
{
    return $user->createToken('system-settings-test', ['access'])->plainTextToken;
}

it('returns persisted and default system settings to admins and pimpinan', function () {
    $admin = systemSettingsApiUser(Role::Admin);
    $this->withToken(systemSettingsApiToken($admin))
        ->getJson('/api/v1/pengaturan/sistem')
        ->assertOk()
        ->assertJsonPath('data.bobot_skor.ibadah', 30)
        ->assertJsonPath('data.bobot_skor.kehadiran_harian', 25)
        ->assertJsonPath('data.peringatan_dini.alpa_berturut_turut', 3)
        ->assertJsonPath('data.jadwal_rapor.hari', 5)
        ->assertJsonPath('data.jadwal_rapor.jam', '16:00')
        ->assertJsonPath('data.keuangan.pembulatan_infak', 5000);

    $pimpinan = systemSettingsApiUser(Role::Pimpinan);
    $this->withToken(systemSettingsApiToken($pimpinan))
        ->getJson('/api/v1/pengaturan/sistem')
        ->assertOk()
        ->assertJsonPath('data.keuangan.termin_cicilan_maksimal', 3);
});

it('saves all system settings and the report schedule for admins', function () {
    $admin = systemSettingsApiUser(Role::Admin);
    $payload = systemSettingsApiPayload();
    $payload['bobot_skor']['ibadah'] = 35;
    $payload['bobot_skor']['kehadiran_harian'] = 20;
    $payload['jadwal_rapor']['hari'] = 6;
    $payload['jadwal_rapor']['jam'] = '15:30';
    $payload['keuangan']['pembulatan_infak'] = 10000;

    $this->withToken(systemSettingsApiToken($admin))
        ->putJson('/api/v1/pengaturan/sistem', $payload)
        ->assertOk()
        ->assertJsonPath('data.bobot_skor.ibadah', 35)
        ->assertJsonPath('data.bobot_skor.kehadiran_harian', 20)
        ->assertJsonPath('data.jadwal_rapor.hari', 6)
        ->assertJsonPath('data.jadwal_rapor.jam', '15:30')
        ->assertJsonPath('data.keuangan.pembulatan_infak', 10000);

    $this->assertDatabaseHas('pengaturan', [
        'kunci' => 'sistem',
        'diubah_oleh' => $admin->id,
    ]);
    $this->assertDatabaseHas('pengaturan', [
        'kunci' => 'rapor',
        'diubah_oleh' => $admin->id,
    ]);
    expect(Pengaturan::query()->where('kunci', 'sistem')->value('nilai')['bobot_skor']['ibadah'])->toBe(35);
});

it('rejects invalid weight totals without persisting settings', function () {
    $admin = systemSettingsApiUser(Role::Admin);
    $payload = systemSettingsApiPayload();
    $payload['bobot_skor']['disiplin'] = 24;

    $this->withToken(systemSettingsApiToken($admin))
        ->putJson('/api/v1/pengaturan/sistem', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.details.0.field', 'bobot_skor')
        ->assertJsonPath('error.details.0.message', 'Total bobot skor karakter harus tepat 100%.');

    $this->assertDatabaseMissing('pengaturan', ['kunci' => 'sistem']);
    $this->assertDatabaseMissing('pengaturan', ['kunci' => 'rapor']);
});

it('forbids pimpinan from updating system settings', function () {
    $pimpinan = systemSettingsApiUser(Role::Pimpinan);
    $this->withToken(systemSettingsApiToken($pimpinan))
        ->putJson('/api/v1/pengaturan/sistem', systemSettingsApiPayload())
        ->assertForbidden();
});

it('returns an unauthenticated error when no access token is provided', function () {
    $this->getJson('/api/v1/pengaturan/sistem')
        ->assertUnauthorized();
});
