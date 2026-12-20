<?php

namespace Database\Factories;

use App\Models\AmbangPoin;
use App\Models\PenutupanPeringatan;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PenutupanPeringatan>
 */
class PenutupanPeringatanFactory extends Factory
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
            'tahun_ajaran' => (int) now()->format('Y'),
            'poin_snapshot' => fake()->numberBetween(1, 100),
            'ambang_poin_id' => AmbangPoin::factory(),
            'poin_min_snapshot' => 20,
            'tindakan_snapshot' => 'Konseling',
            'ditutup_oleh' => User::factory(),
            'ditutup_pada' => now(),
        ];
    }
}
