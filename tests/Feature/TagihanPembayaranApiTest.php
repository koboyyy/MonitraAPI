<?php

use App\Enums\Role;
use App\Models\Asrama;
use App\Models\JenisTagihan;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\PembayaranQris;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wali;
use App\Services\AuditService;
use App\Services\NotifyService;
use App\Services\PembayaranService;
use App\Services\TagihanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function fr07User(Role $role = Role::Bendahara): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr07Token(User $user): string
{
    return $user->createToken('fr07-test', ['access'])->plainTextToken;
}

/**
 * @return array{0: Santri, 1: JenisTagihan, 2: Tagihan}
 */
function fr07Bill(array $attributes = []): array
{
    $santri = Santri::factory()->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create(array_merge([
        'nominal' => 10000,
        'jatuh_tempo' => now()->addDay()->toDateString(),
        'status' => 'belum',
    ], $attributes));

    return [$santri, $jenis, $tagihan];
}

it('returns a wali santri tagihan list with payment totals', function () {
    $waliUser = fr07User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 10000,
        'status' => 'belum',
    ]);

    $this->withToken(fr07Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/tagihan?page=1&per_page=100")
        ->assertOk()
        ->assertJsonPath('data.0.id', $tagihan->id)
        ->assertJsonPath('data.0.nominal', 10000)
        ->assertJsonPath('data.0.total_terbayar', 0)
        ->assertJsonPath('data.0.sisa', 10000)
        ->assertJsonPath('data.0.status', 'belum');
});

it('returns payment history with the staff tagihan list', function () {
    [, , $tagihan] = fr07Bill([
        'nominal' => 10000,
        'periode' => now()->format('Y-m'),
    ]);
    $payment = Pembayaran::factory()->for($tagihan)->create([
        'jumlah' => 3500,
        'metode' => 'transfer',
    ]);
    $bendahara = fr07User();

    $this->withToken(fr07Token($bendahara))
        ->getJson('/api/v1/tagihan?periode='.now()->format('Y-m').'&page=1&per_page=20')
        ->assertOk()
        ->assertJsonPath('data.0.id', $tagihan->id)
        ->assertJsonPath('data.0.pembayaran.0.id', $payment->id)
        ->assertJsonPath('data.0.pembayaran.0.jumlah', 3500)
        ->assertJsonPath('data.0.pembayaran.0.metode', 'transfer');
});

