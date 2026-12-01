<?php

namespace Database\Factories;

use App\Models\JenisTagihan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JenisTagihan>
 */
class JenisTagihanFactory extends Factory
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
            'nominal_default' => 100000,
            'periodik' => false,
            'is_active' => true,
        ];
    }
}
