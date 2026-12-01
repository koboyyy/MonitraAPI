<?php

namespace Database\Factories;

use App\Enums\KategoriKegiatan;
use App\Models\JenisKegiatan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JenisKegiatan>
 */
class JenisKegiatanFactory extends Factory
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
            'kategori' => fake()->randomElement(KategoriKegiatan::cases()),
            'hari' => [1, 3, 5],
            'jam_mulai' => '05:00:00',
            'jam_selesai' => '06:00:00',
            'wajib' => false,
            'is_active' => true,
        ];
    }
}
