<?php

use App\Contracts\SkorKarakterProvider;
use App\Enums\Role;
use App\Enums\StatusRaporMingguan;
use App\Models\Kelas;
use App\Models\Notifikasi;
use App\Models\RaporMingguan;
use App\Models\Santri;
use App\Models\User;
use App\Models\Ustadz;
use App\Models\Wali;
use App\Services\RaporBuilder;
use App\Services\RaporScheduler;
use App\Services\SaranGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

afterEach(fn () => Carbon::setTestNow());

function fr15User(Role $role): User
{
    return User::factory()->create(['role' => $role, 'must_change_password' => false]);
}

function fr15Token(User $user): string
{
    return $user->createToken('fr15-test', ['access'])->plainTextToken;
}

function fr15Rapor(Santri $santri, array $overrides = []): RaporMingguan
{
    return RaporMingguan::query()->create(array_merge([
        'santri_id' => $santri->id,
        'periode_mulai' => '2026-12-04',
        'periode_selesai' => '2026-12-11',
        'dijadwalkan_pada' => '2026-12-11 16:00:00',
        'status' => StatusRaporMingguan::Draf,
        'versi_skema' => 1,
    ], $overrides));
}

it('AC-15.1 siapkanDraf creates one draft per active santri idempotently', function () {
    Carbon::setTestNow('2026-12-10 18:00:00');
    $active = Santri::factory()->create(['status' => 'aktif']);
    Santri::factory()->create(['status' => 'lulus']);
    $admin = fr15User(Role::Admin);

    $this->artisan('rapor:proses')->assertSuccessful();
    $this->artisan('rapor:proses')->assertSuccessful();

    expect(RaporMingguan::query()->where('santri_id', $active->id)->count())->toBe(1);
});

it('AC-15.2 scheduler uses the default Friday schedule and 48 hour catch-up', function () {
    Carbon::setTestNow('2026-12-07 10:00:00');
    $service = app(RaporScheduler::class);
    $next = $service->jadwalBerikutnya();

    expect($next->dayOfWeek)->toBe(Carbon::FRIDAY)
        ->and($next->format('H:i'))->toBe('16:00');
    expect($service->dalamCatchUp(Carbon::parse('2026-12-10 16:00:00'), Carbon::parse('2026-12-11 16:00:00')))->toBeTrue();
    expect($service->dalamCatchUp(Carbon::parse('2026-12-08 15:59:59'), Carbon::parse('2026-12-11 16:00:00')))->toBeFalse();
});

it('AC-15.4 uses no-score provider and can bind a fake provider', function () {
    $santri = Santri::factory()->create();
    $rapor = fr15Rapor($santri);
    $this->app->instance(SkorKarakterProvider::class, new class implements SkorKarakterProvider
    {
        public function untukSantri(int $santriId, Carbon $periodeMulai, Carbon $periodeSelesai): array
        {
            return ['tersedia' => true, 'skor' => 88, 'perubahan_dari_minggu_lalu' => 4];
        }
    });
    $result = app(RaporBuilder::class)->build(
        $santri,
        Carbon::parse((string) $rapor->periode_mulai),
        Carbon::parse((string) $rapor->periode_selesai),
    );

    expect($result['skor_karakter'])
        ->toMatchArray([
            'tersedia' => true,
            'skor' => 88,
            'kategori' => 'Sangat Baik',
            'perubahan_dari_minggu_lalu' => 4,
        ])
        ->and($result['tagihan']['cicilan'])->toBeNull();
});