it('allows an owning wali to create and simulate a demo QRIS payment', function () {
    config(['qris.mode' => 'demo']);
    $waliUser = fr07User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 1000,
        'status' => 'belum',
    ]);
    $token = fr07Token($waliUser);

    $create = $this->withToken($token)
        ->postJson("/api/v1/wali/santri/{$santri->id}/tagihan/{$tagihan->id}/qris", [
            'jumlah' => 400,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.jumlah', 400)
        ->assertJsonPath('data.mode', 'demo');

    $qrisId = $create->json('data.id');
    $qris = PembayaranQris::query()->findOrFail($qrisId);
    expect($qris->reference)->toStartWith('DEMO-QRIS-')
        ->and($qris->qr_payload)->toContain('DEMO');

    $this->withToken($token)
        ->getJson("/api/v1/wali/santri/{$santri->id}/qris/{$qrisId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    $this->withToken($token)
        ->postJson("/api/v1/wali/santri/{$santri->id}/qris/{$qrisId}/simulasi-bayar")
        ->assertOk()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.pembayaran_id', fn ($value) => is_int($value));

    $this->withToken($token)
        ->getJson("/api/v1/wali/santri/{$santri->id}/qris/{$qrisId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'paid');

    expect($tagihan->fresh()->status->value)->toBe('sebagian')
        ->and(Pembayaran::query()->where('tagihan_id', $tagihan->id)->where('metode', 'qris')->count())->toBe(1)
        ->and(PembayaranQris::query()->findOrFail($qrisId)->pembayaran_id)->not->toBeNull();

    $this->assertDatabaseHas('audit_log', [
        'entitas' => 'pembayaran_qris',
        'entitas_id' => (string) $qrisId,
        'aksi' => 'create',
    ]);
});

it('protects demo QRIS from overpayment and cross-wali access', function () {
    config(['qris.mode' => 'demo']);
    $ownedUser = fr07User(Role::Wali);
    $ownedWali = Wali::factory()->for($ownedUser)->create();
    $ownedSantri = Santri::factory()->for($ownedWali)->create();
    $jenis = JenisTagihan::factory()->create();
    $ownedTagihan = Tagihan::factory()->for($ownedSantri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 100,
        'status' => 'belum',
    ]);
    $foreignSantri = Santri::factory()->create();
    $foreignTagihan = Tagihan::factory()->for($foreignSantri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 100,
        'status' => 'belum',
    ]);

    $this->withToken(fr07Token($ownedUser))
        ->postJson("/api/v1/wali/santri/{$ownedSantri->id}/tagihan/{$ownedTagihan->id}/qris", [
            'jumlah' => 101,
        ])
        ->assertUnprocessable();

    $this->withToken(fr07Token($ownedUser))
        ->postJson("/api/v1/wali/santri/{$foreignSantri->id}/tagihan/{$foreignTagihan->id}/qris", [
            'jumlah' => 50,
        ])
        ->assertNotFound();

    $foreignCreate = PembayaranQris::query()->create([
        'tagihan_id' => $foreignTagihan->id,
        'santri_id' => $foreignSantri->id,
        'user_id' => fr07User(Role::Wali)->id,
        'reference' => 'DEMO-QRIS-FOREIGN',
        'jumlah' => 50,
        'status' => 'pending',
        'qr_payload' => 'DEMO|DEMO-QRIS-FOREIGN|50',
        'expires_at' => now()->addMinutes(30),
    ]);

    $this->withToken(fr07Token($ownedUser))
        ->getJson("/api/v1/wali/santri/{$foreignSantri->id}/qris/{$foreignCreate->id}")
        ->assertNotFound();
});

it('deactivates a bill type through DELETE and requires bendahara role', function () {
    $bendahara = fr07User();
    $jenis = JenisTagihan::factory()->create(['is_active' => true]);

    $this->withToken(fr07Token($bendahara))
        ->deleteJson("/api/v1/jenis-tagihan/{$jenis->id}")
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($jenis->fresh()->is_active)->toBeFalse();
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'update',
        'entitas' => 'jenis_tagihan',
        'entitas_id' => (string) $jenis->id,
    ]);

    $admin = fr07User(Role::Admin);
    $jenisActive = JenisTagihan::factory()->create(['is_active' => true]);
    Auth::forgetGuards();
    $this->withToken(fr07Token($admin))
        ->deleteJson("/api/v1/jenis-tagihan/{$jenisActive->id}")
        ->assertForbidden();
});

it('AC-07.1 creates mass bills for 200 active santri in under five seconds and reports duplicate periodic bills', function () {
    $bendahara = fr07User();
    $kelas = Kelas::factory()->create();
    $asrama = Asrama::factory()->create();
    $wali = Wali::factory()->create();
    $jenis = JenisTagihan::factory()->create(['periodik' => true]);
    $santris = Santri::factory()->count(200)
        ->for($kelas)
        ->for($asrama)
        ->for($wali)
        ->create();
    Tagihan::factory()->for($santris->first())->for($jenis, 'jenisTagihan')->create([
        'periode' => '2026-12',
        'nominal' => 150000,
    ]);

    $startedAt = hrtime(true);
    $response = $this->withToken(fr07Token($bendahara))->postJson('/api/v1/tagihan/massal', [
        'kelas_id' => $kelas->id,
        'jenis_tagihan_id' => $jenis->id,
        'periode' => '2026-12',
        'jatuh_tempo' => '2026-12-10',
    ]);
    $elapsedSeconds = (hrtime(true) - $startedAt) / 1_000_000_000;

    $response->assertCreated()
        ->assertJsonPath('data.dibuat', 199)
        ->assertJsonPath('data.dilewati', 1)
        ->assertJsonPath('data.alasan_dilewati.0.alasan', 'duplikat_periodik');

    expect($elapsedSeconds)->toBeLessThan(5)
        ->and(Tagihan::query()->where('periode', '2026-12')->count())->toBe(200)
        ->and(Notifikasi::query()->where('ref_type', 'tagihan')->count())->toBe(199)
        ->and(DB::table('audit_log')->where('entitas', 'tagihan')->count())->toBe(199);
});

