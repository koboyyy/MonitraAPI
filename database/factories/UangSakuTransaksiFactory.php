<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Santri;
use App\Models\UangSakuTransaksi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UangSakuTransaksi>
 */
class UangSakuTransaksiFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $jumlah = fake()->numberBetween(100, 100000);

        return [
            'santri_id' => Santri::factory(),
            'tipe' => 'setor',
            'jumlah' => $jumlah,
            'saldo_setelah' => $jumlah,
            'tanggal' => fake()->date(),
            'keterangan' => fake()->optional()->sentence(),
            'dicatat_oleh' => User::factory()->state(['role' => Role::Bendahara]),
            'is_void' => false,
            'void_reason' => null,
            'void_by' => null,
            'void_at' => null,
        ];
    }
}
