<?php

use App\Enums\Role;
use App\Models\Asrama;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\SantriAccessService;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function fr02User(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'name' => 'Pengguna FR02',
        'username' => 'pengguna-fr02',
        'email' => null,
        'phone' => null,
        'password' => 'Rahasia123',
        'role' => Role::Ustadz,
        'is_active' => true,
        'must_change_password' => false,
        'failed_login_count' => 0,
    ], $attributes));
}

function fr02Token(User $user): string
{
    return $user->createToken('fr02-test', ['access'])->plainTextToken;
}

function fr02SantriAttributes(array $attributes = []): array
{
    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();
    $wali = Wali::factory()->create();

    return array_merge([
        'nis' => fake()->unique()->numerify('########'),
        'nama' => fake()->name(),
        'jenis_kelamin' => 'L',
        'tempat_lahir' => 'Bengkalis',
        'tgl_lahir' => '2010-01-01',
        'alamat' => 'Alamat santri',
        'kelas_id' => $kelas->id,
        'asrama_id' => $asrama->id,
        'wali_id' => $wali->id,
        'tgl_masuk' => '2025-01-01',
        'status' => 'aktif',
    ], $attributes);
}

it('AC-02.1 rejects duplicate NIS and reports required santri fields', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $token = fr02Token($admin);
    $attributes = fr02SantriAttributes(['nis' => '20260001']);

    $this->withToken($token)->postJson('/api/v1/santri', $attributes)->assertCreated();

    $this->withToken($token)->postJson('/api/v1/santri', $attributes)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.0.field', 'nis');

    $this->withToken($token)->postJson('/api/v1/santri', [])
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'nis'])
        ->assertJsonFragment(['field' => 'nama'])
        ->assertJsonFragment(['field' => 'kelas_id'])
        ->assertJsonFragment(['field' => 'wali_id']);
});

it('AC-02.2 creates a wali account and reveals its initial password only once', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $token = fr02Token($admin);

    $created = $this->withToken($token)->postJson('/api/v1/wali', [
        'nama' => 'Wali FR02',
        'no_hp' => '081234567890',
        'alamat' => 'Alamat wali',
        'pekerjaan' => 'Petani',
    ])->assertCreated()
        ->assertJsonPath('data.nama', 'Wali FR02')
        ->assertJsonStructure(['data' => ['id', 'user_id', 'password_awal']]);

    $waliId = $created->json('data.id');
    $passwordAwal = $created->json('data.password_awal');
    $wali = Wali::query()->findOrFail($waliId);
    $user = User::query()->findOrFail($wali->user_id);

    expect($user->role)->toBe(Role::Wali)
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check($passwordAwal, $user->password))->toBeTrue();

    $this->withToken($token)->getJson("/api/v1/wali/{$waliId}")
        ->assertOk()
        ->assertJsonMissingPath('data.password_awal');

    expect(DB::table('audit_log')->get()->toJson())
        ->not->toContain($passwordAwal);
});

it('AC-02.3 lists every child belonging to the authenticated wali', function () {
    $user = fr02User([
        'role' => Role::Wali,
        'username' => 'wali-fr02',
        'phone' => '081111111111',
    ]);
    $wali = Wali::factory()->for($user)->create();
    $first = Santri::factory()->for($wali)->create(['nis' => '20260011']);
    $second = Santri::factory()->for($wali)->create(['nis' => '20260012']);
    $otherWali = Wali::factory()->create();
    Santri::factory()->for($otherWali)->create(['nis' => '20260013']);

    $this->withToken(fr02Token($user))->getJson('/api/v1/wali/santri')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['nis' => $first->nis])
        ->assertJsonFragment(['nis' => $second->nis])
        ->assertJsonMissing(['nis' => '20260013']);
});

it('AC-02.4 returns 409 when deleting a class or dormitory with active santri', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $santri = Santri::factory()->create();
    $token = fr02Token($admin);

    $this->withToken($token)->deleteJson("/api/v1/kelas/{$santri->kelas_id}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    $this->withToken($token)->deleteJson("/api/v1/asrama/{$santri->asrama_id}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    $this->assertModelExists($santri->kelas()->firstOrFail());
    $this->assertModelExists($santri->asrama()->firstOrFail());
});