it('AC-07.8 creates and updates bill types and requires a reason for a bill amount override', function () {
    $bendahara = fr07User();
    $token = fr07Token($bendahara);

    $jenisResponse = $this->withToken($token)->postJson('/api/v1/jenis-tagihan', [
        'nama' => 'Iuran Kegiatan',
        'nominal_default' => 75000,
        'periodik' => false,
    ])->assertCreated()
        ->assertJsonPath('data.nama', 'Iuran Kegiatan')
        ->assertJsonPath('data.nominal_default', 75000);
    $jenisId = $jenisResponse->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/jenis-tagihan/{$jenisId}", [
        'nominal_default' => 80000,
    ])->assertOk()
        ->assertJsonPath('data.nominal_default', 80000);

    $santri = Santri::factory()->create();
    $tagihanResponse = $this->withToken($token)->postJson('/api/v1/tagihan', [
        'santri_id' => $santri->id,
        'jenis_tagihan_id' => $jenisId,
        'nominal' => 70000,
        'jatuh_tempo' => '2026-12-20',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'keterangan']);

    Auth::forgetGuards();
    $tagihanResponse = $this->withToken($token)->postJson('/api/v1/tagihan', [
        'santri_id' => $santri->id,
        'jenis_tagihan_id' => $jenisId,
        'nominal' => 70000,
        'jatuh_tempo' => '2026-12-20',
        'keterangan' => 'Keringanan disetujui pimpinan',
    ])->assertCreated();
    $tagihanId = $tagihanResponse->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/tagihan/{$tagihanId}", [
        'nominal' => 65000,
    ])->assertUnprocessable();
    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/tagihan/{$tagihanId}", [
        'nominal' => 65000,
        'keterangan' => 'Keringanan tambahan',
    ])->assertOk()
        ->assertJsonPath('data.nominal', 65000);

    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/tagihan/{$tagihanId}", [
        'nominal' => 80000,
    ])->assertOk()
        ->assertJsonPath('data.nominal', 80000);

    Auth::forgetGuards();
    $this->withToken($token)->getJson("/api/v1/tagihan/{$tagihanId}")
        ->assertOk()
        ->assertJsonCount(0, 'data.pembayaran');
});

it('AC-07.8 allows administrator and leadership finance reads but rejects their write attempts', function (Role $role) {
    $jenis = JenisTagihan::factory()->create();
    [, , $tagihan] = fr07Bill();
    $payment = Pembayaran::factory()->for($tagihan)->create();
    $user = fr07User($role);
    $token = fr07Token($user);

    $this->withToken($token)->getJson('/api/v1/jenis-tagihan')->assertOk();
    $this->withToken($token)->getJson("/api/v1/jenis-tagihan/{$jenis->id}")->assertOk();
    $this->withToken($token)->getJson('/api/v1/tagihan')->assertOk();
    $this->withToken($token)->getJson("/api/v1/tagihan/{$tagihan->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.pembayaran');
    $this->withToken($token)->getJson("/api/v1/pembayaran/{$payment->id}")->assertOk();
    $this->withToken($token)->getJson('/api/v1/tunggakan')->assertOk();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/jenis-tagihan', [
        'nama' => 'Dilarang',
        'nominal_default' => 1,
        'periodik' => false,
    ])->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->putJson("/api/v1/tagihan/{$tagihan->id}", [
        'keterangan' => 'Dilarang',
    ])->assertForbidden();
})->with([
    'admin' => Role::Admin,
    'pimpinan' => Role::Pimpinan,
]);

