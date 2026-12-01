<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

function fr01User(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'name' => 'Pengguna Uji',
        'username' => 'pengguna-uji',
        'email' => null,
        'phone' => null,
        'password' => 'Rahasia123',
        'role' => Role::Ustadz,
        'is_active' => true,
        'must_change_password' => false,
        'failed_login_count' => 0,
    ], $attributes));
}

function fr01Token(User $user, array $abilities = ['access'], ?DateTimeInterface $expiresAt = null): string
{
    return $user->createToken('feature-test', $abilities, $expiresAt)->plainTextToken;
}

it('AC-01.1 issues an access token and a refresh token for valid credentials', function () {
    $this->travelTo(now()->startOfSecond());
    $user = fr01User(['username' => 'admin-uji', 'role' => Role::Admin]);

    $response = $this->postJson('/api/v1/auth/login', [
        'username' => 'admin-uji',
        'password' => 'Rahasia123',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.user.username', 'admin-uji')
        ->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'expires_in', 'user']]);
    $this->assertDatabaseCount('personal_access_tokens', 2);
    $this->assertDatabaseHas('audit_log', ['user_id' => $user->id, 'aksi' => 'login']);

    $accessToken = PersonalAccessToken::query()->where('name', 'like', '%:access')->firstOrFail();
    $refreshToken = PersonalAccessToken::query()->where('name', 'like', '%:refresh')->firstOrFail();
    expect($accessToken->expires_at->toDateTimeString())->toBe(now()->addMinutes(15)->toDateTimeString());
    expect($refreshToken->expires_at->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString());
});

it('AC-01.1 returns a generic 401 for incorrect credentials and audits the attempt', function () {
    $user = fr01User(['username' => 'nama-terdaftar']);

    $this->postJson('/api/v1/auth/login', [
        'username' => 'nama-terdaftar',
        'password' => 'Salah123',
    ])->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertJsonPath('error.message', 'Username atau password salah');

    $this->postJson('/api/v1/auth/login', [
        'username' => 'tidak-terdaftar',
        'password' => 'Salah123',
    ])->assertUnauthorized()
        ->assertJsonPath('error.message', 'Username atau password salah');

    $this->assertDatabaseHas('audit_log', ['user_id' => $user->id, 'aksi' => 'login_gagal']);
    $this->assertDatabaseHas('audit_log', ['user_id' => null, 'aksi' => 'login_gagal']);
});

it('AC-01.1 accepts email as the login identity', function () {
    fr01User([
        'username' => 'email-login',
        'email' => 'login@example.test',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'username' => 'login@example.test',
        'password' => 'Rahasia123',
    ])->assertOk()
        ->assertJsonPath('data.user.username', 'email-login');
});

it('AC-01.2 locks the account for fifteen minutes after five failed logins', function () {
    $this->travelTo(now()->startOfSecond());
    $user = fr01User(['username' => 'terkunci']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', [
            'username' => 'terkunci',
            'password' => 'Salah123',
        ])->assertUnauthorized();
    }

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'failed_login_count' => 5,
        'locked_until' => now()->addMinutes(15)->toDateTimeString(),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'username' => 'terkunci',
        'password' => 'Rahasia123',
    ])->assertUnauthorized()
        ->assertJsonPath('error.message', 'Username atau password salah');
});

it('AC-01.2 resets the failed count after the lock expires and a login succeeds', function () {
    $this->travelTo(now()->startOfSecond());
    $user = fr01User(['username' => 'lock-expired']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', [
            'username' => 'lock-expired',
            'password' => 'Salah123',
        ])->assertUnauthorized();
    }

    $this->travelTo(now()->addMinutes(15)->addSecond());

    $this->postJson('/api/v1/auth/login', [
        'username' => 'lock-expired',
        'password' => 'Rahasia123',
    ])->assertOk();

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'failed_login_count' => 0,
        'locked_until' => null,
    ]);
});

it('AC-01.3 rejects inactive accounts at login and rejects their existing access tokens', function () {
    $user = fr01User(['is_active' => false]);
    $token = fr01Token($user);

    $this->postJson('/api/v1/auth/login', [
        'username' => 'pengguna-uji',
        'password' => 'Rahasia123',
    ])->assertUnauthorized()
        ->assertJsonPath('error.message', 'Username atau password salah');

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('AC-01.4 requires a password change before granting access to other endpoints', function () {
    $user = fr01User([
        'role' => Role::Admin,
        'must_change_password' => true,
    ]);
    $token = fr01Token($user);

    $this->withToken($token)->getJson('/api/v1/users')->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    Auth::forgetGuards();

    $token = fr01Token($user);
    $this->withToken($token)->putJson('/api/v1/auth/password', [
        'current_password' => 'Rahasia123',
        'password' => 'Password456',
        'password_confirmation' => 'Password456',
    ])->assertOk();

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'must_change_password' => false,
    ]);
});

