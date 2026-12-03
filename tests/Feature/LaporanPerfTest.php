<?php

use App\Enums\Role;
use App\Enums\StatusKehadiran;
use App\Models\Asrama;
use App\Models\JenisKegiatan;
use App\Models\Kelas;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

it('exports 5000 rows to XLSX within 10s and PDF within max_baris_pdf limit within 10s', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

    $admin = User::factory()->create([
        'role' => Role::Admin,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $token = $admin->createToken('fr11-perf', ['access'])->plainTextToken;

    $kelas = Kelas::factory()->create(['nama' => 'Perf 1']);
    $kegiatan = JenisKegiatan::factory()->create();
    $wali = Wali::factory()->create();
    $asrama = Asrama::factory()->create();
    $now = now()->format('Y-m-d H:i:s');

    $santriRows = [];
    for ($i = 1; $i <= 5000; $i++) {
        $santriRows[] = [
            'nis' => sprintf('P%05d', $i),
            'nama' => "Santri Perf {$i}",
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Bengkalis',
            'tgl_lahir' => '2010-01-01',
            'alamat' => 'Bengkalis',
            'kelas_id' => $kelas->id,
            'asrama_id' => $asrama->id,
            'wali_id' => $wali->id,
            'tgl_masuk' => '2026-01-01',
            'status' => 'aktif',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    foreach (array_chunk($santriRows, 500) as $chunk) {
        DB::table('santris')->insert($chunk);
    }

    $santriIds = DB::table('santris')->pluck('id');
    $kehadiranRows = [];
    foreach ($santriIds as $id) {
        $kehadiranRows[] = [
            'santri_id' => $id,
            'jenis_kegiatan_id' => $kegiatan->id,
            'tanggal' => '2026-12-05',
            'status' => StatusKehadiran::Hadir->value,
            'menit_terlambat' => 0,
            'catatan' => null,
            'dicatat_oleh' => $admin->id,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    foreach (array_chunk($kehadiranRows, 500) as $chunk) {
        DB::table('kehadiran')->insert($chunk);
    }

    // Measure XLSX 5000 rows
    $xlsxStart = microtime(true);
    $xlsxResp = $this->withToken($token)
        ->get('/api/v1/laporan/LP-01/export?format=xlsx&dari=2026-12-01&sampai=2026-12-31')
        ->assertOk();
    $xlsxElapsed = microtime(true) - $xlsxStart;

    // Measure PDF at 500 rows (subset via another kelas or check max_baris_pdf)
    $pdfLimit = (int) config('pesantren.laporan.max_baris_pdf', 1000);
    $kelasPdf = Kelas::factory()->create(['nama' => 'Perf PDF']);
    DB::table('santris')
        ->whereIn('id', $santriIds->take($pdfLimit)->all())
        ->update(['kelas_id' => $kelasPdf->id]);

    Auth::forgetGuards();
    $pdfStart = microtime(true);
    $pdfResp = $this->withToken($token)
        ->get("/api/v1/laporan/LP-01/export?format=pdf&kelas_id={$kelasPdf->id}&dari=2026-12-01&sampai=2026-12-31")
        ->assertOk();
    $pdfElapsed = microtime(true) - $pdfStart;

    fwrite(STDERR, sprintf(
        "\n[FR-11 PERF] XLSX 5000 baris: %.3fs (status %d) | PDF %d baris: %.3fs (status %d)\n",
        $xlsxElapsed,
        $xlsxResp->getStatusCode(),
        $pdfLimit,
        $pdfElapsed,
        $pdfResp->getStatusCode(),
    ));

    expect($xlsxElapsed)->toBeLessThan(10.0)
        ->and($pdfElapsed)->toBeLessThan(10.0);
})->group('perf');