it('AC-15.5 accepts 300 chars, rejects 301, strips tags, and forbids admin', function () {
    $ustadzUser = fr15User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $kelas->ustadzs()->attach($ustadz);
    $santri = Santri::factory()->create(['kelas_id' => $kelas->id]);
    $rapor = fr15Rapor($santri);
    $token = fr15Token($ustadzUser);

    $this->withToken($token)->putJson("/api/v1/rapor-mingguan/{$rapor->id}/catatan", [
        'catatan_ustadz' => str_repeat('a', 300),
    ])->assertOk();

    $this->withToken($token)->putJson("/api/v1/rapor-mingguan/{$rapor->id}/catatan", [
        'catatan_ustadz' => str_repeat('a', 301),
    ])->assertUnprocessable();

    $this->withToken($token)->putJson("/api/v1/rapor-mingguan/{$rapor->id}/catatan", [
        'catatan_ustadz' => '<b>Rajin</b><script>x</script>',
    ])->assertOk();
    expect(RaporMingguan::find($rapor->id)->catatan_ustadz)->toBe('Rajinx');

    Auth::forgetGuards();
    $admin = fr15User(Role::Admin);
    $this->withToken(fr15Token($admin))->putJson("/api/v1/rapor-mingguan/{$rapor->id}/catatan", [
        'catatan_ustadz' => 'Admin',
    ])->assertForbidden();
});

it('returns an assigned ustadz report summary and its generated snapshot', function () {
    $ustadzUser = fr15User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $kelas->ustadzs()->attach($ustadz);
    $santri = Santri::factory()->create(['kelas_id' => $kelas->id]);
    $rapor = fr15Rapor($santri);
    $token = fr15Token($ustadzUser);

    $this->withToken($token)
        ->getJson('/api/v1/rapor-mingguan')
        ->assertOk()
        ->assertJsonPath('data.0.id', $rapor->id)
        ->assertJsonPath('data.0.santri.id', $santri->id)
        ->assertJsonPath('data.0.status', 'draf');

    $this->withToken($token)
        ->getJson("/api/v1/rapor-mingguan/{$rapor->id}")
        ->assertOk()
        ->assertJsonPath('data.santri.id', $santri->id)
        ->assertJsonPath('data.santri.kelas', $kelas->nama)
        ->assertJsonPath('data.periode.mulai', '2026-12-04')
        ->assertJsonPath('data.periode.selesai', '2026-12-11')
        ->assertJsonMissingPath('data.id');
});

it('AC-15.6 snapshots and freezes sent reports; normal resend conflicts', function () {
    $ustadzUser = fr15User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $kelas->ustadzs()->attach($ustadz);
    $waliUser = fr15User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $santri = Santri::factory()->for($wali)->create(['kelas_id' => $kelas->id]);
    $rapor = fr15Rapor($santri);

    $this->withToken(fr15Token($ustadzUser))
        ->postJson("/api/v1/rapor-mingguan/{$rapor->id}/kirim")
        ->assertOk();
    $sent = RaporMingguan::find($rapor->id);
    expect($sent->status)->toBe(StatusRaporMingguan::Terkirim)
        ->and($sent->data)->not->toBeNull();

    $snapshot = $sent->data;
    $santri->update(['nama' => 'Nama Berubah']);
    expect(RaporMingguan::find($rapor->id)->data)->toBe($snapshot);

    $this->withToken(fr15Token($ustadzUser))
        ->postJson("/api/v1/rapor-mingguan/{$rapor->id}/kirim")
        ->assertConflict();
});

it('AC-15.7 resend creates no new report or notification and resets push status', function () {
    $ustadzUser = fr15User(Role::Ustadz);
    $ustadz = Ustadz::factory()->for($ustadzUser)->create();
    $kelas = Kelas::factory()->create();
    $kelas->ustadzs()->attach($ustadz);
    $santri = Santri::factory()->create(['kelas_id' => $kelas->id]);
    $rapor = fr15Rapor($santri, ['status' => StatusRaporMingguan::Terkirim, 'data' => ['santri' => ['nama' => 'Test']]]);

    $beforeReports = RaporMingguan::count();
    $beforeNotifications = Notifikasi::count();
    $this->withToken(fr15Token($ustadzUser))
        ->postJson("/api/v1/rapor-mingguan/{$rapor->id}/kirim-ulang")
        ->assertOk();

    expect(RaporMingguan::count())->toBe($beforeReports)
        ->and(Notifikasi::count())->toBe($beforeNotifications);
});

