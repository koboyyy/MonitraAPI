<?php

use App\Enums\StatusTagihan;
use App\Services\TagihanService;

it('derives bill status and remaining rupiah from non-void payment totals', function (
    int $nominal,
    int $nonVoidPayments,
    StatusTagihan $expectedStatus,
    int $expectedBalance,
) {
    expect(TagihanService::statusTurunan($nominal, $nonVoidPayments))->toBe($expectedStatus)
        ->and(TagihanService::sisaTagihan($nominal, $nonVoidPayments))->toBe($expectedBalance);
})->with([
    'no payment' => [1000, 0, StatusTagihan::Belum, 1000],
    'partial payment' => [1000, 400, StatusTagihan::Sebagian, 600],
    'exactly paid' => [1000, 1000, StatusTagihan::Lunas, 0],
    'overpaid total' => [1000, 1200, StatusTagihan::Lunas, 0],
    'void payments excluded before derivation' => [1000, 0, StatusTagihan::Belum, 1000],
]);
