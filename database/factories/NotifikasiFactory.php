<?php

namespace Database\Factories;

use App\Enums\PushStatus;
use App\Enums\Role;
use App\Enums\TipeNotifikasi;
use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notifikasi>
 */
class NotifikasiFactory extends Factory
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
            'tipe' => fake()->randomElement(TipeNotifikasi::cases()),
            'judul' => fake()->sentence(4),
            'isi' => fake()->sentence(),
            'ref_type' => 'test-event',
            'ref_id' => fake()->unique()->numberBetween(1, 1000000000),
            'is_read' => false,
            'read_at' => null,
            'push_status' => PushStatus::Pending,
        ];
    }
}
