<?php

use App\Enums\Role;
use App\Enums\StatusSantri;
use App\Enums\TipeNotifikasi;
use App\Models\AuditLog;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\NotifyService;
use App\Services\PerizinanService;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

uses(RefreshDatabase::class);

function fr05User(Role $role): User
{
    return User::factory()->create([
        'role' => $role,
        'must_change_password' => false,
    ]);
}

function fr05Token(User $user): string
{
    return $user->createToken('fr05-test', ['access'])->plainTextToken;
}

/**
 * @return array{santri: Santri, wali: Wali}
 */
function fr05Santri(array $attributes = []): array
{
    $wali = Wali::factory()->create();
    $santri = Santri::factory()->for($wali)->create($attributes);

    return ['santri' => $santri, 'wali' => $wali];
}

function fr05Perizinan(Santri $santri, User $pengaju, array $attributes = []): Perizinan
{
    return Perizinan::factory()
        ->for($santri)
        ->for($pengaju, 'diajukanOleh')
        ->create([
            'jenis' => 'keluar',
            'alasan' => 'Keperluan keluarga.',
            'tgl_mulai' => '2026-12-10',
            'tgl_rencana_kembali' => '2026-12-11',
            'status' => 'diajukan',
            ...$attributes,
        ]);
}

function fr05CallAction(TestCase $test, string $action, string $token, int $perizinanId, array $payload = []): TestResponse
{
    $url = "/api/v1/perizinan/{$perizinanId}/{$action}";

    return match ($action) {
        'setujui', 'tolak', 'berangkat', 'kembali', 'batal' => $test->withToken($token)->postJson($url, $payload),
        default => throw new InvalidArgumentException("Unknown perizinan action: {$action}"),
    };
}

it('AC-05.1 applies the complete status transition matrix and returns 409 for every forbidden edge', function (
    string $status,
    string $action,
    ?string $expectedStatus,
) {
    $user = fr05User(Role::KepalaPengasuhan);
    $santri = fr05Santri()['santri'];
    $permit = fr05Perizinan($santri, $user, ['status' => $status]);
    $payload = match ($action) {
        'tolak' => ['catatan_keputusan' => 'Tidak memenuhi ketentuan.'],
        'kembali' => ['tgl_kembali_aktual' => '2026-12-10 12:00:00'],
        default => [],
    };

    $response = fr05CallAction($this, $action, fr05Token($user), $permit->id, $payload);

    if ($expectedStatus === null) {
        $response->assertConflict()
            ->assertJsonPath('error.code', 'CONFLICT');

        expect($permit->fresh()->status->value)->toBe($status);

        return;
    }

    $response->assertOk()
        ->assertJsonPath('data.status', $expectedStatus);
    expect($permit->fresh()->status->value)->toBe($expectedStatus);

    if ($action === 'setujui') {
        expect($permit->fresh()->disetujui_oleh)->toBe($user->id);
    }

    if ($action === 'berangkat') {
        expect($permit->fresh()->tgl_berangkat_aktual)->not->toBeNull();
    }
})->with([
    'diajukan can be approved' => ['diajukan', 'setujui', 'disetujui'],
    'diajukan can be rejected' => ['diajukan', 'tolak', 'ditolak'],
    'diajukan can be canceled' => ['diajukan', 'batal', 'dibatalkan'],
    'disetujui can depart' => ['disetujui', 'berangkat', 'disetujui'],
    'disetujui can be canceled' => ['disetujui', 'batal', 'dibatalkan'],
    'sedang izin can return on time' => ['sedang_izin', 'kembali', 'disetujui'],
    'diajukan cannot depart' => ['diajukan', 'berangkat', null],
    'diajukan cannot return' => ['diajukan', 'kembali', null],
    'disetujui cannot return' => ['disetujui', 'kembali', null],
    'disetujui cannot be rejected' => ['disetujui', 'tolak', null],
    'sedang izin cannot be approved' => ['sedang_izin', 'setujui', null],
    'sedang izin cannot be rejected' => ['sedang_izin', 'tolak', null],
    'sedang izin cannot be canceled' => ['sedang_izin', 'batal', null],
    'ditolak cannot be approved' => ['ditolak', 'setujui', null],
    'ditolak cannot be rejected' => ['ditolak', 'tolak', null],
    'ditolak cannot depart' => ['ditolak', 'berangkat', null],
    'ditolak cannot return' => ['ditolak', 'kembali', null],
    'ditolak cannot be canceled' => ['ditolak', 'batal', null],
    'kembali cannot be approved' => ['kembali', 'setujui', null],
    'kembali cannot be rejected' => ['kembali', 'tolak', null],
    'kembali cannot depart' => ['kembali', 'berangkat', null],
    'kembali cannot return twice' => ['kembali', 'kembali', null],
    'kembali cannot be canceled' => ['kembali', 'batal', null],
    'terlambat kembali cannot be approved' => ['terlambat_kembali', 'setujui', null],
    'terlambat kembali cannot be rejected' => ['terlambat_kembali', 'tolak', null],
    'terlambat kembali cannot depart' => ['terlambat_kembali', 'berangkat', null],
    'terlambat kembali cannot return twice' => ['terlambat_kembali', 'kembali', null],
    'terlambat kembali cannot be canceled' => ['terlambat_kembali', 'batal', null],
    'dibatalkan cannot be approved' => ['dibatalkan', 'setujui', null],
    'dibatalkan cannot be rejected' => ['dibatalkan', 'tolak', null],
    'dibatalkan cannot depart' => ['dibatalkan', 'berangkat', null],
    'dibatalkan cannot return' => ['dibatalkan', 'kembali', null],
    'dibatalkan cannot be canceled twice' => ['dibatalkan', 'batal', null],
]);

