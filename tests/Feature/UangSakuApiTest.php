<?php

use App\Enums\Role;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Enums\TipeUangSaku;
use App\Models\AuditLog;
use App\Models\Notifikasi;
use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use App\Models\Wali;
use App\Services\AuditService;
use App\Services\NotifyService;
use App\Services\UangSakuService;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

function fr08User(Role $role = Role::Bendahara): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr08Token(User $user): string
{
    return $user->createToken('fr08-test', ['access'])->plainTextToken;
}

/**
 * @return array{0: Wali, 1: Santri}
 */
function fr08Santri(?Wali $wali = null, array $attributes = []): array
{
    $wali ??= Wali::factory()->create();
    $santri = Santri::factory()->for($wali)->create($attributes);

    return [$wali, $santri];
}

it('AC-08.1 rejects a withdrawal above the current balance with 422 without changing the balance', function () {
    [, $santri] = fr08Santri();
    $bendahara = fr08User();
    $token = fr08Token($bendahara);

    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 1000,
        'tanggal' => '2026-12-01',
    ])->assertCreated();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'tarik',
        'jumlah' => 1001,
        'tanggal' => '2026-12-02',
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonFragment(['field' => 'jumlah']);

    expect(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(1000)
        ->and(UangSakuTransaksi::query()->where('santri_id', $santri->id)->count())->toBe(1);
});

it('AC-08.2 calculates a sequential ledger consistently and retries a transient SQLite contention', function () {
    [, $santri] = fr08Santri();
    $bendahara = fr08User();
    $token = fr08Token($bendahara);

    foreach ([
        ['setor', 1000],
        ['tarik', 300],
        ['setor', 250],
    ] as [$tipe, $jumlah]) {
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/v1/uang-saku', [
            'santri_id' => $santri->id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'tanggal' => '2026-12-01',
        ])->assertCreated();
    }

    $failedOnce = false;
    UangSakuTransaksi::creating(function () use (&$failedOnce): void {
        if ($failedOnce) {
            return;
        }

        $failedOnce = true;
        throw new PDOException('database is locked');
    });

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 50,
        'tanggal' => '2026-12-02',
    ])->assertCreated();
    UangSakuTransaksi::flushEventListeners();

    $transactions = UangSakuTransaksi::query()
        ->where('santri_id', $santri->id)
        ->orderBy('id')
        ->get();

    expect($transactions->pluck('saldo_setelah')->all())->toBe([1000, 700, 950, 1000])
        ->and(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(1000)
        ->and($failedOnce)->toBeTrue();
});

it('AC-08.3 recalculates later cached balances after a middle transaction is voided', function () {
    [, $santri] = fr08Santri();
    $bendahara = fr08User();
    $token = fr08Token($bendahara);

    $transactionIds = [];
    foreach ([['setor', 100], ['setor', 50], ['setor', 100], ['tarik', 75]] as [$tipe, $jumlah]) {
        Auth::forgetGuards();
        $response = $this->withToken($token)->postJson('/api/v1/uang-saku', [
            'santri_id' => $santri->id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'tanggal' => '2026-12-01',
        ])->assertCreated();
        $transactionIds[] = $response->json('data.id');
    }

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$transactionIds[1]}/void", [
        'alasan' => 'Setoran tercatat dua kali',
    ])->assertOk()
        ->assertJsonPath('data.is_void', true);

    expect(UangSakuTransaksi::query()->where('santri_id', $santri->id)->orderBy('id')->pluck('saldo_setelah')->all())
        ->toBe([100, 150, 200, 125])
        ->and(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(125);
});

it('AC-08.3 rejects a void that would make any later balance negative and rejects duplicate voids with 409', function () {
    [, $santri] = fr08Santri();
    $bendahara = fr08User();
    $token = fr08Token($bendahara);

    $deposit = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 100,
    ]);
    $withdrawal = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'tarik',
        'jumlah' => 80,
        'saldo_setelah' => 20,
    ]);

    $this->withToken($token)->postJson("/api/v1/uang-saku/{$deposit->id}/void", [
        'alasan' => 'Setoran salah',
    ])->assertConflict()
        ->assertJsonPath('error.message', 'Pembatalan transaksi akan membuat saldo menjadi negatif.');

    expect($deposit->fresh()->is_void)->toBeFalse()
        ->and($withdrawal->fresh()->saldo_setelah)->toBe(20);

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$withdrawal->id}/void", [
        'alasan' => 'Tarikan salah',
    ])->assertOk();

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$withdrawal->id}/void", [
        'alasan' => 'Void ulang',
    ])->assertConflict();
});