it('AC-07.2 rejects payments above the remaining balance and non-positive amounts with 422', function (int $amount) {
    [, , $tagihan] = fr07Bill(['nominal' => 1000]);
    $bendahara = fr07User();

    $this->withToken(fr07Token($bendahara))
        ->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
            'tgl_bayar' => now()->toDateString(),
            'jumlah' => $amount,
            'metode' => 'tunai',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    expect(Pembayaran::query()->count())->toBe(0);
})->with([
    'greater than balance' => 1001,
    'zero' => 0,
    'negative' => -1,
]);

it('AC-07.3 calculates partial and paid status across two installments', function () {
    [, , $tagihan] = fr07Bill(['nominal' => 1000]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);

    $first = $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 400,
        'metode' => 'tunai',
    ])->assertCreated();

    expect($tagihan->fresh()->status->value)->toBe('sebagian');

    $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 600,
        'metode' => 'transfer',
    ])->assertCreated();

    expect($tagihan->fresh()->status->value)->toBe('lunas')
        ->and($first->json('data.no_kuitansi'))->toMatch('/^KW\/\d{6}\/\d{4}$/')
        ->and($tagihan->pembayarans()->count())->toBe(2);
});

it('AC-07.4 requires a reason to void and retains the payment while recalculating the bill', function () {
    [, , $tagihan] = fr07Bill(['nominal' => 1000]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);
    $firstPayment = $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 400,
        'metode' => 'tunai',
    ])->assertCreated();
    $paymentId = $firstPayment->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 600,
        'metode' => 'tunai',
    ])->assertCreated();
    expect($tagihan->fresh()->status->value)->toBe('lunas');

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/pembayaran/{$paymentId}/void", [])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.0.field', 'alasan');

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/pembayaran/{$paymentId}/void", [
        'alasan' => 'Salah catat nominal',
    ])->assertOk()
        ->assertJsonPath('data.is_void', true)
        ->assertJsonPath('data.void_reason', 'Salah catat nominal');

    expect($tagihan->fresh()->status->value)->toBe('sebagian')
        ->and(Pembayaran::query()->whereKey($paymentId)->exists())->toBeTrue();

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/pembayaran/{$paymentId}/void", [
        'alasan' => 'Void lagi',
    ])->assertConflict();
});

it('AC-07.5 replays the original response for a repeated Idempotency-Key', function () {
    [, , $tagihan] = fr07Bill(['nominal' => 1000]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);
    $payload = [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 500,
        'metode' => 'transfer',
    ];

    $first = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'fr07-payment-unique-key')
        ->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", $payload)
        ->assertCreated();
    Auth::forgetGuards();
    $second = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'fr07-payment-unique-key')
        ->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", $payload)
        ->assertCreated();

    expect($second->getContent())->toBe($first->getContent())
        ->and(Pembayaran::query()->count())->toBe(1)
        ->and($tagihan->fresh()->status->value)->toBe('sebagian');
});

it('AC-07.6 assigns unique sequential receipt numbers per month and retries after a simulated collision', function () {
    [, , $tagihan] = fr07Bill(['nominal' => 5000]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);
    $payload = [
        'tgl_bayar' => '2026-12-01',
        'jumlah' => 100,
        'metode' => 'tunai',
    ];

    $first = $this->withToken($token)
        ->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", $payload)
        ->assertCreated();
    Auth::forgetGuards();
    $second = $this->withToken($token)
        ->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", $payload)
        ->assertCreated();

    expect($first->json('data.no_kuitansi'))->toBe('KW/202612/0001')
        ->and($second->json('data.no_kuitansi'))->toBe('KW/202612/0002');

    [, , $retryBill] = fr07Bill(['nominal' => 1000]);
    $collisionCreated = false;
    Pembayaran::creating(function (Pembayaran $payment) use ($retryBill, &$collisionCreated): void {
        if ($collisionCreated) {
            return;
        }

        $collisionCreated = true;
        Pembayaran::withoutEvents(function () use ($retryBill, $payment): void {
            Pembayaran::query()->create([
                'tagihan_id' => $retryBill->id,
                'no_kuitansi' => $payment->no_kuitansi,
                'tgl_bayar' => '2026-12-01',
                'jumlah' => 1,
                'metode' => 'tunai',
                'dicatat_oleh' => $payment->dicatat_oleh,
            ]);
        });
    });

    Auth::forgetGuards();
    $retry = $this->withToken($token)
        ->postJson("/api/v1/tagihan/{$retryBill->id}/pembayaran", $payload + ['jumlah' => 100])
        ->assertCreated();

    expect($retry->json('data.no_kuitansi'))->toBe('KW/202612/0004')
        ->and(Pembayaran::query()->where('tagihan_id', $retryBill->id)->count())->toBe(2);
});

