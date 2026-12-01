<?php

namespace Database\Factories;

use App\Enums\JenisKelamin;
use App\Enums\StatusSantri;
use App\Models\Asrama;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Santri>
 */
class SantriFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nis' => fake()->unique()->numerify('########'),
            'nama' => fake()->name(),
            'jenis_kelamin' => fake()->randomElement(JenisKelamin::cases()),
            'tempat_lahir' => fake()->city(),
            'tgl_lahir' => fake()->date(),
            'alamat' => fake()->address(),
            'kelas_id' => Kelas::factory(),
            'asrama_id' => Asrama::factory(),
            'wali_id' => Wali::factory(),
            'tgl_masuk' => fake()->date(),
            'status' => StatusSantri::Aktif,
            'foto_path' => null,
        ];
    }
}