it('AC-08.4 replays the original response for a repeated Idempotency-Key', function () {
    [, $santri] = fr08Santri();
    $token = fr08Token(fr08User());
    $payload = [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 1000,
        'tanggal' => '2026-12-01',
        'keterangan' => 'Setoran awal',
    ];

    $first = $this->withToken($token)->withHeader('Idempotency-Key', 'fr08-setor-1')
        ->postJson('/api/v1/uang-saku', $payload)
        ->assertCreated();
    Auth::forgetGuards();
    $second = $this->withToken($token)->withHeader('Idempotency-Key', 'fr08-setor-1')
        ->postJson('/api/v1/uang-saku', $payload)
        ->assertCreated();

    expect($second->getContent())->toBe($first->getContent())
        ->and(UangSakuTransaksi::query()->where('santri_id', $santri->id)->count())->toBe(1);
});

it('AC-08.5 allows only bendahara to create, update descriptions, or void transactions', function (Role $role) {
    [, $santri] = fr08Santri();
    $transaction = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 100,
    ]);
    $token = fr08Token(fr08User($role));

    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 100,
        'tanggal' => '2026-12-01',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->patchJson("/api/v1/uang-saku/{$transaction->id}", [
        'keterangan' => 'Perubahan tidak diizinkan',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$transaction->id}/void", [
        'alasan' => 'Tidak diizinkan',
    ])->assertForbidden();
})->with([
    'admin' => Role::Admin,
    'pimpinan' => Role::Pimpinan,
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('AC-08.5 forbids roles outside finance readers from staff ledger reads', function (Role $role) {
    [, $santri] = fr08Santri();
    $token = fr08Token(fr08User($role));

    $this->withToken($token)->getJson("/api/v1/uang-saku?santri_id={$santri->id}")
        ->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/uang-saku/saldo?santri_id={$santri->id}")
        ->assertForbidden();
})->with([
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('AC-08.5 lets finance readers see balances and gives a wali access only to their own child', function () {
    $waliUser = fr08User(Role::Wali);
    $ownedWali = Wali::factory()->for($waliUser)->create();
    [, $ownedSantri] = fr08Santri($ownedWali);
    [, $foreignSantri] = fr08Santri();
    UangSakuTransaksi::factory()->for($ownedSantri)->create([
        'tipe' => 'setor',
        'jumlah' => 500,
        'saldo_setelah' => 500,
    ]);
    $waliToken = fr08Token($waliUser);
    $staffToken = fr08Token(fr08User(Role::Pimpinan));

    $this->withToken($staffToken)->getJson('/api/v1/uang-saku?santri_id='.$ownedSantri->id)
        ->assertOk()
        ->assertJsonPath('meta.saldo_terkini', 500);
    Auth::forgetGuards();
    $this->withToken($staffToken)->getJson('/api/v1/uang-saku/saldo?santri_id='.$ownedSantri->id)
        ->assertOk()
        ->assertJsonPath('data.saldo', 500);
    Auth::forgetGuards();
    $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$ownedSantri->id}/uang-saku")
        ->assertOk()
        ->assertJsonPath('meta.saldo_terkini', 500);

    Auth::forgetGuards();
    $this->withToken($waliToken)->getJson("/api/v1/wali/santri/{$foreignSantri->id}/uang-saku")
        ->assertNotFound();
});

it('AC-08.6 audits deposits, withdrawals, voids, and description updates', function () {
    [, $santri] = fr08Santri();
    $token = fr08Token(fr08User());

    $depositResponse = $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 200,
        'tanggal' => '2026-12-01',
    ])->assertCreated();
    $depositId = $depositResponse->json('data.id');

    Auth::forgetGuards();
    $withdrawalResponse = $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'tarik',
        'jumlah' => 50,
        'tanggal' => '2026-12-02',
    ])->assertCreated();
    $withdrawalId = $withdrawalResponse->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->patchJson("/api/v1/uang-saku/{$withdrawalId}", [
        'keterangan' => 'Keperluan harian',
    ])->assertOk();

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$depositId}/void", [
        'alasan' => 'Duplikat',
    ])->assertConflict();

    $deposit = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 250,
    ]);
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$deposit->id}/void", [
        'alasan' => 'Salah catat',
    ])->assertOk();

    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'create',
        'entitas' => 'uang_saku_transaksi',
        'entitas_id' => (string) $depositId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'create',
        'entitas' => 'uang_saku_transaksi',
        'entitas_id' => (string) $withdrawalId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'update',
        'entitas' => 'uang_saku_transaksi',
        'entitas_id' => (string) $withdrawalId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'void',
        'entitas' => 'uang_saku_transaksi',
        'entitas_id' => (string) $deposit->id,
    ]);
});