it('AC-02.5 limits ustadz lists and detail to assigned classes and musyrif dormitories', function () {
    $user = fr02User(['role' => Role::Ustadz]);
    $ustadz = Ustadz::factory()->for($user)->create();
    $assignedClass = Kelas::factory()->create();
    $assignedDormitory = Asrama::factory()->for($ustadz, 'musyrif')->create();
    $unassignedClass = Kelas::factory()->create();
    $wali = Wali::factory()->create();

    $inClass = Santri::factory()->for($assignedClass)->for($wali)->create(['nis' => '20260021']);
    $inDormitory = Santri::factory()->for($assignedDormitory)->for($wali)->create(['nis' => '20260022']);
    $outside = Santri::factory()->for($unassignedClass)->for($wali)->create(['nis' => '20260023']);
    $ustadz->kelas()->attach($assignedClass);

    $token = fr02Token($user);

    $this->withToken($token)->getJson('/api/v1/santri')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['nis' => $inClass->nis])
        ->assertJsonFragment(['nis' => $inDormitory->nis])
        ->assertJsonMissing(['nis' => $outside->nis]);

    $this->withToken($token)->getJson("/api/v1/santri/{$outside->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->withToken($token)->getJson("/api/v1/santri/{$inClass->id}")
        ->assertOk();
});

it('returns the stable zero-valued summary shape for staff and owned wali children', function () {
    $santri = Santri::factory()->create();
    $admin = fr02User(['role' => Role::Admin]);

    $this->withToken(fr02Token($admin))->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.profil.id', $santri->id)
        ->assertJsonPath('data.ringkasan.kehadiran.hadir', 0)
        ->assertJsonPath('data.ringkasan.kehadiran.persentase', null)
        ->assertJsonPath('data.ringkasan.pelanggaran.total_poin', 0)
        ->assertJsonPath('data.ringkasan.perizinan.berjalan', 0)
        ->assertJsonPath('data.ringkasan.keuangan.sisa_tagihan', 0);

    $waliUser = $santri->wali->user;
    expect($waliUser->role)->toBe(Role::Wali)
        ->and($waliUser->must_change_password)->toBeFalse()
        ->and(app(SantriAccessService::class)->waliOwnsSantri($waliUser, $santri->id))->toBeTrue();

    Auth::forgetGuards();
    $waliSummary = $this->withToken(fr02Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/ringkasan");

    $waliSummary->assertOk()
        ->assertJsonPath('data.profil.id', $santri->id);
});

it('creates an ustadz account and stores class and dormitory assignments', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();

    $response = $this->withToken(fr02Token($admin))->postJson('/api/v1/ustadz', [
        'nama' => 'Ustadz Baru',
        'no_hp' => '081234567891',
        'jabatan' => 'Musyrif',
        'kelas_ids' => [$kelas->id],
        'asrama_ids' => [$asrama->id],
    ])->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'user_id', 'password_awal']]);

    $ustadz = Ustadz::query()->findOrFail($response->json('data.id'));

    expect($ustadz->user->role)->toBe(Role::Ustadz)
        ->and($ustadz->user->must_change_password)->toBeTrue()
        ->and($ustadz->kelas->modelKeys())->toBe([$kelas->id])
        ->and($asrama->fresh()->musyrif_id)->toBe($ustadz->id);
});

