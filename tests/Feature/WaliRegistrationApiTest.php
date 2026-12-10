<?php

use App\Enums\Role;
use App\Enums\TipeNotifikasi;
use App\Jobs\SendNotifikasiPush;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Services\NotifyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['app.env' => 'local']);
});

/**
 * @return array{0: User, 1: Wali, 2: Santri}
 */
function fr16WaliSantri(): array
{
    $user = User::factory()->create(['role' => Role::Wali]);
    $wali = Wali::factory()->for($user)->create([
        'nama' => 'Wali Tercatat',
        'no_hp' => '081234567890',
    ]);
    $santri = Santri::factory()->for($wali)->create(['nis' => '20260001']);

    return [$user, $wali, $santri];
}

/**
 * @return array<string, string>
 */
function fr16RegistrationPayload(array $overrides = []): array
{
    return array_merge([
        'nama' => 'Wali Baru',
        'nis' => '20260001',
        'no_hp' => '081111111111',
        'email' => 'wali.baru@example.test',
        'password' => 'Password123',
        'password_confirmation' => 'Password123',
    ], $overrides);
}

function fr16Token(User $user): string
{
    return $user->createToken('fr16-test', ['access'])->plainTextToken;
}

it('AC-16.1, AC-16.2, AC-16.3 and AC-16.7 create and audit an additional wali account', function () {
    [$primaryUser, $wali, $santri] = fr16WaliSantri();
    $payload = fr16RegistrationPayload();

    $response = $this->postJson('/api/v1/auth/register/wali', $payload)
        ->assertCreated()
        ->assertJsonPath('data.name', 'Wali Baru')
        ->assertJsonPath('data.email', 'wali.baru@example.test')
        ->assertJsonPath('data.role', 'wali')
        ->assertJsonMissingPath('data.password');

    $newUser = User::query()->where('email', $payload['email'])->firstOrFail();

    $this->assertDatabaseHas('wali_accounts', [
        'wali_id' => $wali->id,
        'user_id' => $newUser->id,
    ]);
    $this->assertDatabaseHas('walis', [
        'id' => $wali->id,
        'user_id' => $primaryUser->id,
        'nama' => 'Wali Tercatat',
        'no_hp' => '081234567890',
    ]);
    $this->assertDatabaseHas('santris', [
        'id' => $santri->id,
        'wali_id' => $wali->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $newUser->id,
        'aksi' => 'create',
        'entitas' => 'users',
        'entitas_id' => (string) $newUser->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $newUser->id,
        'aksi' => 'create',
        'entitas' => 'wali_accounts',
        'entitas_id' => (string) $newUser->id,
    ]);

    expect(DB::table('audit_log')->get()->toJson())
        ->not->toContain($payload['password'])
        ->and($newUser->role)->toBe(Role::Wali);

    $this->postJson('/api/v1/auth/login', [
        'username' => $payload['email'],
        'password' => $payload['password'],
    ])->assertOk()
        ->assertJsonPath('data.user.role', 'wali');
});

it('AC-16.4 returns a generic 422 when the NIS does not identify a santri', function () {
    [$primaryUser, $wali] = fr16WaliSantri();
    $payload = fr16RegistrationPayload(['nis' => 'NIS-TIDAK-TERDAFTAR']);

    $this->postJson('/api/v1/auth/register/wali', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.0.field', 'nis')
        ->assertJsonPath('error.details.0.message', 'Data pendaftaran tidak dapat diverifikasi.');

    $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    $this->assertDatabaseMissing('wali_accounts', ['wali_id' => $wali->id]);
    $this->assertDatabaseMissing('audit_log', ['user_id' => $primaryUser->id, 'aksi' => 'create']);
});

it('AC-16.4 returns 422 and creates nothing when the email is already in use', function () {
    [$primaryUser, $wali] = fr16WaliSantri();
    $payload = fr16RegistrationPayload(['email' => $primaryUser->email]);

    $this->postJson('/api/v1/auth/register/wali', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.0.field', 'email')
        ->assertJsonPath('error.details.0.message', 'Email sudah terdaftar.');

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseMissing('wali_accounts', ['wali_id' => $wali->id]);
});

it('AC-16.4 returns localized errors for required fields and a mismatched password confirmation', function () {
    $this->postJson('/api/v1/auth/register/wali', [])
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'nama', 'message' => 'Nama lengkap wali wajib diisi.'])
        ->assertJsonFragment(['field' => 'nis', 'message' => 'NIS santri wajib diisi.'])
        ->assertJsonFragment(['field' => 'no_hp', 'message' => 'Nomor WhatsApp wajib diisi.'])
        ->assertJsonFragment(['field' => 'email', 'message' => 'Email wajib diisi.'])
        ->assertJsonFragment(['field' => 'password', 'message' => 'Kata sandi wajib diisi.'])
        ->assertJsonFragment(['field' => 'password_confirmation', 'message' => 'Konfirmasi kata sandi wajib diisi.']);

    $this->postJson('/api/v1/auth/register/wali', fr16RegistrationPayload([
        'password_confirmation' => 'PasswordLain123',
    ]))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'password', 'message' => 'Konfirmasi kata sandi tidak cocok.']);
});