it('AC-05.1 returns 409 for an invalid approval transition before applying D-08', function () {
    $head = fr05User(Role::KepalaPengasuhan);
    $permit = fr05Perizinan(fr05Santri()['santri'], $head, [
        'status' => 'ditolak',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-13',
    ]);

    $this->withToken(fr05Token($head))->postJson("/api/v1/perizinan/{$permit->id}/setujui", [])
        ->assertConflict();
});

it('AC-05.2 returns 422 when the planned return date precedes the start date', function () {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];

    $this->withToken(fr05Token($admin))->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'keluar',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-12',
        'tgl_rencana_kembali' => '2026-12-11',
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonFragment(['field' => 'tgl_rencana_kembali']);
});

it('AC-05.2 requires an active santri and a non-empty reason when submitting a request', function () {
    $admin = fr05User(Role::Admin);
    $inactiveSantri = fr05Santri(['status' => StatusSantri::Keluar])['santri'];
    $activeSantri = fr05Santri()['santri'];
    $token = fr05Token($admin);

    $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $inactiveSantri->id,
        'jenis' => 'keluar',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-11',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'santri_id']);

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $activeSantri->id,
        'jenis' => 'keluar',
        'alasan' => '',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-11',
    ])->assertUnprocessable()
        ->assertJsonFragment(['field' => 'alasan']);
});

it('AC-05.3 returns 422 when rejecting a request without a decision note', function () {
    $head = fr05User(Role::KepalaPengasuhan);
    $permit = fr05Perizinan(fr05Santri()['santri'], $head);

    $this->withToken(fr05Token($head))->postJson("/api/v1/perizinan/{$permit->id}/tolak", [])
        ->assertUnprocessable()
        ->assertJsonFragment(['field' => 'catatan_keputusan']);

    expect($permit->fresh()->status->value)->toBe('diajukan');
});

