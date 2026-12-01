<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wali>
 */
class WaliFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => Role::Wali]),
            'nama' => fake()->name(),
            'no_hp' => fake()->unique()->numerify('08##########'),
            'alamat' => fake()->address(),
            'pekerjaan' => fake()->jobTitle(),
        ];
    }
}