it('AC-07.7 lists only overdue open bills and calculates remaining amounts without void payments', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $bendahara = fr07User();
    $token = fr07Token($bendahara);
    $kelas = Kelas::factory()->create();
    $jenis = JenisTagihan::factory()->create();
    $santri = Santri::factory()->for($kelas)->create();
    $overduePartial = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 1000,
        'jatuh_tempo' => '2026-12-14',
        'periode' => '2026-12',
    ]);
    Pembayaran::factory()->for($overduePartial)->create(['jumlah' => 200]);
    $overdueVoided = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 2000,
        'jatuh_tempo' => '2026-12-13',
        'periode' => '2026-11',
    ]);
    Pembayaran::factory()->for($overdueVoided)->create(['jumlah' => 500, 'is_void' => true]);
    $dueToday = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 3000,
        'jatuh_tempo' => '2026-12-15',
        'periode' => '2026-10',
    ]);
    $cancelled = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 4000,
        'jatuh_tempo' => '2026-12-01',
        'periode' => '2026-09',
        'status' => 'dibatalkan',
    ]);

    $this->withToken($token)->getJson('/api/v1/tunggakan')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.sisa', 2000)
        ->assertJsonPath('data.1.sisa', 800)
        ->assertJsonPath('meta.total_sisa', 2800);

    expect($dueToday->fresh()->status->value)->toBe('belum')
        ->and($cancelled->fresh()->status->value)->toBe('dibatalkan');
});

it('AC-07.8 forbids non-bendahara roles from recording and voiding payments', function (Role $role) {
    [, , $tagihan] = fr07Bill();
    $payment = Pembayaran::factory()->for($tagihan)->create();
    $user = fr07User($role);
    $token = fr07Token($user);

    $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 10,
        'metode' => 'tunai',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/pembayaran/{$payment->id}/void", [
        'alasan' => 'Tidak berwenang',
    ])->assertForbidden();
})->with([
    'admin' => Role::Admin,
    'pimpinan' => Role::Pimpinan,
    'kepala_pengasuhan' => Role::KepalaPengasuhan,
    'ustadz' => Role::Ustadz,
    'wali' => Role::Wali,
]);

it('AC-07.8 returns 404 for another wali child across all finance endpoints', function () {
    $ownedWaliUser = fr07User(Role::Wali);
    $ownedWali = Wali::factory()->for($ownedWaliUser)->create();
    $foreignSantri = Santri::factory()->create();
    $jenis = JenisTagihan::factory()->create();
    $foreignBill = Tagihan::factory()->for($foreignSantri)->for($jenis, 'jenisTagihan')->create();
    $payment = Pembayaran::factory()->for($foreignBill)->create();
    Storage::fake('local');
    Storage::disk('local')->put('bukti/foreign.pdf', '%PDF-1.4 test');
    $payment->forceFill(['bukti_path' => 'bukti/foreign.pdf'])->save();
    $token = fr07Token($ownedWaliUser);

    $this->withToken($token)->getJson("/api/v1/wali/santri/{$foreignSantri->id}/tagihan")->assertNotFound();
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$foreignSantri->id}/pembayaran")->assertNotFound();
    $this->withToken($token)->getJson("/api/v1/wali/santri/{$foreignSantri->id}/tunggakan")->assertNotFound();
    $this->withToken($token)->get("/api/v1/wali/santri/{$foreignSantri->id}/pembayaran/{$payment->id}/kuitansi")->assertNotFound();
    $this->withToken($token)->get("/api/v1/wali/santri/{$foreignSantri->id}/pembayaran/{$payment->id}/bukti")->assertNotFound();

    expect($ownedWali->exists)->toBeTrue();
});