it('AC-16.4 rejects passwords without letters or numbers', function (string $password, string $message) {
    $this->postJson('/api/v1/auth/register/wali', fr16RegistrationPayload([
        'password' => $password,
        'password_confirmation' => $password,
    ]))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'password', 'message' => $message]);
})->with([
    'letters are required' => ['12345678', 'kata sandi harus mengandung setidaknya satu huruf.'],
    'numbers are required' => ['Password', 'kata sandi harus mengandung setidaknya satu angka.'],
    'minimum length is eight characters' => ['Abc123', 'kata sandi minimal harus terdiri dari 8 karakter.'],
]);

it('AC-16.4 rejects an invalid email address', function () {
    $this->postJson('/api/v1/auth/register/wali', fr16RegistrationPayload([
        'email' => 'alamat-email-tidak-valid',
    ]))->assertUnprocessable()
        ->assertJsonFragment(['field' => 'email', 'message' => 'Format email tidak valid.']);
});

it('AC-16.5 returns 404 outside the local environment without creating an account', function () {
    [, $wali] = fr16WaliSantri();
    $payload = fr16RegistrationPayload();
    config(['app.env' => 'production']);

    $this->postJson('/api/v1/auth/register/wali', $payload)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    $this->assertDatabaseMissing('wali_accounts', ['wali_id' => $wali->id]);
});

it('AC-16.6 limits the new account to santri linked to the matched wali profile', function () {
    [, $wali, $santri] = fr16WaliSantri();
    $siblingSantri = Santri::factory()->for($wali)->create(['nis' => '20260003']);
    $foreignSantri = Santri::factory()->create(['nis' => '20260002']);
    $this->postJson('/api/v1/auth/register/wali', fr16RegistrationPayload())->assertCreated();
    $newUser = User::query()->where('email', 'wali.baru@example.test')->firstOrFail();
    $token = fr16Token($newUser);

    $this->withToken($token)->getJson('/api/v1/wali/santri')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['id' => $santri->id])
        ->assertJsonFragment(['id' => $siblingSantri->id]);
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$santri->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $santri->id);
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$siblingSantri->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $siblingSantri->id);
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$foreignSantri->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->withToken(fr16Token(User::query()->findOrFail($wali->user_id)))
        ->getJson("/api/v1/wali/santri/{$santri->id}")
        ->assertOk();
});

it('AC-16.8 sends wali notifications to both the primary and additional accounts', function () {
    [, $wali, $santri] = fr16WaliSantri();
    $this->postJson('/api/v1/auth/register/wali', fr16RegistrationPayload())->assertCreated();
    $newUser = User::query()->where('email', 'wali.baru@example.test')->firstOrFail();
    Queue::fake([SendNotifikasiPush::class]);

    app(NotifyService::class)->notify(
        $santri->id,
        TipeNotifikasi::KehadiranAlpa,
        'Santri alpa',
        'Santri tercatat alpa pada kegiatan wajib.',
        'kehadiran',
        41,
    );

    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $wali->user_id,
        'tipe' => TipeNotifikasi::KehadiranAlpa->value,
        'ref_type' => 'kehadiran',
        'ref_id' => 41,
    ]);
    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $newUser->id,
        'tipe' => TipeNotifikasi::KehadiranAlpa->value,
        'ref_type' => 'kehadiran',
        'ref_id' => 41,
    ]);
    Queue::assertPushed(SendNotifikasiPush::class, 2);
});