it('serves the XLSX import template only to administrators', function () {
    $admin = fr02User(['role' => Role::Admin]);

    $this->withToken(fr02Token($admin))->get('/api/v1/santri/import/template')
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('seeds the documented development dataset counts', function () {
    $this->seed(DevelopmentDataSeeder::class);

    expect(Kelas::query()->count())->toBe(2)
        ->and(Asrama::query()->count())->toBe(2)
        ->and(Ustadz::query()->count())->toBe(3)
        ->and(Wali::query()->count())->toBe(5)
        ->and(Santri::query()->count())->toBe(8);
});

it('AC-02.6 imports valid rows and reports invalid rows by spreadsheet row number', function () {
    Storage::fake('local');
    $admin = fr02User(['role' => Role::Admin]);
    Kelas::factory()->create(['nama' => 'Kelas Import']);
    Asrama::factory()->create(['nama' => 'Asrama Import']);
    User::factory()->create([
        'username' => '081200000001',
        'role' => Role::Admin,
    ]);
    $rows = ['nis,nama,jenis_kelamin,tempat_lahir,tgl_lahir,alamat,kelas,asrama,nama_wali,no_hp_wali,tgl_masuk'];

    foreach (range(1, 100) as $row) {
        $nis = $row === 90 ? '20270001' : sprintf('2027%04d', $row);
        $gender = $row === 10 ? 'X' : 'L';
        $className = $row === 50 ? 'Kelas tidak tersedia' : 'Kelas Import';
        $rows[] = implode(',', [
            $nis,
            "Santri {$row}",
            $gender,
            'Bengkalis',
            '2010-01-01',
            'Alamat',
            $className,
            'Asrama Import',
            "Wali {$row}",
            sprintf('0812%08d', $row),
            '2026-01-01',
        ]);
    }

    $upload = UploadedFile::fake()->createWithContent('santri.csv', implode("\n", $rows));

    $preview = $this->withToken(fr02Token($admin))
        ->postJson('/api/v1/santri/import?preview=1', ['file' => $upload])
        ->assertOk()
        ->assertJsonPath('data.valid_count', 97)
        ->assertJsonCount(3, 'data.failed');

    expect(Santri::query()->count())->toBe(0);

    $response = $this->withToken(fr02Token($admin))
        ->postJson('/api/v1/santri/import', ['file' => $upload])
        ->assertOk()
        ->assertJsonPath('data.imported', 97)
        ->assertJsonCount(3, 'data.failed')
        ->assertJsonPath('data.failed.0.row', 11)
        ->assertJsonPath('data.failed.1.row', 51)
        ->assertJsonPath('data.failed.2.row', 91);

    expect(Santri::query()->count())->toBe(97);
    expect(Wali::query()->count())->toBe(97);
    expect(User::query()->where('username', '20270001')->value('role'))->toBe(Role::Wali);
    expect($response->json('data.failed.0.reason'))->toBeString()->not->toBeEmpty();
});

it('AC-02.7 audits data induction creates updates and archives without recording initial passwords', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $token = fr02Token($admin);
    $kelas = Kelas::factory()->create(['nama' => 'Kelas Audit']);

    $this->withToken($token)->postJson('/api/v1/kelas', [
        'nama' => 'Kelas Dibuat',
        'tingkat' => '1',
    ])->assertCreated();

    $this->withToken($token)->putJson("/api/v1/kelas/{$kelas->id}", [
        'nama' => 'Kelas Audit Diubah',
    ])->assertOk();

    $createdSantri = $this->withToken($token)->postJson('/api/v1/santri', fr02SantriAttributes())
        ->assertCreated();
    $santri = Santri::query()->findOrFail($createdSantri->json('data.id'));

    $this->withToken($token)->deleteJson("/api/v1/santri/{$santri->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'keluar');

    $createdWali = $this->withToken($token)->postJson('/api/v1/wali', [
        'nama' => 'Wali Audit',
        'no_hp' => '081222222222',
    ])->assertCreated();

    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'create',
        'entitas' => 'kelas',
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'update',
        'entitas' => 'kelas',
        'entitas_id' => (string) $kelas->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'create',
        'entitas' => 'santri',
        'entitas_id' => (string) $santri->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'delete',
        'entitas' => 'santri',
        'entitas_id' => (string) $santri->id,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => $admin->id,
        'aksi' => 'create',
        'entitas' => 'wali',
    ]);

    expect(DB::table('audit_log')->get()->toJson())
        ->not->toContain('password_awal')
        ->not->toContain($createdWali->json('data.password_awal'));
});