it('AC-01.5 denies user listing to roles outside the user read matrix', function (Role $role) {
    $user = fr01User(['role' => $role]);

    $this->withToken(fr01Token($user))->getJson('/api/v1/users')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
})->with([
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'bendahara' => Role::Bendahara,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('AC-01.5 allows admin and pimpinan to read users', function (Role $role) {
    $user = fr01User(['role' => $role]);

    $this->withToken(fr01Token($user))->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['page', 'per_page', 'total']]);
})->with([
    'admin' => Role::Admin,
    'pimpinan' => Role::Pimpinan,
]);

it('AC-01.5 denies pimpinan user creation with a 403 response', function () {
    $pimpinan = fr01User(['role' => Role::Pimpinan, 'username' => 'pimpinan-create']);

    $this->withToken(fr01Token($pimpinan))->postJson('/api/v1/users', [
        'name' => 'Tidak Diizinkan',
        'username' => 'tidak-diizinkan',
        'password' => 'Password123',
        'role' => Role::Ustadz->value,
    ])->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('AC-01.7 rotates refresh tokens and rejects the previous token', function () {
    $user = fr01User();
    fr01Token($user);
    $refreshToken = fr01Token($user, ['refresh'], now()->addDays(7));

    $response = $this->withToken($refreshToken)->postJson('/api/v1/auth/refresh');

    $response->assertOk()
        ->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'expires_in', 'user']]);
    $this->assertDatabaseCount('personal_access_tokens', 3);

    Auth::forgetGuards();
    $this->withToken($refreshToken)->postJson('/api/v1/auth/refresh')
        ->assertUnauthorized();
});

