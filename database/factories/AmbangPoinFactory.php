<?php

namespace Database\Factories;

use App\Models\AmbangPoin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AmbangPoin>
 */
class AmbangPoinFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'poin_min' => fake()->unique()->numberBetween(1, 100),
            'tindakan_disarankan' => fake()->sentence(),
            'urutan' => 1,
        ];
    }
}