it('notifies only the correct wali for each ledger mutation and commits even when notify throws', function () {
    $waliUser = fr08User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    [, $santri] = fr08Santri($wali);
    [, $otherSantri] = fr08Santri();
    $token = fr08Token(fr08User());

    $deposit = $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 200,
        'tanggal' => '2026-12-01',
    ])->assertCreated();
    $depositId = $deposit->json('data.id');

    $depositNotification = Notifikasi::query()
        ->where('user_id', $waliUser->id)
        ->where('tipe', TipeNotifikasi::UangSakuTransaksi)
        ->where('ref_type', 'uang_saku_transaksi')
        ->where('ref_id', $depositId)
        ->firstOrFail();
    expect($depositNotification->judul)->toBe('Setor uang saku')
        ->and($depositNotification->isi)->toContain('Setor Rp 200', 'saldo akhir Rp 200')
        ->and(Notifikasi::query()->where('user_id', $otherSantri->wali->user_id)->count())->toBe(0);

    Auth::forgetGuards();
    $withdrawal = $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'tarik',
        'jumlah' => 50,
        'tanggal' => '2026-12-02',
    ])->assertCreated();
    $withdrawalId = $withdrawal->json('data.id');
    $withdrawalNotification = Notifikasi::query()
        ->where('user_id', $waliUser->id)
        ->where('tipe', TipeNotifikasi::UangSakuTransaksi)
        ->where('ref_type', 'uang_saku_transaksi')
        ->where('ref_id', $withdrawalId)
        ->firstOrFail();
    expect($withdrawalNotification->judul)->toBe('Tarik uang saku')
        ->and($withdrawalNotification->isi)->toContain('Tarik Rp 50', 'saldo akhir Rp 150');

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$withdrawalId}/void", [
        'alasan' => 'Koreksi',
    ])->assertOk()
        ->assertJsonPath('data.is_void', true);

    $voidAuditId = AuditLog::query()
        ->where('entitas', 'uang_saku_transaksi')
        ->where('aksi', 'void')
        ->where('entitas_id', (string) $withdrawalId)
        ->value('id');
    expect(Notifikasi::query()
        ->where('user_id', $waliUser->id)
        ->where('tipe', TipeNotifikasi::UangSakuTransaksi)
        ->where('ref_type', 'uang_saku_transaksi')
        ->where('ref_id', $voidAuditId)
        ->where('judul', 'Pembatalan transaksi uang saku')
        ->exists())->toBeTrue();
    expect(Notifikasi::query()->where('user_id', $otherSantri->wali->user_id)->count())->toBe(0);

    $failingNotifier = Mockery::mock(NotifyService::class);
    $failingNotifier->shouldReceive('notify')->once()->andThrow(new RuntimeException('provider unavailable'));
    $service = new UangSakuService(app(AuditService::class), $failingNotifier);
    $created = $service->catat(
        (int) $santri->id,
        TipeUangSaku::Setor,
        10,
        '2026-12-03',
        null,
        (int) fr08User()->id,
        null,
        null,
    );

    expect(UangSakuTransaksi::query()->whereKey($created->id)->exists())->toBeTrue();
});

