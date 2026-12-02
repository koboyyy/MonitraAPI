<?php

namespace Database\Factories;

use App\Enums\StatusKehadiran;
use App\Models\JenisKegiatan;
use App\Models\Kehadiran;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kehadiran>
 */
class KehadiranFactory extends Factory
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
            'status' => StatusKehadiran::Hadir,
            'menit_terlambat' => 0,
            'catatan' => null,
            'dicatat_oleh' => User::factory(),
        ];
    }
}