it('AC-07.9 audits payments, voids, and bill cancellations', function () {
    $bendahara = fr07User();
    $santri = Santri::factory()->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 100,
        'jatuh_tempo' => now()->addDay()->toDateString(),
    ]);
    $token = fr07Token($bendahara);

    $paymentResponse = $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/pembayaran", [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 50,
        'metode' => 'tunai',
    ])->assertCreated();
    $paymentId = $paymentResponse->json('data.id');

    $this->withToken($token)->postJson("/api/v1/pembayaran/{$paymentId}/void", [
        'alasan' => 'Kesalahan pencatatan',
    ])->assertOk();

    $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihan->id}/batal", [
        'alasan' => 'Tagihan tidak jadi ditagihkan',
    ])->assertOk();

    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'create',
        'entitas' => 'pembayaran',
        'entitas_id' => (string) $paymentId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'void',
        'entitas' => 'pembayaran',
        'entitas_id' => (string) $paymentId,
    ]);
    $this->assertDatabaseHas('audit_log', [
        'aksi' => 'update',
        'entitas' => 'tagihan',
        'entitas_id' => (string) $tagihan->id,
    ]);
});

it('sends one finance notification to the correct wali and keeps payment creation committed when notify throws', function () {
    $waliUser = fr07User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $jenis = JenisTagihan::factory()->create(['periodik' => true]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);

    $billResponse = $this->withToken($token)->postJson('/api/v1/tagihan', [
        'santri_id' => $santri->id,
        'jenis_tagihan_id' => $jenis->id,
        'periode' => '2026-12',
        'nominal' => 1000,
        'jatuh_tempo' => '2026-12-20',
        'keterangan' => 'Keringanan yang disetujui',
    ])->assertCreated();
    $tagihanId = $billResponse->json('data.id');

    expect(Notifikasi::query()->where('user_id', $waliUser->id)
        ->where('ref_type', 'tagihan')->where('ref_id', $tagihanId)->count())->toBe(1);

    $paymentResponse = $this->withToken($token)->postJson("/api/v1/tagihan/{$tagihanId}/pembayaran", [
        'tgl_bayar' => '2026-12-01',
        'jumlah' => 100,
        'metode' => 'tunai',
    ]);
    $paymentResponse->assertCreated();
    $paymentId = $paymentResponse->json('data.id');

    expect(Notifikasi::query()->where('user_id', $waliUser->id)
        ->where('ref_type', 'pembayaran')->where('ref_id', $paymentId)->count())->toBe(1);

    $this->withToken($token)->postJson("/api/v1/pembayaran/{$paymentId}/void", [
        'alasan' => 'Pembayaran perlu dikoreksi',
    ])->assertOk();

    expect(Notifikasi::query()->where('user_id', $waliUser->id)
        ->where('ref_type', 'pembayaran')
        ->where('ref_id', $paymentId)
        ->where('tipe', 'pembayaran_void')
        ->count())->toBe(1);

    $notifier = Mockery::mock(NotifyService::class);
    $notifier->shouldReceive('notify')->once()->andThrow(new RuntimeException('provider unavailable'));
    $paymentService = new PembayaranService(app(AuditService::class), app(TagihanService::class), $notifier);
    $payment = $paymentService->create(
        Tagihan::query()->findOrFail($tagihanId),
        [
            'tgl_bayar' => '2026-12-01',
            'jumlah' => 100,
            'metode' => 'tunai',
        ],
        (int) $bendahara->id,
        null,
        null,
        null,
    );

    expect(Pembayaran::query()->whereKey($payment->id)->value('is_void'))->toBeFalse()
        ->and(Tagihan::query()->findOrFail($tagihanId)->status->value)->toBe('sebagian');
});