it('validates positive integer amounts, known transaction types, and active existing santri', function (string $field, mixed $value) {
    [, $santri] = fr08Santri();
    $token = fr08Token(fr08User());

    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 100,
        'tanggal' => '2026-12-01',
        $field => $value,
    ])->assertUnprocessable();
})->with([
    'zero amount' => ['jumlah', 0],
    'negative amount' => ['jumlah', -1],
    'fraction amount' => ['jumlah', '100.5'],
    'unknown type' => ['tipe', 'transfer'],
    'missing santri' => ['santri_id', 999999],
]);

it('rejects transactions for inactive santri except a withdrawal that empties the existing balance', function (StatusSantri $status) {
    [, $santri] = fr08Santri(attributes: ['status' => $status]);
    $token = fr08Token(fr08User());
    $deposit = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 250,
        'saldo_setelah' => 250,
    ]);

    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'setor',
        'jumlah' => 10,
        'tanggal' => '2026-12-01',
    ])->assertUnprocessable();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/uang-saku', [
        'santri_id' => $santri->id,
        'tipe' => 'tarik',
        'jumlah' => 250,
        'tanggal' => '2026-12-02',
    ])->assertCreated()
        ->assertJsonPath('data.saldo_setelah', 0);

    expect($deposit->fresh()->saldo_setelah)->toBe(250);
})->with([
    'lulus' => StatusSantri::Lulus,
    'keluar' => StatusSantri::Keluar,
]);

it('requires a santri filter for staff ledger reads and an explanation for voids', function () {
    [, $santri] = fr08Santri();
    $transaction = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 100,
    ]);
    $token = fr08Token(fr08User());

    $this->withToken($token)->getJson('/api/v1/uang-saku')
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'santri_id']);
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/uang-saku/{$transaction->id}/void", [])
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'alasan']);

    expect($transaction->fresh()->is_void)->toBeFalse();
});

it('AC-08.5 rejects attempts to change fields other than the transaction description', function () {
    [, $santri] = fr08Santri();
    $transaction = UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 100,
    ]);
    $token = fr08Token(fr08User());

    $this->withToken($token)->patchJson("/api/v1/uang-saku/{$transaction->id}", [
        'jumlah' => 1,
        'keterangan' => 'Tidak boleh mengubah nominal',
    ])->assertUnprocessable();

    expect($transaction->fresh()->jumlah)->toBe(100)
        ->and($transaction->fresh()->keterangan)->toBe($transaction->keterangan);
});

it('includes the current pocket-money balance in the santri finance summary', function () {
    [, $santri] = fr08Santri();
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 875,
        'saldo_setelah' => 875,
    ]);
    $token = fr08Token(fr08User(Role::Admin));

    $this->withToken($token)->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.keuangan.saldo_uang_saku', 875);
});

it('lists filtered ledger entries with current balance and non-void totals', function () {
    [, $santri] = fr08Santri();
    $token = fr08Token(fr08User(Role::Bendahara));
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 200,
        'saldo_setelah' => 200,
        'tanggal' => '2026-12-01',
    ]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'tarik',
        'jumlah' => 50,
        'saldo_setelah' => 150,
        'tanggal' => '2026-12-02',
    ]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'setor',
        'jumlah' => 100,
        'saldo_setelah' => 250,
        'tanggal' => '2026-12-03',
        'is_void' => true,
    ]);

    $this->withToken($token)->getJson("/api/v1/uang-saku?santri_id={$santri->id}&dari=2026-12-01&sampai=2026-12-03&tipe=setor")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.saldo_terkini', 150)
        ->assertJsonPath('meta.total_setor', 200)
        ->assertJsonPath('meta.total_tarik', 0);
});

it('seeds multiple pocket-money transactions for three development santri', function () {
    app(DevelopmentDataSeeder::class)->run();
    $santriIds = Santri::query()->orderBy('id')->limit(3)->pluck('id');

    expect($santriIds)->toHaveCount(3);
    foreach ($santriIds as $santriId) {
        expect(UangSakuTransaksi::query()->where('santri_id', $santriId)->count())->toBe(3)
            ->and(UangSakuTransaksi::query()
                ->where('santri_id', $santriId)
                ->orderBy('id')
                ->pluck('saldo_setelah')
                ->all())->toBe([50000, 40000, 60000]);
    }
});
