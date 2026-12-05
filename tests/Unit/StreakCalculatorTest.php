<?php

use App\Services\StreakCalculator;

it('AC-14.1 counts three consecutive scheduled hadir days', function () {
    $result = StreakCalculator::hitung(
        [2, 3, 4],
        [
            '2026-12-01' => 'hadir',
            '2026-12-02' => 'hadir',
            '2026-12-03' => 'hadir',
        ],
        '2026-12-01',
        '2026-12-01',
        '2026-12-03',
    );

    expect($result['streak_sekarang'])->toBe(3)
        ->and($result['streak_terpanjang'])->toBe(3);
});

it('AC-14.2 counts terlambat as fulfilled', function () {
    $result = StreakCalculator::hitung(
        [2],
        ['2026-12-01' => 'terlambat'],
        '2026-12-01',
        '2026-12-01',
        '2026-12-01',
    );

    expect($result['streak_sekarang'])->toBe(1);
});

it('AC-14.3 keeps streak when izin or sakit freezes it', function () {
    $result = StreakCalculator::hitung(
        [1, 2, 3, 4, 5, 6, 7, 0],
        [
            '2026-12-01' => 'hadir',
            '2026-12-02' => 'izin',
            '2026-12-03' => 'sakit',
            '2026-12-04' => 'hadir',
        ],
        '2026-12-01',
        '2026-12-01',
        '2026-12-04',
    );

    expect($result['streak_sekarang'])->toBe(2);
});

it('AC-14.4 resets streak for alpa while preserving longest streak', function () {
    $result = StreakCalculator::hitung(
        [2, 3, 4],
        [
            '2026-12-01' => 'hadir',
            '2026-12-02' => 'hadir',
            '2026-12-03' => 'alpa',
        ],
        '2026-12-01',
        '2026-12-01',
        '2026-12-03',
    );

    expect($result['streak_sekarang'])->toBe(0)
        ->and($result['streak_terpanjang'])->toBe(2)
        ->and($result['status'])->toBe('putus');
});

test('example', function () {
    expect(true)->toBeTrue();
});