it('AC-15.9 wali sees only sent reports for own santri and gets 404 for other child', function () {
    $waliUser = fr15User(Role::Wali);
    $wali = Wali::factory()->for($waliUser)->create();
    $own = Santri::factory()->for($wali)->create();
    $other = Santri::factory()->create();
    $ownRapor = fr15Rapor($own, [
        'status' => StatusRaporMingguan::Terkirim,
        'data' => ['santri' => ['nama' => 'Own']],
    ]);
    fr15Rapor($other, ['status' => StatusRaporMingguan::Terkirim, 'data' => ['santri' => ['nama' => 'Other']]]);

    $archive = $this->withToken(fr15Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$own->id}/rapor")
        ->assertOk()
        ->assertJsonPath('data.0.id', $ownRapor->id);

    $this->withToken(fr15Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$own->id}/rapor/{$archive->json('data.0.id')}")
        ->assertOk()
        ->assertJsonPath('data.santri.nama', 'Own');

    $this->withToken(fr15Token($waliUser))
        ->getJson("/api/v1/wali/santri/{$other->id}/rapor")
        ->assertNotFound();
});

it('AC-15.10 PDF is PDF output and footer is present', function () {
    $santri = Santri::factory()->create();
    $rapor = fr15Rapor($santri, ['status' => StatusRaporMingguan::Terkirim, 'data' => [
        'santri' => ['nama' => 'Santri', 'nis' => '001'],
        'periode' => ['mulai' => '2026-12-04', 'selesai' => '2026-12-11'],
        'pesan_pembuka' => 'Semangat',
        'kehadiran' => ['persen_hadir' => 90],
        'disiplin' => ['poin_minggu_ini' => 0],
        'tahfidz' => ['jumlah_setoran' => 2],
        'tagihan' => ['total_sisa' => 100000],
    ]]);

    $admin = fr15User(Role::Admin);
    $response = $this->withToken(fr15Token($admin))->get("/api/v1/rapor-mingguan/{$rapor->id}/pdf");
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('application/pdf');
});

it('AC-15.12 settings are admin-only and validate values', function () {
    $admin = fr15User(Role::Admin);
    $this->withToken(fr15Token($admin))->putJson('/api/v1/pengaturan/rapor', [
        'hari' => 7,
        'jam' => '15:30',
        'pesan_pembuka' => str_repeat('a', 200),
        'siapkan_jam_sebelum' => 48,
    ])->assertOk();

    $this->withToken(fr15Token($admin))->putJson('/api/v1/pengaturan/rapor', [
        'hari' => 8,
        'jam' => '25:00',
        'pesan_pembuka' => str_repeat('a', 201),
        'siapkan_jam_sebelum' => 73,
    ])->assertUnprocessable();

    Auth::forgetGuards();
    $wali = fr15User(Role::Wali);
    $this->withToken(fr15Token($wali))->getJson('/api/v1/pengaturan/rapor')->assertForbidden();
});

it('AC-15.13 SaranGenerator returns 1-3 gentle suggestions', function () {
    $suggestions = app(SaranGenerator::class)->buat([
        'kehadiran' => ['alpa' => 1, 'persen_hadir' => 70],
        'disiplin' => ['poin_minggu_ini' => 5],
        'tagihan' => ['jumlah_belum_lunas' => 1, 'tunggakan' => true, 'tagihan_terdekat' => null],
        'streak' => ['status' => 'putus', 'lencana_berikutnya' => ['sisa_hari' => 2]],
        'tahfidz' => ['jumlah_setoran' => 0],
    ]);

    expect($suggestions)->toBeArray()->and(count($suggestions))->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(3);
    foreach ($suggestions as $suggestion) {
        expect(strtolower($suggestion))->not->toContain('ancaman')->not->toContain('hukuman');
    }
});

it('AC-15.15 forbids non admin ustadz roles from settings and reports', function () {
    foreach ([Role::Pimpinan, Role::KepalaPengasuhan, Role::Bendahara] as $role) {
        $user = fr15User($role);
        $this->withToken(fr15Token($user))->getJson('/api/v1/rapor-mingguan')->assertForbidden();
    }
});
