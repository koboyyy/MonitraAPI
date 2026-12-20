<?php

use App\Enums\PushStatus;
use App\Enums\Role;
use App\Enums\TipeNotifikasi;
use App\Jobs\SendNotifikasiPush;
use App\Models\DeviceToken;
use App\Models\Notifikasi;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wali;
use App\Services\NoopPushProvider;
use App\Services\NotifyService;
use App\Services\PushProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

uses(RefreshDatabase::class);

/**
 * @return array{0: User, 1: Wali}
 */
function fr09Wali(): array
{
    $user = User::factory()->create([
        'role' => Role::Wali,
        'must_change_password' => false,
    ]);

    return [$user, Wali::factory()->for($user)->create()];
}

function fr09Token(User $user): string
{
    return $user->createToken('fr09-test', ['access'])->plainTextToken;
}

function fr09Notifikasi(User $user, array $attributes = []): Notifikasi
{
    return Notifikasi::factory()->for($user)->create($attributes);
}

it('lists the wali notifications newest first and filters unread records', function () {
    [$waliUser] = fr09Wali();
    $olderUnread = fr09Notifikasi($waliUser, ['created_at' => now()->subMinutes(2)]);
    $read = fr09Notifikasi($waliUser, ['is_read' => true, 'created_at' => now()->subMinute()]);
    $newestUnread = fr09Notifikasi($waliUser, ['created_at' => now()]);

    $this->withToken(fr09Token($waliUser))
        ->getJson('/api/v1/notifikasi?belum_dibaca=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $newestUnread->id)
        ->assertJsonPath('data.1.id', $olderUnread->id)
        ->assertJsonMissing(['id' => $read->id]);
});

it('AC-09.1 creates one notification for the wali of the specified santri only', function () {
    [$waliUserA, $waliA] = fr09Wali();
    [, $waliB] = fr09Wali();
    $santriA = Santri::factory()->for($waliA)->create();
    Santri::factory()->for($waliB)->create();

    app(NotifyService::class)->notify(
        $santriA->id,
        TipeNotifikasi::KehadiranAlpa,
        'Santri alpa',
        'Santri tercatat alpa pada kegiatan wajib.',
        'kehadiran',
        41,
    );

    $notifikasi = Notifikasi::query()->firstOrFail();

    expect(Notifikasi::query()->count())->toBe(1)
        ->and($notifikasi->user_id)->toBe($waliUserA->id);
    $this->assertDatabaseHas('audit_log', [
        'user_id' => null,
        'aksi' => 'create',
        'entitas' => 'notifikasi',
        'entitas_id' => (string) $notifikasi->id,
    ]);
});

it('AC-09.4 returns 404 and excludes another wali notification from the list', function () {
    [$waliA] = fr09Wali();
    [$waliB] = fr09Wali();
    $foreignNotification = fr09Notifikasi($waliB);

    $this->withToken(fr09Token($waliA))
        ->getJson('/api/v1/notifikasi')
        ->assertOk()
        ->assertJsonPath('meta.total', 0)
        ->assertJsonMissing(['id' => $foreignNotification->id]);

    $this->withToken(fr09Token($waliA))
        ->patchJson("/api/v1/notifikasi/{$foreignNotification->id}/read")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    $this->assertDatabaseHas('notifikasi', [
        'id' => $foreignNotification->id,
        'user_id' => $waliB->id,
        'is_read' => false,
    ]);
});

it('AC-09.5 updates unread count after marking one and all notifications as read', function () {
    [$waliUser] = fr09Wali();
    $first = fr09Notifikasi($waliUser);
    fr09Notifikasi($waliUser);
    fr09Notifikasi($waliUser);
    $token = fr09Token($waliUser);

    $this->withToken($token)->getJson('/api/v1/notifikasi/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 3);

    $this->withToken($token)->patchJson("/api/v1/notifikasi/{$first->id}/read")
        ->assertOk()
        ->assertJsonPath('data.is_read', true);

    $this->withToken($token)->getJson('/api/v1/notifikasi/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 2);

    $this->withToken($token)->postJson('/api/v1/notifikasi/read-all')
        ->assertOk()
        ->assertJsonPath('data.updated', 2);

    $this->withToken($token)->getJson('/api/v1/notifikasi/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 0);

    $this->assertDatabaseHas('notifikasi', [
        'id' => $first->id,
        'is_read' => true,
    ]);
});

it('requirement 09.6 deduplicates repeated notifications for the same event', function () {
    [$waliUser, $wali] = fr09Wali();
    $santri = Santri::factory()->for($wali)->create();

    foreach (range(1, 2) as $attempt) {
        app(NotifyService::class)->notify(
            $santri->id,
            TipeNotifikasi::PerizinanDiajukan,
            'Izin diajukan',
            'Permohonan izin menunggu persetujuan.',
            'perizinan',
            52,
        );
    }

    foreach (range(1, 2) as $attempt) {
        app(NotifyService::class)->notify(
            $santri->id,
            TipeNotifikasi::UangSakuTransaksi,
            'Transaksi uang saku',
            'Ada transaksi uang saku.',
            null,
            null,
        );
    }

    expect(Notifikasi::query()->where('user_id', $waliUser->id)->count())->toBe(2);
});

it('marks a notification sent when the noop push status is configured as sent', function () {
    [$waliUser] = fr09Wali();
    $notification = fr09Notifikasi($waliUser);
    config(['services.notifications.noop_push_status' => 'pending']);

    app(NoopPushProvider::class)->send($notification);

    expect($notification->fresh()->push_status)->toBe(PushStatus::Pending);

    config(['services.notifications.noop_push_status' => 'sent']);

    app(NoopPushProvider::class)->send($notification);

    expect($notification->fresh()->push_status)->toBe(PushStatus::Sent);
});

it('upserts and transfers device-token ownership and only unregisters the current owner token', function () {
    [$waliA] = fr09Wali();
    [$waliB] = fr09Wali();
    $token = 'fcm-device-token';
    $payload = ['token' => $token, 'platform' => 'android'];

    $this->withToken(fr09Token($waliA))->postJson('/api/v1/device-token', $payload)
        ->assertCreated();
    $this->withToken(fr09Token($waliA))->postJson('/api/v1/device-token', $payload)
        ->assertOk();

    expect(DeviceToken::query()->where('token', $token)->count())->toBe(1);

    Auth::forgetGuards();
    $this->withToken(fr09Token($waliB))->postJson('/api/v1/device-token', $payload)
        ->assertOk();
    $this->assertDatabaseHas('device_token', [
        'token' => $token,
        'user_id' => $waliB->id,
    ]);

    Auth::forgetGuards();
    $this->withToken(fr09Token($waliA))->deleteJson('/api/v1/device-token', ['token' => $token])
        ->assertOk();
    $this->assertDatabaseHas('device_token', [
        'token' => $token,
        'user_id' => $waliB->id,
    ]);

    Auth::forgetGuards();
    $this->withToken(fr09Token($waliB))->deleteJson('/api/v1/device-token', ['token' => $token])
        ->assertOk();
    $this->assertDatabaseMissing('device_token', ['token' => $token]);
});

it('logs and ignores notification requests for a santri that does not exist', function () {
    [, $wali] = fr09Wali();
    $santri = Santri::factory()->for($wali)->create();
    Log::spy();

    Wali::addGlobalScope(
        'fr09-unresolvable-wali',
        fn (Builder $query) => $query->whereKey([]),
    );

    try {
        app(NotifyService::class)->notify(
            $santri->id,
            TipeNotifikasi::KehadiranAlpa,
            'Santri alpa',
            'Santri tercatat alpa pada kegiatan wajib.',
            'kehadiran',
            98,
        );
    } finally {
        Wali::clearBootedModels();
    }

    app(NotifyService::class)->notify(
        999999,
        TipeNotifikasi::KehadiranAlpa,
        'Santri alpa',
        'Santri tercatat alpa pada kegiatan wajib.',
        'kehadiran',
        99,
    );

    expect(Notifikasi::query()->count())->toBe(0)
        ->and(DB::table('audit_log')->where('entitas', 'notifikasi')->count())->toBe(0);
    Log::shouldHaveReceived('warning')->twice();
});

it('does not retain a notification when the caller transaction rolls back', function () {
    [, $wali] = fr09Wali();
    $santri = Santri::factory()->for($wali)->create();

    try {
        DB::transaction(function () use ($santri): void {
            app(NotifyService::class)->notify(
                $santri->id,
                TipeNotifikasi::KehadiranAlpa,
                'Santri alpa',
                'Santri tercatat alpa pada kegiatan wajib.',
                'kehadiran',
                73,
            );

            throw new RuntimeException('Rollback caller transaction');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Rollback caller transaction');
    }

    expect(Notifikasi::query()->count())->toBe(0)
        ->and(DB::table('audit_log')->where('entitas', 'notifikasi')->count())->toBe(0);
});

it('AC-09.2 queues push delivery and does not fail the notification transaction', function () {
    Queue::fake();
    [$waliUser, $wali] = fr09Wali();
    $santri = Santri::factory()->for($wali)->create();

    app(NotifyService::class)->notify(
        $santri->id,
        TipeNotifikasi::PembayaranDiterima,
        'Pembayaran diterima',
        'Pembayaran telah dicatat.',
        'pembayaran',
        88,
    );

    expect(Notifikasi::query()->where('user_id', $waliUser->id)->count())->toBe(1);
    Queue::assertPushed(SendNotifikasiPush::class, 1);
});

it('AC-09.2 marks push delivery failed after the queued provider exhausts retries', function () {
    [$waliUser, $wali] = fr09Wali();
    $notification = fr09Notifikasi($waliUser);
    $provider = Mockery::mock(PushProvider::class);
    $provider->shouldReceive('send')
        ->once()
        ->andThrow(new RuntimeException('FCM tidak tersedia'));
    app()->instance(PushProvider::class, $provider);

    $job = new SendNotifikasiPush($notification->id);

    try {
        $job->handle(app(PushProvider::class));
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('FCM tidak tersedia');
        $job->failed($exception);
    }

    expect($notification->fresh()->push_status)->toBe(PushStatus::Failed);
});

it('AC-09.3 creates H-3 and overdue notifications once per tagihan per stage', function () {
    $this->travelTo('2026-12-01 07:00:00');
    [$waliUser, $wali] = fr09Wali();
    $santri = Santri::factory()->for($wali)->create();
    $h3 = Tagihan::factory()->for($santri)->create(['jatuh_tempo' => '2026-12-04']);
    $overdue = Tagihan::factory()->for($santri)->create(['jatuh_tempo' => '2026-11-30']);

    $this->artisan('tagihan:notifikasi-jatuh-tempo')->assertSuccessful();
    $this->artisan('tagihan:notifikasi-jatuh-tempo')->assertSuccessful();

    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $waliUser->id,
        'tipe' => TipeNotifikasi::TagihanH3->value,
        'ref_type' => 'tagihan',
        'ref_id' => $h3->id,
    ]);
    $this->assertDatabaseHas('notifikasi', [
        'user_id' => $waliUser->id,
        'tipe' => TipeNotifikasi::TagihanLewatTempo->value,
        'ref_type' => 'tagihan',
        'ref_id' => $overdue->id,
    ]);

    expect(Notifikasi::query()->where('user_id', $waliUser->id)->count())->toBe(2);
});

it('AC-09.6 logout removes every device token owned by the wali', function () {
    [$waliUser] = fr09Wali();
    DeviceToken::query()->create([
        'user_id' => $waliUser->id,
        'token' => 'logout-token-a',
        'platform' => 'android',
    ]);
    DeviceToken::query()->create([
        'user_id' => $waliUser->id,
        'token' => 'logout-token-b',
        'platform' => 'android',
    ]);
    $token = fr09Token($waliUser);

    $this->withToken($token)->postJson('/api/v1/auth/logout')
        ->assertOk();

    $this->assertDatabaseMissing('device_token', ['user_id' => $waliUser->id]);
});

it('allows web staff to manage their own notifications while keeping device tokens mobile-only', function (Role $role) {
    $user = User::factory()->create(['role' => $role]);
    $first = fr09Notifikasi($user);
    fr09Notifikasi($user);
    $token = fr09Token($user);

    $this->withToken($token)->getJson('/api/v1/notifikasi')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['id' => $first->id]);
    $this->withToken($token)->getJson('/api/v1/notifikasi/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 2);
    $this->withToken($token)->patchJson("/api/v1/notifikasi/{$first->id}/read")
        ->assertOk()
        ->assertJsonPath('data.is_read', true);
    $this->withToken($token)->postJson('/api/v1/notifikasi/read-all')
        ->assertOk()
        ->assertJsonPath('data.updated', 1);
    $this->assertDatabaseHas('notifikasi', [
        'id' => $first->id,
        'user_id' => $user->id,
        'is_read' => true,
    ]);

    $this->withToken($token)->postJson('/api/v1/device-token', [
        'token' => 'unauthorized-token',
        'platform' => 'android',
    ])->assertForbidden();
    $this->withToken($token)->deleteJson('/api/v1/device-token', [
        'token' => 'unauthorized-token',
    ])->assertForbidden();
})->with([
    'admin' => Role::Admin,
    'pimpinan' => Role::Pimpinan,
    'bendahara' => Role::Bendahara,
    'ustadz' => Role::Ustadz,
]);

it('forbids roles outside web notification access and the wali mobile app', function () {
    $user = User::factory()->create(['role' => Role::KepalaPengasuhan]);
    $token = fr09Token($user);

    $this->withToken($token)->getJson('/api/v1/notifikasi')->assertForbidden();
    $this->withToken($token)->getJson('/api/v1/notifikasi/unread-count')->assertForbidden();
    $this->withToken($token)->patchJson('/api/v1/notifikasi/999999/read')->assertForbidden();
    $this->withToken($token)->postJson('/api/v1/notifikasi/read-all')->assertForbidden();
    $this->withToken($token)->postJson('/api/v1/device-token', [
        'token' => 'unauthorized-token',
        'platform' => 'android',
    ])->assertForbidden();
    $this->withToken($token)->deleteJson('/api/v1/device-token', [
        'token' => 'unauthorized-token',
    ])->assertForbidden();
});