it('includes finance totals in the santri summary for unpaid bills and overdue amounts', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $santri = Santri::factory()->create();
    $jenis = JenisTagihan::factory()->create();
    $overdue = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 1000,
        'jatuh_tempo' => '2026-12-14',
    ]);
    Pembayaran::factory()->for($overdue)->create(['jumlah' => 200]);
    Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 500,
        'jatuh_tempo' => '2026-12-20',
    ]);
    $admin = fr07User(Role::Admin);

    $this->withToken(fr07Token($admin))->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.keuangan.jumlah_tagihan', 2)
        ->assertJsonPath('data.ringkasan.keuangan.total_tagihan', 1500)
        ->assertJsonPath('data.ringkasan.keuangan.total_terbayar', 200)
        ->assertJsonPath('data.ringkasan.keuangan.sisa_tagihan', 1300)
        ->assertJsonPath('data.ringkasan.keuangan.total_tunggakan', 800);
});

it('rejects invalid proof files and permits only authorized proof downloads', function () {
    Storage::fake('local');
    [, , $tagihan] = fr07Bill(['nominal' => 5000]);
    $bendahara = fr07User();
    $token = fr07Token($bendahara);
    $path = "/api/v1/tagihan/{$tagihan->id}/pembayaran";
    $valid = [
        'tgl_bayar' => now()->toDateString(),
        'jumlah' => 100,
        'metode' => 'tunai',
    ];

    $this->withToken($token)->postJson($path, $valid + [
        'bukti' => UploadedFile::fake()->create('bukti.txt', 10, 'text/plain'),
    ])->assertUnprocessable();
    $this->withToken($token)->postJson($path, $valid + [
        'bukti' => UploadedFile::fake()->create('bukti.pdf', 2049, 'application/pdf'),
    ])->assertUnprocessable();
    expect(Pembayaran::query()->count())->toBe(0);

    Auth::forgetGuards();
    $created = $this->withToken($token)->postJson($path, $valid + [
        'bukti' => UploadedFile::fake()->create('bukti.pdf', 2048, 'application/pdf'),
    ])->assertCreated();
    $paymentId = $created->json('data.id');
    $payment = Pembayaran::query()->findOrFail($paymentId);
    Storage::disk('local')->assertExists($payment->bukti_path);
    expect($payment->bukti_path)->not->toContain('bukti.pdf');

    $wali = fr07User(Role::Wali);
    Auth::forgetGuards();
    $this->withToken(fr07Token($wali))
        ->get("/api/v1/pembayaran/{$paymentId}/bukti")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($token)->get("/api/v1/pembayaran/{$paymentId}/bukti")->assertOk();
});

it('allows a wali to download only a proof belonging to their child', function () {
    Storage::fake('local');
    $waliUser = fr07User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create();
    Storage::disk('local')->put('pembayaran/bukti/private-proof.pdf', '%PDF-1.4 test');
    $payment = Pembayaran::factory()->for($tagihan)->create([
        'bukti_path' => 'pembayaran/bukti/private-proof.pdf',
    ]);

    $this->withToken(fr07Token($waliUser))
        ->get("/api/v1/wali/santri/{$santri->id}/pembayaran/{$payment->id}/bukti")
        ->assertOk();
});

it('returns authorized private receipt PDFs for staff and the owning wali', function () {
    config(['app.pondok_name' => 'Pondok Uji']);
    $waliUser = fr07User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $jenis = JenisTagihan::factory()->create();
    $tagihan = Tagihan::factory()->for($santri)->for($jenis, 'jenisTagihan')->create([
        'nominal' => 1000,
        'jatuh_tempo' => now()->addDay()->toDateString(),
    ]);
    $payment = Pembayaran::factory()->for($tagihan)->create(['jumlah' => 500]);

    $this->withToken(fr07Token(fr07User()))->get("/api/v1/pembayaran/{$payment->id}/kuitansi")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    Auth::forgetGuards();
    $this->withToken(fr07Token($waliUser))
        ->get("/api/v1/wali/santri/{$santri->id}/pembayaran/{$payment->id}/kuitansi")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
