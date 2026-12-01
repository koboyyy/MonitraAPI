<?php

namespace Database\Factories;

use App\Models\Aktivitas;
use App\Models\JenisKegiatan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aktivitas>
 */
class AktivitasFactory extends Factory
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
            'jenis_kegiatan_id' => JenisKegiatan::factory(),
            'tanggal' => now()->toDateString(),
            'ringkasan' => fake()->sentence(),
            'detail' => null,
            'dicatat_oleh' => User::factory(),
        ];
    }
}
