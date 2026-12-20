<?php

use App\Enums\KategoriKegiatan;
use App\Enums\Role;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Santri;
use App\Models\User;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('FR-03 development seeder creates shared activity types and examples idempotently', function () {
    $seeder = app(DevelopmentDataSeeder::class);

    $seeder->run();

    expect(JenisKegiatan::query()->count())->toBe(5)
        ->and(Aktivitas::query()->count())->toBe(19);

    $firstThreeSantris = Santri::query()->orderBy('id')->limit(3)->get();

    foreach ($firstThreeSantris as $index => $santri) {
        expect($santri->aktivitas()->count())->toBeGreaterThanOrEqual($index < 2 ? 5 : 3);
    }

    expect(Aktivitas::query()->whereHas('jenisKegiatan', fn ($query) => $query
        ->where('kategori', KategoriKegiatan::Tahfidz))
        ->whereNotNull('detail')
        ->count())->toBeGreaterThanOrEqual(5);

    $seeder->run();

    expect(JenisKegiatan::query()->count())->toBe(5)
        ->and(Aktivitas::query()->count())->toBe(19);
});

it('FR-01 development seeder creates login-ready accounts for every role idempotently', function () {
    $password = 'DevelopmentSeed123!';
    config(['app.admin.password' => $password]);

    $expectedAccounts = [
        'dev-admin' => Role::Admin,
        'ahmad-fauzi' => Role::Pimpinan,
        'dev-kepala-pengasuhan' => Role::KepalaPengasuhan,
        'siti-aminah' => Role::Bendahara,
        'muhammad-rizki' => Role::Ustadz,
        'abdul-rahman' => Role::Ustadz,
        'ahmad-fauzan' => Role::Ustadz,
        'budi-santoso' => Role::Wali,
        'siti-rahmawati' => Role::Wali,
        'andi-pratama' => Role::Wali,
        'dewi-lestari' => Role::Wali,
        'rudi-hermawan' => Role::Wali,
    ];

    $legacyUsernames = [
        'ahmad-fauzi' => 'dev-pimpinan',
        'siti-aminah' => 'dev-bendahara',
        'muhammad-rizki' => '081200000001',
        'abdul-rahman' => '081200000002',
        'ahmad-fauzan' => '081200000003',
        'budi-santoso' => '081300000001',
        'siti-rahmawati' => '081300000002',
        'andi-pratama' => '081300000003',
        'dewi-lestari' => '081300000004',
        'rudi-hermawan' => '081300000005',
    ];

    foreach ($legacyUsernames as $username => $legacyUsername) {
        User::factory()->create([
            'username' => $legacyUsername,
            'phone' => str_starts_with($legacyUsername, '08') ? $legacyUsername : null,
            'role' => $expectedAccounts[$username],
        ]);
    }

    $seeder = app(DevelopmentDataSeeder::class);
    $seeder->run();

    $users = User::query()->whereIn('username', array_keys($expectedAccounts))->get()->keyBy('username');

    expect($users)->toHaveCount(12);

    foreach ($expectedAccounts as $username => $role) {
        $user = $users->get($username);

        expect($user)->not->toBeNull()
            ->and($user->role)->toBe($role)
            ->and($user->is_active)->toBeTrue()
            ->and($user->must_change_password)->toBeFalse()
            ->and(Hash::check($password, $user->password))->toBeTrue();
    }

    $wali = $users->get('budi-santoso');

    expect($wali->email)->toBe('wali.dev.1@example.test');

    $this->postJson('/api/v1/auth/login', [
        'username' => $wali->email,
        'password' => $password,
    ])->assertOk()
        ->assertJsonPath('data.user.username', 'budi-santoso')
        ->assertJsonPath('data.user.role', Role::Wali->value);

    $seeder->run();

    expect(User::query()->whereIn('username', array_keys($expectedAccounts))->count())->toBe(12)
        ->and(User::query()->count())->toBe(12);
});

it('allows seeded accounts to log in with the testing password when none is configured', function () {
    config(['app.admin.password' => null]);

    app(DevelopmentDataSeeder::class)->run();

    $this->postJson('/api/v1/auth/login', [
        'username' => 'muhammad-rizki',
        'password' => 'SeedTest!2026',
    ])->assertOk()
        ->assertJsonPath('data.user.username', 'muhammad-rizki')
        ->assertJsonPath('data.user.role', Role::Ustadz->value);
});

it('allows admins to reset the password of a seeded wali account', function () {
    config(['app.admin.password' => 'DevelopmentSeed123!']);
    $this->seed(DevelopmentDataSeeder::class);

    $admin = User::query()->where('username', 'dev-admin')->firstOrFail();
    $wali = User::query()->where('username', 'budi-santoso')->firstOrFail();
    $wali->createToken('existing-wali-session');

    $response = $this->withToken($admin->createToken('admin-session')->plainTextToken)
        ->postJson("/api/v1/users/{$wali->id}/reset-password")
        ->assertOk()
        ->assertJsonPath('data.id', $wali->id)
        ->assertJsonPath('data.role', Role::Wali->value)
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonStructure(['data' => ['temporary_password']]);

    $temporaryPassword = $response->json('data.temporary_password');
    expect(Hash::check($temporaryPassword, $wali->fresh()->password))->toBeTrue()
        ->and($wali->tokens()->count())->toBe(0);

    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'update',
        'entitas' => 'users',
        'entitas_id' => $wali->id,
    ]);
});
