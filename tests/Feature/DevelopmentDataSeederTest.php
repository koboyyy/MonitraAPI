<?php

use App\Enums\KategoriKegiatan;
use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Santri;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('FR-03 development seeder creates shared activity types and examples idempotently', function () {
    $seeder = app(DevelopmentDataSeeder::class);

    $seeder->run();

    expect(JenisKegiatan::query()->count())->toBe(5)
        ->and(Aktivitas::query()->count())->toBe(9);

    $firstThreeSantris = Santri::query()->orderBy('id')->limit(3)->get();

    foreach ($firstThreeSantris as $santri) {
        expect($santri->aktivitas()->count())->toBe(3);
    }

    expect(Aktivitas::query()->whereHas('jenisKegiatan', fn ($query) => $query
        ->where('kategori', KategoriKegiatan::Tahfidz))
        ->whereNotNull('detail')
        ->count())->toBe(3);

    $seeder->run();

    expect(JenisKegiatan::query()->count())->toBe(5)
        ->and(Aktivitas::query()->count())->toBe(9);
});
