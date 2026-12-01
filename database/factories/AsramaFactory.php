<?php

namespace Database\Factories;

use App\Models\Asrama;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Asrama>
 */
class AsramaFactory extends Factory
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
            'kapasitas' => fake()->numberBetween(10, 80),
            'musyrif_id' => null,
        ];
    }
}
