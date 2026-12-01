<?php

namespace Database\Factories;

use App\Models\Perizinan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Perizinan>
 */
class PerizinanFactory extends Factory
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
            'jenis' => fake()->randomElement(['keluar', 'pulang']),
            'alasan' => fake()->sentence(),
            'tgl_mulai' => now()->toDateString(),
            'tgl_rencana_kembali' => now()->addDay()->toDateString(),
            'tgl_berangkat_aktual' => null,
            'tgl_kembali_aktual' => null,
            'status' => fake()->randomElement([
                'diajukan',
                'disetujui',
                'ditolak',
                'sedang_izin',
                'kembali',
                'terlambat_kembali',
                'dibatalkan',
            ]),
            'diajukan_oleh' => User::factory(),
            'disetujui_oleh' => null,
            'catatan_keputusan' => null,
        ];
    }
}