it('AC-05.4 returns the late day count and treats return on the planned date as on time', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));

    try {
        $head = fr05User(Role::KepalaPengasuhan);
        $santri = fr05Santri()['santri'];
        $latePermit = fr05Perizinan($santri, $head, [
            'status' => 'sedang_izin',
            'tgl_mulai' => '2026-11-25',
            'tgl_rencana_kembali' => '2026-11-27',
        ]);
        $onTimePermit = fr05Perizinan($santri, $head, [
            'status' => 'sedang_izin',
            'tgl_mulai' => '2026-11-28',
            'tgl_rencana_kembali' => '2026-11-30',
        ]);
        $token = fr05Token($head);

        $this->withToken($token)->postJson("/api/v1/perizinan/{$latePermit->id}/kembali", [
            'tgl_kembali_aktual' => '2026-12-01 09:00:00',
        ])->assertOk()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.realisasi', 'terlambat_kembali')
            ->assertJsonPath('data.terlambat_menit', 4860);
        expect(array_key_exists('terlambat_hari', $latePermit->fresh()->getAttributes()))->toBeFalse();

        Auth::forgetGuards();
        $this->withToken($token)->postJson("/api/v1/perizinan/{$onTimePermit->id}/kembali", [
            'tgl_kembali_aktual' => '2026-11-30 20:00:00',
        ])->assertOk()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.realisasi', 'kembali')
            ->assertJsonPath('data.terlambat_menit', 0);
    } finally {
        Carbon::setTestNow();
    }
});

it('AC-05.5 rejects overlapping active requests but accepts adjacent and terminal-state ranges', function () {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    fr05Perizinan($santri, $admin, [
        'status' => 'disetujui',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);
    $token = fr05Token($admin);

    $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'pulang',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-12',
        'tgl_rencana_kembali' => '2026-12-14',
    ])->assertConflict();

    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'pulang',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-13',
        'tgl_rencana_kembali' => '2026-12-14',
    ])->assertCreated();

    $terminalSantri = fr05Santri()['santri'];
    fr05Perizinan($terminalSantri, $admin, [
        'status' => 'kembali',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);
    Auth::forgetGuards();
    $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $terminalSantri->id,
        'jenis' => 'keluar',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-11',
        'tgl_rencana_kembali' => '2026-12-13',
    ])->assertCreated();
});

it('AC-05.5 rejects overlap against each active permission status', function (string $activeStatus) {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    fr05Perizinan($santri, $admin, [
        'status' => $activeStatus,
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);

    $this->withToken(fr05Token($admin))->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'keluar',
        'alasan' => 'Rentang bertumpang tindih.',
        'tgl_mulai' => '2026-12-11',
        'tgl_rencana_kembali' => '2026-12-13',
    ])->assertConflict();
})->with([
    'diajukan' => 'diajukan',
    'disetujui' => 'disetujui',
    'sedang izin' => 'sedang_izin',
]);

it('AC-05.5 allows overlapping dates for every terminal permission status', function (string $terminalStatus) {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    fr05Perizinan($santri, $admin, [
        'status' => $terminalStatus,
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);

    $this->withToken(fr05Token($admin))->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'keluar',
        'alasan' => 'Rentang terminal boleh digunakan kembali.',
        'tgl_mulai' => '2026-12-11',
        'tgl_rencana_kembali' => '2026-12-13',
    ])->assertCreated();
})->with([
    'ditolak' => 'ditolak',
    'kembali' => 'kembali',
    'terlambat kembali' => 'terlambat_kembali',
    'dibatalkan' => 'dibatalkan',
]);

