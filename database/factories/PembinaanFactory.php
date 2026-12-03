<?php

namespace Database\Factories;

use App\Enums\JenisPembinaan;
use App\Enums\StatusPembinaan;
use App\Models\Pembinaan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pembinaan>
 */
class PembinaanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'santri_id' => Santri::factory(),
            'pelanggaran_id' => null,
            'jenis' => fake()->randomElement(JenisPembinaan::cases()),
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'catatan' => fake()->optional()->sentence(),
            'petugas_id' => User::factory(),
            'status' => StatusPembinaan::Direncanakan,
        ];
    }
}
