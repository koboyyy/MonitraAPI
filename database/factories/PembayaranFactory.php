<?php

namespace Database\Factories;

use App\Enums\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pembayaran>
 */
class PembayaranFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tagihan_id' => Tagihan::factory(),
            'no_kuitansi' => 'KW/'.now()->format('Ym').'/'.fake()->unique()->numerify('####'),
            'tgl_bayar' => now()->toDateString(),
            'jumlah' => 10000,
            'metode' => MetodePembayaran::Tunai,
            'bukti_path' => null,
            'dicatat_oleh' => User::factory(),
            'is_void' => false,
            'void_reason' => null,
            'void_by' => null,
            'void_at' => null,
        ];
    }
}