it('AC-05.6 sends one notification to the santris own wali and audits every successful transition', function () {
    $head = fr05User(Role::KepalaPengasuhan);
    $waliUserA = fr05User(Role::Wali);
    $waliA = Wali::factory()->for($waliUserA)->create();
    $waliUserB = fr05User(Role::Wali);
    $waliB = Wali::factory()->for($waliUserB)->create();
    $santri = Santri::factory()->for($waliA)->create();
    $otherSantri = Santri::factory()->for($waliB)->create();
    $token = fr05Token($head);

    $approved = $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'keluar',
        'alasan' => 'Kunjungan keluarga.',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-11',
    ])->assertCreated();
    $approvedId = $approved->json('data.id');

    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$approvedId}/setujui", [])
        ->assertOk();
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$approvedId}/berangkat", [])
        ->assertOk();
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$approvedId}/kembali", [
        'tgl_kembali_aktual' => '2026-12-11 12:00:00',
    ])->assertOk();

    $rejected = $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'pulang',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-13',
        'tgl_rencana_kembali' => '2026-12-14',
    ])->assertCreated();
    $rejectedId = $rejected->json('data.id');
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$rejectedId}/tolak", [
        'catatan_keputusan' => 'Jadwal tidak memungkinkan.',
    ])->assertOk();

    $canceled = $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'keluar',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-16',
        'tgl_rencana_kembali' => '2026-12-17',
    ])->assertCreated();
    $canceledId = $canceled->json('data.id');
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$canceledId}/batal", [])
        ->assertOk();

    $late = $this->withToken($token)->postJson('/api/v1/perizinan', [
        'santri_id' => $santri->id,
        'jenis' => 'pulang',
        'alasan' => 'Keperluan keluarga.',
        'tgl_mulai' => '2026-12-19',
        'tgl_rencana_kembali' => '2026-12-20',
    ])->assertCreated();
    $lateId = $late->json('data.id');
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$lateId}/setujui", [])
        ->assertOk();
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$lateId}/berangkat", [])
        ->assertOk();
    Auth::forgetGuards();
    $this->withToken($token)->postJson("/api/v1/perizinan/{$lateId}/kembali", [
        'tgl_kembali_aktual' => '2026-12-22 12:00:00',
    ])->assertOk();

    expect(Notifikasi::query()->where('user_id', $waliUserA->id)->count())->toBe(12)
        ->and(Notifikasi::query()->where('user_id', $waliUserB->id)->count())->toBe(0);

    foreach ([
        [$approvedId, TipeNotifikasi::PerizinanDiajukan],
        [$approvedId, TipeNotifikasi::PerizinanDisetujui],
        [$approvedId, TipeNotifikasi::PerizinanBerangkat],
        [$approvedId, TipeNotifikasi::PerizinanKembali],
        [$rejectedId, TipeNotifikasi::PerizinanDiajukan],
        [$rejectedId, TipeNotifikasi::PerizinanDitolak],
        [$canceledId, TipeNotifikasi::PerizinanDiajukan],
        [$canceledId, TipeNotifikasi::PerizinanDibatalkan],
        [$lateId, TipeNotifikasi::PerizinanDiajukan],
        [$lateId, TipeNotifikasi::PerizinanDisetujui],
        [$lateId, TipeNotifikasi::PerizinanBerangkat],
        [$lateId, TipeNotifikasi::PerizinanTerlambatKembali],
    ] as [$perizinanId, $type]) {
        expect(Notifikasi::query()
            ->where('user_id', $waliUserA->id)
            ->where('ref_type', 'perizinan')
            ->where('ref_id', $perizinanId)
            ->where('tipe', $type)
            ->count())->toBe(1);
    }

    foreach ([$approvedId => 4, $rejectedId => 2, $canceledId => 2, $lateId => 4] as $perizinanId => $expectedAuditCount) {
        expect(DB::table('audit_log')
            ->where('entitas', 'perizinan')
            ->where('entitas_id', (string) $perizinanId)
            ->count())->toBe($expectedAuditCount);
    }

    $approvalAudit = AuditLog::query()
        ->where('entitas', 'perizinan')
        ->where('entitas_id', (string) $approvedId)
        ->where('aksi', 'approve')
        ->firstOrFail();
    expect($approvalAudit->sebelum['status'])->toBe('menunggu')
        ->and($approvalAudit->sesudah['status'])->toBe('disetujui');

    expect($otherSantri->wali_id)->toBe($waliB->id);
});

it('AC-05.6 keeps a committed transition when notification creation throws', function () {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    $permit = fr05Perizinan($santri, $admin);
    $this->mock(NotifyService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('notify')->once()->andThrow(new RuntimeException('Notify unavailable.'));
    });

    $response = $this->withToken(fr05Token($admin))->postJson("/api/v1/perizinan/{$permit->id}/batal", []);

    $response->assertOk();
    expect($permit->fresh()->status->value)->toBe('dibatalkan');
});

