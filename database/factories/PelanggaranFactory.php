<?php

namespace Database\Factories;

use App\Models\JenisPelanggaran;
use App\Models\Pelanggaran;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pelanggaran>
 */
class PelanggaranFactory extends Factory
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
            'jenis_pelanggaran_id' => JenisPelanggaran::factory(),
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'deskripsi' => fake()->sentence(),
            'poin' => 1,
            'dicatat_oleh' => User::factory(),
        ];
    }
}