it('forbids non-admin write access to every master-data resource', function (Role $role) {
    $user = fr02User(['role' => $role]);
    $santri = Santri::factory()->create();
    $wali = Wali::factory()->create();
    $ustadz = Ustadz::factory()->create();
    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();
    $token = fr02Token($user);

    foreach ([
        ['/api/v1/santri', ['nis' => 'x']],
        ['/api/v1/wali', ['nama' => 'x']],
        ['/api/v1/ustadz', ['nama' => 'x']],
        ['/api/v1/kelas', ['nama' => 'x']],
        ['/api/v1/asrama', ['nama' => 'x']],
    ] as [$path, $payload]) {
        $this->withToken($token)->postJson($path, $payload)->assertForbidden();
    }

    foreach ([
        "/api/v1/santri/{$santri->id}",
        "/api/v1/wali/{$wali->id}",
        "/api/v1/ustadz/{$ustadz->id}",
        "/api/v1/kelas/{$kelas->id}",
        "/api/v1/asrama/{$asrama->id}",
    ] as $path) {
        $this->withToken($token)->putJson($path, ['nama' => 'x'])->assertForbidden();
        $this->withToken($token)->deleteJson($path)->assertForbidden();
    }
})->with([
    'pimpinan' => Role::Pimpinan,
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'bendahara' => Role::Bendahara,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('allows staff read access and denies wali access to master-data lists', function (Role $role) {
    $user = fr02User(['role' => $role]);
    $token = fr02Token($user);

    foreach (['santri', 'wali', 'ustadz', 'kelas', 'asrama'] as $resource) {
        $this->withToken($token)->getJson("/api/v1/{$resource}")->assertOk();
    }
})->with([
    'pimpinan' => Role::Pimpinan,
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'bendahara' => Role::Bendahara,
    'ustadz' => Role::Ustadz,
]);

it('denies wali access to master-data lists', function () {
    $wali = fr02User(['role' => Role::Wali]);
    $token = fr02Token($wali);

    foreach (['santri', 'wali', 'ustadz', 'kelas', 'asrama'] as $resource) {
        $this->withToken($token)->getJson("/api/v1/{$resource}")->assertForbidden();
    }
});

it('AC-02.7 audits CRUD for empty master records', function () {
    $admin = fr02User(['role' => Role::Admin]);
    $token = fr02Token($admin);

    $kelas = $this->withToken($token)->postJson('/api/v1/kelas', [
        'nama' => 'Kelas CRUD',
        'tingkat' => '3',
    ])->assertCreated();
    $this->withToken($token)->deleteJson("/api/v1/kelas/{$kelas->json('data.id')}")->assertOk();

    $asrama = $this->withToken($token)->postJson('/api/v1/asrama', [
        'nama' => 'Asrama CRUD',
        'kapasitas' => 20,
    ])->assertCreated();
    $this->withToken($token)->putJson("/api/v1/asrama/{$asrama->json('data.id')}", [
        'kapasitas' => 25,
    ])->assertOk();
    $this->withToken($token)->deleteJson("/api/v1/asrama/{$asrama->json('data.id')}")->assertOk();

    $wali = $this->withToken($token)->postJson('/api/v1/wali', [
        'nama' => 'Wali CRUD',
        'no_hp' => '081234567892',
    ])->assertCreated();
    $waliUserId = $wali->json('data.user_id');
    User::query()->findOrFail($waliUserId)->createToken('wali-crud');
    $this->withToken($token)->putJson("/api/v1/wali/{$wali->json('data.id')}", [
        'nama' => 'Wali CRUD Diubah',
    ])->assertOk();
    $this->withToken($token)->deleteJson("/api/v1/wali/{$wali->json('data.id')}")->assertOk();
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $waliUserId]);
    $this->assertDatabaseMissing('users', ['id' => $waliUserId]);

    $ustadz = $this->withToken($token)->postJson('/api/v1/ustadz', [
        'nama' => 'Ustadz CRUD',
        'no_hp' => '081234567893',
    ])->assertCreated();
    $ustadzUserId = $ustadz->json('data.user_id');
    User::query()->findOrFail($ustadzUserId)->createToken('ustadz-crud');
    $this->withToken($token)->putJson("/api/v1/ustadz/{$ustadz->json('data.id')}", [
        'jabatan' => 'Pembina',
    ])->assertOk();
    $this->withToken($token)->deleteJson("/api/v1/ustadz/{$ustadz->json('data.id')}")->assertOk();
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $ustadzUserId]);
    $this->assertDatabaseMissing('users', ['id' => $ustadzUserId]);

    expect(DB::table('audit_log')->where('user_id', $admin->id)->count())->toBeGreaterThanOrEqual(10);
});

it('returns 404 when a wali requests another wali santri through child detail', function () {
    $waliUser = fr02User(['role' => Role::Wali, 'username' => 'wali-pemilik']);
    $wali = Wali::factory()->for($waliUser)->create();
    $otherWali = Wali::factory()->create();
    $otherSantri = Santri::factory()->for($otherWali)->create();

    $this->withToken(fr02Token($waliUser))->getJson("/api/v1/wali/santri/{$otherSantri->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->withToken(fr02Token($waliUser))->getJson("/api/v1/wali/santri/{$otherSantri->id}/ringkasan")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
});