it('AC-05.7 permits kepala and ustadz to approve and denies pimpinan and admin', function () {
    $head = fr05User(Role::KepalaPengasuhan);
    $pimpinan = fr05User(Role::Pimpinan);
    $admin = fr05User(Role::Admin);
    $ustadz = fr05User(Role::Ustadz);
    $santri = fr05Santri()['santri'];
    $twoDays = fr05Perizinan($santri, $head, [
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-12',
    ]);
    $threeDays = fr05Perizinan($santri, $head, [
        'tgl_mulai' => '2026-12-14',
        'tgl_rencana_kembali' => '2026-12-17',
    ]);

    $this->withToken(fr05Token($head))->postJson("/api/v1/perizinan/{$twoDays->id}/setujui", [])
        ->assertOk();

    Auth::forgetGuards();
    $this->withToken(fr05Token($head))->postJson("/api/v1/perizinan/{$threeDays->id}/setujui", [])
        ->assertOk();

    $threeDaysForLeader = fr05Perizinan($santri, $head, [
        'tgl_mulai' => '2026-12-20',
        'tgl_rencana_kembali' => '2026-12-23',
    ]);
    Auth::forgetGuards();
    $this->withToken(fr05Token($pimpinan))->postJson("/api/v1/perizinan/{$threeDaysForLeader->id}/setujui", [])
        ->assertForbidden();

    $twoDaysForLeader = fr05Perizinan($santri, $head, [
        'tgl_mulai' => '2026-12-25',
        'tgl_rencana_kembali' => '2026-12-27',
    ]);
    Auth::forgetGuards();
    $this->withToken(fr05Token($pimpinan))->postJson("/api/v1/perizinan/{$twoDaysForLeader->id}/setujui", [])
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken(fr05Token($admin))->postJson("/api/v1/perizinan/{$threeDays->id}/setujui", [])
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken(fr05Token($ustadz))->postJson("/api/v1/perizinan/{$threeDays->id}/setujui", [])
        ->assertNotFound();
});

it('limits staff reads to santri scope and denies unauthorized write roles', function () {
    $ustadz = fr05User(Role::Ustadz);
    $assignedClass = Kelas::factory()->create();
    $ustadzRecord = Ustadz::factory()->for($ustadz)->create();
    $ustadzRecord->kelas()->attach($assignedClass);
    $insideSantri = Santri::factory()->for($assignedClass)->create();
    $outsideSantri = fr05Santri()['santri'];
    $head = fr05User(Role::KepalaPengasuhan);
    $insidePermit = fr05Perizinan($insideSantri, $head);
    $outsidePermit = fr05Perizinan($outsideSantri, $head, [
        'tgl_mulai' => '2026-12-12',
        'tgl_rencana_kembali' => '2026-12-13',
    ]);
    $ustadzToken = fr05Token($ustadz);

    $this->withToken($ustadzToken)->getJson('/api/v1/perizinan')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $insidePermit->id);

    Auth::forgetGuards();
    $this->withToken($ustadzToken)->getJson("/api/v1/perizinan/{$outsidePermit->id}")
        ->assertNotFound();

    Auth::forgetGuards();
    $this->withToken($ustadzToken)->postJson('/api/v1/perizinan', [
        'santri_id' => $outsideSantri->id,
        'jenis' => 'keluar',
        'alasan' => 'Tidak diizinkan.',
        'tgl_mulai' => '2026-12-20',
        'tgl_rencana_kembali' => '2026-12-21',
    ])->assertNotFound();

    foreach ([Role::Bendahara, Role::Wali] as $role) {
        $user = fr05User($role);
        Auth::forgetGuards();
        $this->withToken(fr05Token($user))->getJson('/api/v1/perizinan')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken(fr05Token($user))->postJson('/api/v1/perizinan', [])->assertForbidden();
    }

    Auth::forgetGuards();
    $this->withToken(fr05Token($ustadz))->putJson("/api/v1/perizinan/{$insidePermit->id}", [
        'alasan' => 'Ubah alasan.',
    ])->assertOk();
    foreach ([
        ['berangkat', []],
        ['kembali', ['tgl_kembali_aktual' => '2026-12-13 12:00:00']],
    ] as [$action, $payload]) {
        Auth::forgetGuards();
        $this->withToken($ustadzToken)->postJson("/api/v1/perizinan/{$insidePermit->id}/{$action}", $payload)
            ->assertConflict();
    }

    Auth::forgetGuards();
    $this->withToken($ustadzToken)->getJson('/api/v1/perizinan/aktif')->assertOk();
});

