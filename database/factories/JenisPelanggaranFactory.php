<?php

namespace Database\Factories;

use App\Enums\KategoriPelanggaran;
use App\Models\JenisPelanggaran;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JenisPelanggaran>
 */
class JenisPelanggaranFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->words(2, true),
            'kategori' => fake()->randomElement(KategoriPelanggaran::cases()),
            'poin' => fake()->numberBetween(1, 20),
            'is_active' => true,
        ];
    }
}
