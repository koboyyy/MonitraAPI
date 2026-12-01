<?php

use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use App\Services\UangSakuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class);

it('calculates the current balance as zero when the ledger is empty', function () {
    $santri = Santri::factory()->create();

    expect(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(0);
});

it('calculates the current balance from deposits and withdrawals', function () {
    $santri = Santri::factory()->create();
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => 'setor', 'jumlah' => 1000]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => 'tarik', 'jumlah' => 300]);

    expect(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(700);
});

it('ignores a voided transaction between valid ledger entries when calculating the balance', function () {
    $santri = Santri::factory()->create();
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => 'setor', 'jumlah' => 1000]);
    UangSakuTransaksi::factory()->for($santri)->create([
        'tipe' => 'tarik',
        'jumlah' => 400,
        'is_void' => true,
    ]);
    UangSakuTransaksi::factory()->for($santri)->create(['tipe' => 'tarik', 'jumlah' => 200]);

    expect(app(UangSakuService::class)->hitungSaldo((int) $santri->id))->toBe(800);
});