it('returns 404 when a wali requests another walis child permissions', function () {
    $waliUserA = fr05User(Role::Wali);
    $waliA = Wali::factory()->for($waliUserA)->create();
    $waliB = Wali::factory()->create();
    $santriA = Santri::factory()->for($waliA)->create();
    $santriB = Santri::factory()->for($waliB)->create();
    $ownPermit = fr05Perizinan($santriA, fr05User(Role::Admin));
    $foreignPermit = fr05Perizinan($santriB, fr05User(Role::Admin));

    $this->withToken(fr05Token($waliUserA))
        ->getJson("/api/v1/wali/santri/{$santriB->id}/perizinan")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    Auth::forgetGuards();
    $this->withToken(fr05Token($waliUserA))
        ->getJson("/api/v1/wali/santri/{$santriA->id}/perizinan?status=diajukan")
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $ownPermit->id);

    expect($foreignPermit->santri_id)->toBe($santriB->id);
});

it('returns 409 when updating a request that is not pending', function () {
    $admin = fr05User(Role::Admin);
    $permit = fr05Perizinan(fr05Santri()['santri'], $admin, ['status' => 'disetujui']);

    $this->withToken(fr05Token($admin))->putJson("/api/v1/perizinan/{$permit->id}", [
        'alasan' => 'Perubahan alasan.',
    ])->assertConflict();
});

it('does not allow callers to bypass the status transition table through PUT data', function () {
    $admin = fr05User(Role::Admin);
    $permit = fr05Perizinan(fr05Santri()['santri'], $admin);

    $this->withToken(fr05Token($admin))->putJson("/api/v1/perizinan/{$permit->id}", [
        'status' => 'ditolak',
    ])->assertUnprocessable();

    expect($permit->fresh()->status->value)->toBe('diajukan');
});

it('allows admin and head to edit pending requests while leaders cannot create or edit', function () {
    $admin = fr05User(Role::Admin);
    $head = fr05User(Role::KepalaPengasuhan);
    $pimpinan = fr05User(Role::Pimpinan);
    $santri = fr05Santri()['santri'];
    $permit = fr05Perizinan($santri, $head);

    $this->withToken(fr05Token($admin))->putJson("/api/v1/perizinan/{$permit->id}", [
        'alasan' => 'Keperluan keluarga diperbarui.',
    ])->assertOk()
        ->assertJsonPath('data.alasan', 'Keperluan keluarga diperbarui.');

    $updateAudit = AuditLog::query()
        ->where('entitas', 'perizinan')
        ->where('entitas_id', (string) $permit->id)
        ->where('aksi', 'update')
        ->firstOrFail();
    expect($updateAudit->sebelum['status'])->toBe('diajukan')
        ->and($updateAudit->sesudah['status'])->toBe('diajukan')
        ->and($permit->fresh()->diajukan_oleh)->toBe($head->id);

    Auth::forgetGuards();
    $this->withToken(fr05Token($pimpinan))->postJson('/api/v1/perizinan', [])
        ->assertForbidden();

    Auth::forgetGuards();
    $this->withToken(fr05Token($pimpinan))->putJson("/api/v1/perizinan/{$permit->id}", [
        'alasan' => 'Tidak boleh diubah pimpinan.',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->withToken(fr05Token($admin))->postJson("/api/v1/perizinan/{$permit->id}/tolak", [
        'catatan_keputusan' => 'Admin tidak berwenang menolak.',
    ])->assertForbidden();
});

it('seeds multiple example permission statuses idempotently for development', function () {
    $seeder = app(DevelopmentDataSeeder::class);

    $seeder->run();
    $seeded = Perizinan::query()->where('alasan', 'Data contoh perizinan pengembangan.');

    expect($seeded->count())->toBe(7);

    foreach ([
        'menunggu',
        'disetujui',
        'ditolak',
        'dibatalkan',
    ] as $status) {
        expect(Perizinan::query()
            ->where('alasan', 'Data contoh perizinan pengembangan.')
            ->where('status', $status)
            ->exists())->toBeTrue();
    }

    $seeder->run();

    expect(Perizinan::query()
        ->where('alasan', 'Data contoh perizinan pengembangan.')
        ->count())->toBe(7);
});

it('filters permission lists and only marks overdue ongoing permissions as late', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00', 'Asia/Jakarta'));

    try {
        $admin = fr05User(Role::Admin);
        $santri = fr05Santri()['santri'];
        $classSantri = fr05Santri()['santri'];
        $overdue = fr05Perizinan($santri, $admin, [
            'jenis' => 'pulang',
            'status' => 'sedang_izin',
            'tgl_mulai' => '2026-12-10',
            'tgl_rencana_kembali' => '2026-12-12',
        ]);
        $notOverdue = fr05Perizinan($santri, $admin, [
            'status' => 'sedang_izin',
            'tgl_mulai' => '2026-12-13',
            'tgl_rencana_kembali' => '2026-12-16',
        ]);
        fr05Perizinan($santri, $admin, [
            'status' => 'disetujui',
            'tgl_mulai' => '2026-12-17',
            'tgl_rencana_kembali' => '2026-12-18',
        ]);
        $dueTodaySantri = fr05Santri()['santri'];
        fr05Perizinan($dueTodaySantri, $admin, [
            'status' => 'sedang_izin',
            'tgl_mulai' => '2026-12-14',
            'tgl_rencana_kembali' => '2026-12-15',
        ]);
        fr05Perizinan($classSantri, $admin, [
            'jenis' => 'pulang',
            'status' => 'disetujui',
            'tgl_mulai' => '2026-12-10',
            'tgl_rencana_kembali' => '2026-12-12',
        ]);
        $token = fr05Token($admin);

        $this->withToken($token)->getJson('/api/v1/perizinan/aktif?terlambat=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $overdue->id);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/perizinan?'.http_build_query([
            'santri_id' => $santri->id,
            'jenis' => 'pulang',
            'status' => 'sedang_izin',
            'dari' => '2026-12-10',
            'sampai' => '2026-12-15',
        ]))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $overdue->id);

        Auth::forgetGuards();
        $this->withToken($token)->getJson("/api/v1/perizinan?kelas_id={$classSantri->kelas_id}&jenis=pulang")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/perizinan/aktif')
            ->assertOk()
            ->assertJsonPath('meta.total', 5);

        expect($notOverdue->status->value)->toBe('sedang_izin');
    } finally {
        Carbon::setTestNow();
    }
});