it('AC-01.7 rejects an expired refresh token', function () {
    $user = fr01User();
    $refreshToken = fr01Token($user, ['refresh'], now()->subSecond());

    $this->withToken($refreshToken)->postJson('/api/v1/auth/refresh')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('AC-01.7 rejects a revoked refresh token', function () {
    $user = fr01User();
    $refreshToken = fr01Token($user, ['refresh']);
    $user->tokens()->delete();

    $this->withToken($refreshToken)->postJson('/api/v1/auth/refresh')
        ->assertUnauthorized();
});

it('AC-01.7 rejects access tokens on refresh and refresh tokens on regular routes', function () {
    $user = fr01User();
    $accessToken = fr01Token($user);
    $refreshToken = fr01Token($user, ['refresh']);

    $this->withToken($accessToken)->postJson('/api/v1/auth/refresh')->assertUnauthorized();

    Auth::forgetGuards();
    $this->withToken($refreshToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('AC-01.7 revokes both tokens on logout', function () {
    $user = fr01User();
    $login = $this->postJson('/api/v1/auth/login', [
        'username' => 'pengguna-uji',
        'password' => 'Rahasia123',
    ])->assertOk();
    $accessToken = $login->json('data.access_token');

    $this->withToken($accessToken)->postJson('/api/v1/auth/logout')->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    Auth::forgetGuards();
    $this->withToken($accessToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('AC-01.8 audits user creation and update without exposing password data', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-crud']);
    $token = fr01Token($admin);

    $created = $this->withToken($token)->postJson('/api/v1/users', [
        'name' => 'Santri Pengurus',
        'username' => 'pengurus-baru',
        'email' => 'pengurus@example.test',
        'phone' => '08123456789',
        'password' => 'Awal12345',
        'role' => Role::Ustadz->value,
    ])->assertCreated()
        ->assertJsonPath('data.username', 'pengurus-baru')
        ->assertJsonMissingPath('data.password');

    $userId = $created->json('data.id');
    $this->withToken($token)->putJson("/api/v1/users/{$userId}", [
        'name' => 'Nama Diubah',
        'phone' => '08111111111',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Nama Diubah');

    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'create',
        'entitas' => 'users',
        'entitas_id' => $userId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'update',
        'entitas' => 'users',
        'entitas_id' => $userId,
    ]);

    $auditValues = DB::table('audit_log')->get()->toJson();
    expect($auditValues)
        ->not->toContain('Awal12345')
        ->not->toContain('password_hash')
        ->not->toContain('access_token')
        ->not->toContain('refresh_token');
});

it('AC-01.8 audits password reset but returns the temporary password only in the response', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-reset']);
    $target = fr01User(['username' => 'target-reset']);

    $response = $this->withToken(fr01Token($admin))
        ->postJson("/api/v1/users/{$target->id}/reset-password")
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonStructure(['data' => ['temporary_password']]);

    $temporaryPassword = $response->json('data.temporary_password');
    expect($temporaryPassword)->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('users', [
        'id' => $target->id,
        'must_change_password' => true,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'update',
        'entitas' => 'users',
        'entitas_id' => $target->id,
    ]);

    expect(DB::table('audit_log')->get()->toJson())
        ->not->toContain($temporaryPassword)
        ->not->toContain('password');
});

it('AC-01.8 audits a failed login without writing submitted credentials', function () {
    fr01User(['username' => 'audit-gagal']);

    $this->postJson('/api/v1/auth/login', [
        'username' => 'audit-gagal',
        'password' => 'KataRahasia123',
    ])->assertUnauthorized();

    $auditValues = DB::table('audit_log')->get()->toJson();
    expect($auditValues)
        ->toContain('login_gagal')
        ->not->toContain('KataRahasia123')
        ->not->toContain('password_hash');
});

it('AC-01.8 audits status changes and revokes every token of a disabled user', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-status']);
    $target = fr01User(['username' => 'target-status']);
    $targetAccessToken = fr01Token($target);
    fr01Token($target, ['refresh']);

    $this->withToken(fr01Token($admin))->patchJson("/api/v1/users/{$target->id}/status", [
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('data.is_active', false);

    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'update',
        'entitas' => 'users',
        'entitas_id' => $target->id,
    ]);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);

    Auth::forgetGuards();
    $this->withToken($targetAccessToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('rejects duplicate usernames with a localized 422 validation error', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-duplicate']);
    fr01User(['username' => 'sudah-ada']);

    $this->withToken(fr01Token($admin))->postJson('/api/v1/users', [
        'name' => 'Duplikat',
        'username' => 'sudah-ada',
        'password' => 'Valid1234',
        'role' => Role::Ustadz->value,
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.0.field', 'username');
});

it('rejects weak passwords with a localized 422 validation error', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-password']);

    $this->withToken(fr01Token($admin))->postJson('/api/v1/users', [
        'name' => 'Password Lemah',
        'username' => 'password-lemah',
        'password' => 'abcdefgh',
        'role' => Role::Ustadz->value,
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.0.field', 'password');
});

it('does not allow admin CRUD operations to create or mutate wali accounts', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-wali-guard']);
    $wali = fr01User(['role' => Role::Wali, 'username' => 'wali-otomatis']);
    $token = fr01Token($admin);

    $this->withToken($token)->postJson('/api/v1/users', [
        'name' => 'Wali Otomatis',
        'username' => 'wali-baru',
        'password' => 'Password123',
        'role' => Role::Wali->value,
    ])->assertUnprocessable()
        ->assertJsonPath('error.details.0.field', 'role');

    $this->withToken($token)->patchJson("/api/v1/users/{$wali->id}/status", [
        'is_active' => false,
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->assertDatabaseHas('users', ['id' => $wali->id, 'is_active' => true]);
});

it('prevents an administrator from disabling their own account with a 409 response', function () {
    $admin = fr01User(['role' => Role::Admin, 'username' => 'admin-sendiri']);

    $this->withToken(fr01Token($admin))->patchJson("/api/v1/users/{$admin->id}/status", [
        'is_active' => false,
    ])->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => true]);
});

it('returns JSON errors even when the API request does not accept JSON', function () {
    $this->get('/api/v1/users', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertHeader('content-type', 'application/json');
});

it('limits login requests to ten attempts per IP per minute', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/v1/auth/login', [
            'username' => 'rate-limit-test',
            'password' => 'Salah123',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/login', [
        'username' => 'rate-limit-test',
        'password' => 'Salah123',
    ])->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('applies configured CORS and security headers to API health responses', function () {
    config(['cors.allowed_origins' => ['https://client.example.test']]);

    $this->get('/healthz', ['Origin' => 'https://client.example.test'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://client.example.test')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY');

    $this->get('/api/v1/users', ['Origin' => 'https://client.example.test'])
        ->assertUnauthorized()
        ->assertHeader('Access-Control-Allow-Origin', 'https://client.example.test')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('returns a structured 404 when an administrator requests a missing user', function () {
    $admin = fr01User(['role' => Role::Admin]);

    $this->withToken(fr01Token($admin))->getJson('/api/v1/users/999999')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND')
        ->assertJsonPath('error.message', 'Data tidak ditemukan.');
});

it('returns a generic structured 500 without exposing exception details', function () {
    Route::get('/api/v1/test-internal-error', static function (): never {
        throw new RuntimeException('internal-secret');
    });

    $this->getJson('/api/v1/test-internal-error')
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'INTERNAL_ERROR')
        ->assertJsonPath('error.message', 'Terjadi kesalahan internal.')
        ->assertJsonMissing(['message' => 'internal-secret']);
});

it('seeds one admin account that must change its initial password', function () {
    config([
        'app.admin.name' => 'Admin Seeder',
        'app.admin.username' => 'admin-seeder',
        'app.admin.email' => null,
        'app.admin.phone' => null,
        'app.admin.password' => 'InitialPassword123',
    ]);

    $this->seed();

    $user = User::query()->where('username', 'admin-seeder')->firstOrFail();
    expect($user->role)->toBe(Role::Admin)
        ->and($user->must_change_password)->toBeTrue();
});
