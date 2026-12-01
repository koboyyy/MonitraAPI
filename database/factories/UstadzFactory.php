<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use App\Models\Ustadz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ustadz>
 */
class UstadzFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => Role::Ustadz]),
            'nama' => fake()->name(),
            'no_hp' => fake()->unique()->numerify('08##########'),
            'jabatan' => fake()->jobTitle(),
        ];
    }
}