it('maps only ongoing permissions covering the requested date for FR-04', function () {
    $admin = fr05User(Role::Admin);
    $statuses = [
        'disetujui' => fr05Santri()['santri'],
        'sedang_izin' => fr05Santri()['santri'],
        'kembali' => fr05Santri()['santri'],
    ];
    $permits = [];

    foreach ($statuses as $status => $santri) {
        $permits[$status] = fr05Perizinan($santri, $admin, [
            'status' => $status,
            'tgl_mulai' => '2026-12-10',
            'tgl_rencana_kembali' => '2026-12-12',
        ]);
    }

    $ids = array_map(fn (Santri $santri): int => (int) $santri->id, array_values($statuses));
    $cases = [
        'before range' => ['2026-12-09', []],
        'first day inclusive' => ['2026-12-10', [$statuses['sedang_izin']->id => $permits['sedang_izin']->id]],
        'middle day inclusive' => ['2026-12-11', [$statuses['sedang_izin']->id => $permits['sedang_izin']->id]],
        'last day inclusive' => ['2026-12-12', [$statuses['sedang_izin']->id => $permits['sedang_izin']->id]],
        'after range' => ['2026-12-13', []],
    ];

    foreach ($cases as [$date, $expected]) {
        $actual = app(PerizinanService::class)
            ->izinAktifPadaTanggal($ids, Carbon::parse($date))
            ->map(fn (Perizinan $permit): int => (int) $permit->id)
            ->all();

        expect($actual)->toBe($expected);
    }
});

it('does not issue per-row queries when listing 50 permissions with their relations', function () {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    Perizinan::factory()->count(50)
        ->for($santri)
        ->for($admin, 'diajukanOleh')
        ->create();
    $queryCount = 0;
    DB::listen(function (QueryExecuted $query) use (&$queryCount): void {
        $queryCount++;
    });

    $this->withToken(fr05Token($admin))->getJson('/api/v1/perizinan?per_page=100')
        ->assertOk()
        ->assertJsonCount(50, 'data');

    expect($queryCount)->toBeLessThanOrEqual(15);
});

