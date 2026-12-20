<?php

use App\Enums\StatusRaporMingguan;
use App\Models\RaporMingguan;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('FR-15 development seeder creates scheduled reports with demo scores idempotently', function () {
    config(['app.admin.password' => 'DevelopmentSeed123!']);
    $this->travelTo(Carbon::parse('2026-12-09 12:00:00', 'Asia/Jakarta'));

    $seeder = app(DevelopmentDataSeeder::class);
    $seeder->run();

    $rapors = RaporMingguan::query()->orderBy('santri_id')->get();
    $drafts = $rapors->where('status', StatusRaporMingguan::Draf);
    $sent = $rapors->where('status', StatusRaporMingguan::Terkirim);

    expect($rapors)->toHaveCount(8)
        ->and($drafts)->toHaveCount(6)
        ->and($drafts->every(fn (RaporMingguan $rapor): bool => $rapor->status === StatusRaporMingguan::Draf
            && $rapor->periode_mulai === '2026-12-05'
            && $rapor->periode_selesai === '2026-12-11'
            && $rapor->data === null))->toBeTrue()
        ->and($sent)->toHaveCount(2)
        ->and($sent->every(fn (RaporMingguan $rapor): bool => $rapor->data['skor_karakter']['tersedia'] === true
            && $rapor->data['skor_karakter']['skor'] > 0
            && count($rapor->data['skor_karakter']['pilar']) === 4
            && $rapor->notifikasi_id !== null))->toBeTrue();

    $seeder->run();

    expect(RaporMingguan::query()->count())->toBe(8);
});