it('includes current and latest permission details in the santri summary', function () {
    $admin = fr05User(Role::Admin);
    $santri = fr05Santri()['santri'];
    fr05Perizinan($santri, $admin, [
        'status' => 'sedang_izin',
        'tgl_mulai' => '2026-12-10',
        'tgl_rencana_kembali' => '2026-12-11',
    ]);

    $this->withToken(fr05Token($admin))->getJson("/api/v1/santri/{$santri->id}/ringkasan")
        ->assertOk()
        ->assertJsonPath('data.ringkasan.perizinan.berjalan', 1)
        ->assertJsonPath('data.ringkasan.perizinan.terbaru.status', 'sedang_izin');
});

it('AC-05.8 lets a wali create idempotently and 404 for another walis santri', function () {
    $waliUser = fr05User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $own = Santri::factory()->for($wali)->create();
    $other = fr05Santri()['santri'];
    $payload = [
        'jenis' => 'sakit',
        'alasan' => 'Sedang berobat.',
        'mulai_pada' => '2026-12-20 08:00:00',
        'selesai_pada' => '2026-12-21 16:00:00',
    ];

    $first = $this->withToken(fr05Token($waliUser))
        ->withHeader('Idempotency-Key', 'fr05-wali-create')
        ->postJson("/api/v1/wali/santri/{$own->id}/perizinan", $payload)
        ->assertCreated();
    $second = $this->withToken(fr05Token($waliUser))
        ->withHeader('Idempotency-Key', 'fr05-wali-create')
        ->postJson("/api/v1/wali/santri/{$own->id}/perizinan", $payload)
        ->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Perizinan::query()->where('santri_id', $own->id)->count())->toBe(1);

    $this->withToken(fr05Token($waliUser))
        ->postJson("/api/v1/wali/santri/{$other->id}/perizinan", $payload)
        ->assertNotFound();
});

it('AC-05.9 lets a wali update and soft-delete a pending request', function () {
    $waliUser = fr05User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create();
    $head = fr05User(Role::KepalaPengasuhan);
    $permit = fr05Perizinan($santri, $waliUser, ['status' => 'menunggu']);

    $this->withToken(fr05Token($waliUser))
        ->putJson("/api/v1/wali/santri/{$santri->id}/perizinan/{$permit->id}", [
            'alasan' => 'Perubahan alasan wali.',
        ])
        ->assertOk()
        ->assertJsonPath('data.alasan', 'Perubahan alasan wali.');

    $this->withToken(fr05Token($waliUser))
        ->deleteJson("/api/v1/wali/santri/{$santri->id}/perizinan/{$permit->id}")
        ->assertNoContent();

    expect($permit->fresh()->status->value)->toBe('dibatalkan');
    $this->withToken(fr05Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$santri->id}/perizinan/{$permit->id}")
        ->assertNotFound();
    Auth::forgetGuards();
    $this->withToken(fr05Token($head))
        ->getJson("/api/v1/perizinan/{$permit->id}")
        ->assertOk();
});

it('AC-05.11 stores and downloads a private perizinan attachment', function () {
    Storage::fake('local');
    $head = fr05User(Role::KepalaPengasuhan);
    $santri = fr05Santri()['santri'];
    $permit = fr05Perizinan($santri, $head);
    $permit->lampiran_path = Storage::disk('local')->putFile(
        'perizinan/lampiran',
        UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    );
    $permit->save();

    $this->withToken(fr05Token($head))
        ->get("/api/v1/perizinan/{$permit->id}/lampiran")
        ->assertOk();

    $waliUser = User::factory()->create(['role' => Role::Wali, 'must_change_password' => false]);
    $wali = Wali::factory()->for($waliUser)->create();
    $owned = Santri::factory()->for($wali)->create();
    $ownedPermit = fr05Perizinan($owned, $waliUser);
    $ownedPermit->lampiran_path = $permit->lampiran_path;
    $ownedPermit->save();

    Auth::forgetGuards();
    $this->withToken(fr05Token($waliUser))
        ->get("/api/v1/wali/santri/{$owned->id}/perizinan/{$ownedPermit->id}/lampiran")
        ->assertOk();
});
